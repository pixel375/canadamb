<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdvertisingCampaign;
use App\Models\Business;
use App\Models\Site;
use App\Support\AdvertisingSchedule;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\CommercialCatalog;
use App\Support\CommercialRecords;
use App\Support\KeywordSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdvertisingReviewController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(CommercialRecords::enabled(), 404);
        BoundedPages::validate($request);
        $filters = $request->validate($this->filterRules());
        $portals = Site::orderBy('name')->get(['id', 'name']);
        $items = AdvertisingCampaign::with(['business', 'site'])
            ->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $request->user()->id))
            ->whereDoesntHave('business.members', fn ($query) => $query->where('users.id', $request->user()->id))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($filters['placement'] ?? null, fn ($query, $placement) => $query->where('placement', $placement))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['site_id'] ?? null, fn ($query, $site) => $query->where('site_id', $site))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(20)->appends($filters);

        return view('admin.advertising-review', compact('items', 'filters', 'portals'));
    }

    public function schedule(Request $request, AdvertisingSchedule $schedule)
    {
        abort_unless(CommercialRecords::enabled(), 404);
        $filters = $request->validate(['site_id' => 'nullable|integer|min:1', 'date' => 'nullable|date_format:Y-m-d']);
        $portals = Site::where('status', 'active')->orderBy('name')->get();
        $portal = $portals->firstWhere('id', (int) ($filters['site_id'] ?? 0));
        $date = $filters['date'] ?? today('America/Winnipeg')->toDateString();
        $placements = collect(CommercialCatalog::PLACEMENTS)->map(fn ($module, $placement) => $portal ? $schedule->eligible($portal, $placement, $date) : collect());

        return view('admin.advertising-schedule', compact('portals', 'portal', 'date', 'placements'));
    }

    public function decide(Request $request, int $campaign)
    {
        abort_unless(CommercialRecords::enabled(), 404);
        $filters = DB::transaction(function () use ($request, $campaign) {
            $record = AdvertisingCampaign::findOrFail($campaign);
            $business = Business::lockForUpdate()->findOrFail($record->business_id);
            $item = AdvertisingCampaign::lockForUpdate()->findOrFail($campaign);
            abort_unless($item->status === 'pending', 409);
            abort_if((int) $item->author_id === $request->user()->id || $business->members()->whereKey($request->user()->id)->exists(), 403);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            abort_unless(hash_equals($item->reviewVersion(), $version), 409, 'Campaign changed. Reload before reviewing.');
            $data = $request->validate(['decision' => 'required|in:approved,rejected', 'note' => 'required|string|min:8|max:1200']);
            $filters = $this->returnFilters($request);
            if ($data['decision'] === 'approved' && (! CommercialRecords::eligible($business, $item->site, $item->placement)
                || $item->starts_on->toDateString() < today('America/Winnipeg')->toDateString())) {
                throw ValidationException::withMessages(['decision' => 'The request is no longer eligible. Reject it and ask the owner to submit a new request.']);
            }
            $item->forceFill(['status' => $data['decision'], 'review_note' => $data['note'], 'reviewer_id' => $request->user()->id, 'reviewed_at' => now()])->save();
            Audit::record('advertising.'.$data['decision'], $request->user()->id, context: ['campaign' => $campaign]);

            return $filters;
        }, attempts: 3);
        $query = http_build_query($filters, '', '&', PHP_QUERY_RFC3986);

        return redirect('/admin/advertising'.($query === '' ? '' : '?'.$query))->with('status', 'Planning review recorded. No ad delivery or billing is enabled.');
    }

    private function filterRules(string $prefix = ''): array
    {
        return [
            $prefix.'reference' => 'nullable|integer|min:1', $prefix.'status' => 'nullable|in:pending,approved,rejected,withdrawn', $prefix.'q' => 'nullable|string|max:100',
            $prefix.'site_id' => 'nullable|integer|exists:sites,id', $prefix.'placement' => ['nullable', Rule::in(array_keys(CommercialCatalog::PLACEMENTS))],
        ];
    }

    private function returnFilters(Request $request): array
    {
        $data = $request->validate(['return_filters' => 'nullable|array'] + $this->filterRules('return_filters.'));
        $allowed = array_intersect_key($data['return_filters'] ?? [], $this->filterRules());

        return array_filter($allowed, fn ($value) => $value !== null && $value !== '');
    }
}
