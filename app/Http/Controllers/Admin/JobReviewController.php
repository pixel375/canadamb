<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\JobPosting;
use App\Models\Location;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BusinessActors;
use App\Support\JobApplications;
use App\Support\JobBoard;
use App\Support\KeywordSearch;
use App\Support\ModerationAccess;
use App\Support\OwnerNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JobReviewController extends Controller
{
    public function index(Request $request, JobBoard $board)
    {
        $filters = $request->validate($this->filterRules());
        $previewOwner = ModerationAccess::previewOwner($request->user());
        BoundedPages::validate($request);
        $matching = $board->scope(isset($filters['location']) ? (int) $filters['location'] : null)->whereIn('status', ['pending', 'approved', 'rejected', 'expired', 'withdrawn'])
            ->when(! $previewOwner, fn ($query) => $query->whereHas('branch.business', fn ($query) => $query->whereDoesntHave('members', fn ($members) => $members->whereKey($request->user()->id))))
            ->when(! $previewOwner, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $request->user()->id)))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('id', $id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']));
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();
        $items = $matching->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")->latest('id')->paginate(20, total: $total)->appends($filters);

        $places = Location::selectable()->orderBy('name')->get(['id', 'name']);

        return view('admin.jobs', compact('items', 'filters', 'counts', 'places'));
    }

    public function update(Request $request, int $job, JobBoard $board)
    {
        if ($request->boolean('simple_review') && ! $request->filled('reason') && $request->input('action') === 'reject') {
            $request->merge(['reason' => 'Moderation decision.']);
        }
        $filters = DB::transaction(function () use ($request, $job, $board) {
            $initial = JobPosting::with('branch')->findOrFail($job);
            $business = Business::lockForUpdate()->findOrFail($initial->branch->business_id);
            $item = JobPosting::with('branch.business')->lockForUpdate()->findOrFail($job);
            BusinessActors::reviewer($request->user()->id);
            ModerationAccess::authorizeConflict($request->user()->id, $item->author_id === $request->user()->id || $business->members()->whereKey($request->user()->id)->exists(), 'job', $job);
            $version = $request->validate(['version' => 'required|string|size:64|alpha_num'])['version'];
            abort_unless(hash_equals($item->reviewVersion(), $version), 409, 'The posting changed. Reload it before reviewing.');
            $data = $request->validate(['action' => 'required|in:approve,reject', 'reason' => 'required_if:action,reject|nullable|string|max:300']);
            $filters = $this->returnFilters($request);
            $wasPublic = $item->status === 'approved';
            if ($data['action'] === 'approve') {
                abort_unless($item->status === 'pending' && $item->branch->isOpen() && $item->branch->business->status === 'active'
                    && $item->closing_on->toDateString() >= $board->closingToday(), 409);
                abort_unless(BusinessActors::currentMember($business, $item->author_id, ['owner', 'manager']), 409,
                    'The submitter no longer has eligible employer access. Reject this posting so an authorized employer can submit it again.');
                abort_unless(JobApplications::usable($item, $business), 409, 'This posting no longer has an available application method.');
                $item->forceFill(['status' => 'approved', 'published_at' => $item->published_at ?? now()])->save();
            } else {
                abort_unless(in_array($item->status, ['pending', 'approved'], true), 409);
                $item->forceFill(['status' => 'rejected'])->save();
            }
            OwnerNotifications::record($item->author_id, 'job', $item->id, $wasPublic && $item->status === 'rejected' ? 'removed' : $item->status);
            Audit::record('jobs.'.$data['action'], $request->user()->id, context: ['job' => $job, 'reason' => $data['reason'] ?? null]);

            return $filters;
        });

        return redirect($request->boolean('return_to_inbox') ? '/admin' : $this->returnPath($filters))->with('status', 'Job moderation saved.');
    }

    private function filterRules(string $prefix = ''): array
    {
        return [$prefix.'status' => 'nullable|in:pending,approved,rejected,expired,withdrawn', $prefix.'q' => 'nullable|string|max:100', $prefix.'location' => 'nullable|integer|exists:locations,id', $prefix.'reference' => 'nullable|integer|min:1'];
    }

    private function returnFilters(Request $request): array
    {
        $data = $request->validate(['return_filters' => 'nullable|array'] + $this->filterRules('return_filters.') + ['return_filters.page' => 'nullable|integer|min:1|max:9999999']);
        $allowed = array_intersect_key($data['return_filters'] ?? [], $this->filterRules() + ['page' => true]);

        return array_filter($allowed, fn ($value) => $value !== null && $value !== '');
    }

    private function returnPath(array $filters): string
    {
        $query = http_build_query($filters, '', '&', PHP_QUERY_RFC3986);

        return '/admin/jobs'.($query === '' ? '' : '?'.$query);
    }
}
