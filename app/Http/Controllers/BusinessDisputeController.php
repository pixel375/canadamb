<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BusinessActors;
use App\Support\BusinessDirectory;
use App\Support\BusinessDisputes;
use App\Support\LocationScope;
use App\Support\ReturnFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BusinessDisputeController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(BusinessDisputes::enabled(), 404);
        BoundedPages::validate($request);
        $filters = $request->validate($this->filterRules());
        $items = $this->records()->where('claimant_id', $request->user()->id)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('business_disputes.status', $status))
            ->when($filters['reference'] ?? null, fn ($query, $reference) => $query->where('business_disputes.id', $reference))
            ->latest('business_disputes.id')->paginate(20)->appends($filters + LocationScope::detailParams());

        return response()->view('business.disputes', compact('items', 'filters'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function create(Request $request, string $slug)
    {
        $item = $this->visible($request, $slug)->firstOrFail();
        abort_unless($item->members()->wherePivot('role', 'owner')->exists(), 404);

        return response()->view('business.dispute-form', compact('item'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, string $slug)
    {
        abort_unless(BusinessDisputes::enabled(), 404);
        DB::transaction(function () use ($request, $slug) {
            $item = $this->visible($request, $slug)->lockForUpdate()->firstOrFail();
            abort_unless($item->members()->wherePivot('role', 'owner')->exists(), 404);
            $data = $request->validate(['contact_email' => 'required|email|max:254', 'explanation' => 'required|string|min:30|max:2000']);
            $id = $request->user()->id;
            $pending = DB::table('business_disputes')->where('business_id', $item->id)
                ->where('claimant_id', $id)->whereIn('status', ['pending', 'escalated'])->exists();
            if ($pending) {
                throw ValidationException::withMessages(['explanation' => 'You already have an open dispute for this business.']);
            }
            $dispute = DB::table('business_disputes')->insertGetId($data + [
                'business_id' => $item->id, 'claimant_id' => $id, 'site_id' => $request->attributes->get('site')->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record('business.dispute-submitted', $id, context: ['business' => $item->id, 'dispute' => $dispute]);
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/business-disputes'))->with('status', 'Dispute submitted for independent review.');
    }

    public function withdraw(Request $request, int $dispute)
    {
        abort_unless(BusinessDisputes::enabled(), 404);
        $filters = ReturnFilters::validated($request, $this->filterRules());
        DB::transaction(function () use ($request, $dispute) {
            $id = $request->user()->id;
            $row = DB::table('business_disputes')->where('claimant_id', $id)->where('id', $dispute)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($row->status, ['pending', 'escalated'], true), 409);
            $data = $request->validate(['expected_status' => 'required|in:pending,escalated']);
            $this->checkStatus($row, $data['expected_status']);
            DB::table('business_disputes')->where('id', $dispute)->update(['status' => 'withdrawn', 'updated_at' => now()]);
            Audit::record('business.dispute-withdrawn', $id, context: ['dispute' => $dispute]);
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/business-disputes', $filters))->with('status', 'Dispute withdrawn.');
    }

    public function queue(Request $request)
    {
        abort_unless(BusinessDisputes::enabled(), 404);
        BoundedPages::validate($request);
        $id = $request->user()->id;
        $filters = $request->validate($this->filterRules());
        $items = $this->records()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('business_disputes.status', $status),
                fn ($query) => $query->whereIn('business_disputes.status', ['pending', 'escalated']))
            ->when($filters['reference'] ?? null, fn ($query, $reference) => $query->where('business_disputes.id', $reference))
            ->where('claimant_id', '!=', $id)
            ->whereNotExists(function ($query) use ($id) {
                $query->selectRaw('1')->from('business_memberships')
                    ->whereColumn('business_memberships.business_id', 'business_disputes.business_id')
                    ->where('user_id', $id);
            })
            ->latest('business_disputes.id')->paginate(20)->appends($filters);

        return response()->view('admin.business-disputes', compact('items', 'filters'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function review(Request $request, int $dispute)
    {
        abort_unless(BusinessDisputes::enabled(), 404);
        $filters = ReturnFilters::validated($request, $this->filterRules());
        DB::transaction(function () use ($request, $dispute) {
            $initial = DB::table('business_disputes')->where('id', $dispute)->firstOrFail();
            $business = Business::lockForUpdate()->findOrFail($initial->business_id);
            $row = DB::table('business_disputes')->where('id', $dispute)->lockForUpdate()->firstOrFail();
            BusinessActors::reviewer($request->user()->id);
            $id = $request->user()->id;
            abort_if((int) $row->claimant_id === $id || $business->members()->whereKey($id)->exists(), 403);
            abort_unless($row->claimant_id && in_array($row->status, ['pending', 'escalated'], true), 409);
            $data = $request->validate(['decision' => 'required|in:closed,escalated', 'note' => 'required|string|min:10|max:1000', 'expected_status' => 'required|in:pending,escalated']);
            $this->checkStatus($row, $data['expected_status']);
            abort_unless($row->status === 'pending' || $data['decision'] === 'closed', 409);
            DB::table('business_disputes')->where('id', $dispute)->update([
                'status' => $data['decision'], 'review_note' => $data['note'], 'reviewer_id' => $id,
                'reviewed_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record('business.dispute-'.$data['decision'], $id, context: ['dispute' => $dispute, 'business' => $business->id]);
        }, attempts: 3);

        return redirect(ReturnFilters::url('/admin/business-disputes', $filters))->with('status', 'Review recorded. Business ownership is unchanged.');
    }

    private function checkStatus(object $row, string $expected): void
    {
        if ($row->status !== $expected) {
            throw ValidationException::withMessages(['expected_status' => 'This dispute changed. Reload before continuing.']);
        }
    }

    private function visible(Request $request, string $slug)
    {
        abort_unless(BusinessDisputes::enabled(), 404);
        $site = $request->attributes->get('site');
        $directory = app(BusinessDirectory::class);
        abort_unless($directory->enabled($site), 404);

        return $directory->visible($site)->where('slug', $slug);
    }

    private function records()
    {
        return DB::table('business_disputes')->join('businesses', 'businesses.id', '=', 'business_disputes.business_id')
            ->select('business_disputes.*', 'businesses.name as business_name');
    }

    private function filterRules(): array
    {
        return ['status' => 'nullable|in:pending,escalated,closed,withdrawn', 'reference' => 'nullable|integer|min:1'];
    }
}
