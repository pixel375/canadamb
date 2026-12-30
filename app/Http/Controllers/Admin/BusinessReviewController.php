<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessUpdate;
use App\Models\Location;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BusinessActors;
use App\Support\BusinessChanges;
use App\Support\BusinessInquirySettings;
use App\Support\BusinessVerification;
use App\Support\KeywordSearch;
use App\Support\ModerationAccess;
use App\Support\OwnerNotifications;
use App\Support\ProfilePublicationReviews;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BusinessReviewController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate($this->filterRules());
        BoundedPages::validate($request, 'page', 'claims_page', 'updates_page', 'imports_page');
        $history = ($filters['history'] ?? 'pending') === 'completed';
        $all = ($filters['history'] ?? 'pending') === 'all';
        $previewOwner = ModerationAccess::previewOwner($request->user());
        $pages = [];
        foreach (['page', 'claims_page', 'updates_page', 'imports_page'] as $name) {
            $page = filter_var($request->query($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
            if ($page !== false) {
                $pages[$name] = $page;
            }
        }

        return view('admin.business-review', [
            'filters' => $filters, 'pages' => $pages, 'places' => Location::selectable()->orderBy('name')->get(['id', 'name']), 'history' => $history, 'previewOwner' => $previewOwner,
            'businesses' => Business::with('locations.location')->whereIn('status', $all ? ['pending', 'active', 'rejected'] : ($history ? ['active', 'rejected'] : ['pending']))
                ->when($filters['location'] ?? null, fn ($query, $id) => $query->whereHas('locations', fn ($branch) => $branch->where('location_id', $id)))
                ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['name', 'description']))
                ->when($filters['kind'] ?? null, fn ($query, $kind) => $kind === 'profiles' ? $query : $query->whereRaw('1 = 0'))
                ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
                ->when(! $previewOwner, fn ($query) => $query->whereDoesntHave('members', fn ($members) => $members->whereKey($request->user()->id)))->latest()->latest('id')->paginate(15)->appends($filters + array_diff_key($pages, ['page' => true]))->fragment('profiles'),
            'claims' => DB::table('business_claims')->join('businesses', 'businesses.id', '=', 'business_claims.business_id')
                ->join('users', 'users.id', '=', 'business_claims.user_id')->whereIn('business_claims.status', $all ? ['pending', 'approved', 'rejected', 'withdrawn', 'superseded'] : ($history ? ['approved', 'rejected', 'withdrawn', 'superseded'] : ['pending']))
                ->when($filters['location'] ?? null, fn ($query, $id) => $query->whereExists(fn ($branch) => $branch->selectRaw('1')->from('business_locations')->whereColumn('business_locations.business_id', 'business_claims.business_id')->where('location_id', $id)))
                ->when(filled($filters['q'] ?? null), function ($query) use ($filters) {
                    foreach (KeywordSearch::patterns($filters['q']) as $pattern) {
                        $query->whereRaw("LOWER(businesses.name) LIKE ? ESCAPE '!'", [$pattern]);
                    }
                })
                ->when($filters['kind'] ?? null, fn ($query, $kind) => $kind === 'claims' ? $query : $query->whereRaw('1 = 0'))
                ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('business_claims.id', $id))
                ->where('business_claims.user_id', '!=', $request->user()->id)
                ->whereNotExists(function ($query) use ($request) {
                    $query->selectRaw('1')->from('business_memberships')->whereColumn('business_memberships.business_id', 'business_claims.business_id')
                        ->where('business_memberships.user_id', $request->user()->id);
                })
                ->latest('business_claims.id')->paginate(15, $history ? ['business_claims.id', 'business_claims.status', 'businesses.name', 'business_claims.created_at'] : ['business_claims.*', 'businesses.name', 'users.email'], 'claims_page')->appends($filters + array_diff_key($pages, ['claims_page' => true]))->fragment('claims'),
            'updates' => BusinessUpdate::with('branch.business', 'branch.location')->whereIn('status', $all ? ['pending', 'approved', 'rejected', 'withdrawn'] : ($history ? ['approved', 'rejected', 'withdrawn'] : ['pending']))
                ->when($filters['location'] ?? null, fn ($query, $id) => $query->whereHas('branch', fn ($branch) => $branch->where('location_id', $id)))
                ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
                ->when($filters['kind'] ?? null, fn ($query, $kind) => $kind === 'updates' ? $query : $query->whereRaw('1 = 0'))
                ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
                ->when(! $previewOwner, fn ($scope) => $scope->where(fn ($query) => $query->whereNull('author_id')->orWhere('author_id', '!=', $request->user()->id)))
                ->when(! $previewOwner, fn ($query) => $query->whereHas('branch.business', fn ($query) => $query->whereDoesntHave('members', fn ($members) => $members->whereKey($request->user()->id))))
                ->latest()->latest('id')->paginate(15, ['*'], 'updates_page')->appends($filters + array_diff_key($pages, ['updates_page' => true]))->fragment('updates'),
            'imports' => DB::table('business_import_runs')->join('business_sources', 'business_sources.id', '=', 'business_import_runs.source_id')
                ->when($filters['kind'] ?? null, fn ($query, $kind) => $kind === 'imports' ? $query : $query->whereRaw('1 = 0'))
                ->when($filters['reference'] ?? null, fn ($query, $id) => $query->where('business_import_runs.id', $id))
                ->latest('business_import_runs.id')->paginate(15, ['business_import_runs.*', 'business_sources.name'], 'imports_page')->appends($filters + array_diff_key($pages, ['imports_page' => true]))->fragment('imports'),
        ]);
    }

    public function ownership(Request $request)
    {
        BoundedPages::validate($request);
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'ownership' => 'nullable|in:claimed,unclaimed,ambiguous',
            'status' => 'nullable|in:active,pending,rejected', 'location' => 'nullable|integer|exists:locations,id', 'reference' => 'nullable|integer|min:1',
            'member' => 'nullable|integer|min:1']);
        $places = Location::selectable()->orderBy('name')->get(['id', 'name']);
        $items = Business::query()->with(['locations.location', 'members' => fn ($query) => $query->select('users.id', 'users.name')])
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['name', 'slug']))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['location'] ?? null, fn ($query, $id) => $query->whereHas('locations', fn ($branch) => $branch->where('location_id', $id)))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($filters['member'] ?? null, fn ($query, $id) => $query->whereHas('members', fn ($members) => $members->whereKey($id)))
            ->when(($filters['ownership'] ?? null) === 'ambiguous', fn ($query) => $query->whereHas('members', fn ($members) => $members->where('business_memberships.role', 'owner'), '>', 1))
            ->when(($filters['ownership'] ?? null) === 'claimed', fn ($query) => $query->whereHas('members', fn ($members) => $members->where('business_memberships.role', 'owner')))
            ->when(($filters['ownership'] ?? null) === 'unclaimed', fn ($query) => $query->whereDoesntHave('members', fn ($members) => $members->where('business_memberships.role', 'owner')))
            ->orderBy('name')->orderBy('id')->paginate(20)->appends($filters);

        return view('admin.business-ownership', compact('items', 'filters', 'places'));
    }

    public function profile(Request $request, int $business)
    {
        $filters = DB::transaction(function () use ($business, $request) {
            $item = Business::lockForUpdate()->findOrFail($business);
            BusinessActors::reviewer($request->user()->id);
            $ownReview = ModerationAccess::authorizeConflict($request->user()->id, $item->members()->whereKey($request->user()->id)->exists(), 'business-profile', $business);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            abort_unless(hash_equals($item->profileVersion(), $version), 409, 'This profile changed. Reload before reviewing.');
            $data = $this->decision($request);
            abort_unless($item->status === 'pending' || ($item->status === 'active' && $data['decision'] === 'rejected'), 409);
            $filters = $this->returnFilters($request, 'page');
            if ($data['decision'] === 'approved') {
                if ($ownReview) {
                    // Private preview may activate an owner's own test directory
                    // profile, but must never confirm its ownership evidence.
                    abort_unless(BusinessActors::currentMember($item, $request->user()->id, ['owner']), 403);
                } else {
                    BusinessVerification::confirm($request, $item, null);
                }
            }
            $notice = $item->status === 'active' && $data['decision'] === 'rejected' ? 'removed' : $data['decision'];
            $item->update(['status' => $data['decision'] === 'approved' ? 'active' : 'rejected']);
            if ($data['decision'] === 'rejected') {
                ProfilePublicationReviews::discard('business', $item->id);
            }
            if (OwnerNotifications::enabled()) {
                DB::table('business_memberships')->where('business_id', $item->id)->where('role', 'owner')
                    ->select('user_id')->chunkById(100, function ($owners) use ($item, $notice) {
                        foreach ($owners as $owner) {
                            OwnerNotifications::record($owner->user_id, 'business-profile', $item->id, $notice);
                        }
                    }, 'user_id');
            }
            Audit::record('business.'.$data['decision'], $request->user()->id, context: ['business' => $business, 'notes' => $data['notes']]);

            return $filters;
        });

        return $request->boolean('return_to_inbox') ? redirect('/admin')->with('status', 'Review decision saved.') : $this->success($filters, 'profiles');
    }

    public function claim(Request $request, int $claim)
    {
        $filters = DB::transaction(function () use ($claim, $request) {
            $row = DB::table('business_claims')->where('id', $claim)->firstOrFail();
            $business = Business::lockForUpdate()->findOrFail($row->business_id);
            $row = DB::table('business_claims')->where('id', $claim)->lockForUpdate()->firstOrFail();
            BusinessActors::reviewer($request->user()->id);
            abort_unless($row->status === 'pending', 409);
            abort_if((int) $row->user_id === $request->user()->id || $business->members()->whereKey($request->user()->id)->exists(), 403);
            $data = $this->decision($request);
            $filters = $this->returnFilters($request, 'claims_page');
            if ($data['decision'] === 'approved') {
                if ($business->status !== 'active' || $business->members()->wherePivot('role', 'owner')->exists()
                    || ! BusinessActors::eligible((int) $row->user_id)) {
                    throw ValidationException::withMessages(['decision' => 'An independent reviewer can approve only unclaimed active profiles.']);
                }

                BusinessVerification::confirm($request, $business, $claim);
                BusinessVerification::invalidateOwnership($business->id, $claim);
                $business->members()->syncWithoutDetaching([$row->user_id => ['role' => 'owner']]);
                BusinessInquirySettings::reset($business->id);
                BusinessChanges::invalidateContact($business->id);
                $competing = DB::table('business_claims')->where('business_id', $business->id)->where('id', '!=', $claim)->where('status', 'pending');
                if (OwnerNotifications::enabled()) {
                    (clone $competing)->select('id', 'user_id')->chunkById(100, function ($claims) {
                        foreach ($claims as $pendingClaim) {
                            OwnerNotifications::record($pendingClaim->user_id, 'business-claim', $pendingClaim->id, 'superseded');
                        }
                    });
                }
                $count = $competing->update(['status' => 'superseded', 'updated_at' => now()]);
                if ($count) {
                    Audit::record('business.claims-superseded', $request->user()->id, context: ['business' => $business->id, 'count' => $count]);
                }
            }
            DB::table('business_claims')->where('id', $claim)->update([
                'status' => $data['decision'], 'notes' => $data['notes'], 'reviewer_id' => $request->user()->id,
                'reviewed_at' => now(), 'updated_at' => now(),
            ]);
            OwnerNotifications::record($row->user_id, 'business-claim', $claim, $data['decision']);
            Audit::record('business.claim-'.$data['decision'], $request->user()->id, context: ['claim' => $claim, 'business' => $business->id]);

            return $filters;
        });

        return $request->boolean('return_to_inbox') ? redirect('/admin')->with('status', 'Review decision saved.') : $this->success($filters, 'claims');
    }

    public function update(Request $request, int $update)
    {
        $filters = DB::transaction(function () use ($update, $request) {
            $initial = BusinessUpdate::with('branch')->findOrFail($update);
            $business = Business::lockForUpdate()->findOrFail($initial->branch->business_id);
            $item = BusinessUpdate::with('branch')->lockForUpdate()->findOrFail($update);
            BusinessActors::reviewer($request->user()->id);
            ModerationAccess::authorizeConflict($request->user()->id, $item->author_id === $request->user()->id || $business->members()->whereKey($request->user()->id)->exists(), 'business-update', $update);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            abort_unless(hash_equals($item->reviewVersion(), $version), 409, 'This update changed. Reload before reviewing.');
            $data = $this->decision($request);
            abort_unless($item->status === 'pending' || ($item->status === 'approved' && $data['decision'] === 'rejected'), 409);
            $filters = $this->returnFilters($request, 'updates_page');
            if ($data['decision'] === 'approved') {
                abort_unless($item->branch->isOpen() && $business->status === 'active', 409);
                abort_unless(BusinessActors::currentMember($business, $item->author_id, ['owner', 'manager', 'editor']), 409,
                    'The submitter no longer has eligible business access. Reject this update so an authorized team member can submit it again.');
            }
            $notice = $item->status === 'approved' && $data['decision'] === 'rejected' ? 'removed' : $data['decision'];
            $item->update(['status' => $data['decision'], 'published_at' => $data['decision'] === 'approved' ? now() : null]);
            OwnerNotifications::record($item->author_id, 'business-update', $update, $notice);
            Audit::record('business.update-'.$data['decision'], $request->user()->id, context: ['update' => $update, 'notes' => $data['notes']]);

            return $filters;
        });

        return $request->boolean('return_to_inbox') ? redirect('/admin')->with('status', 'Review decision saved.') : $this->success($filters, 'updates');
    }

    private function decision(Request $request): array
    {
        if ($request->boolean('simple_review') && ! $request->filled('notes')) {
            $request->merge(['notes' => 'Moderation decision.']);
        }

        return $request->validate(['decision' => 'required|in:approved,rejected', 'notes' => 'required|string|min:8|max:1200']);
    }

    private function filterRules(string $prefix = ''): array
    {
        return [$prefix.'q' => 'nullable|string|max:100', $prefix.'location' => 'nullable|integer|exists:locations,id',
            $prefix.'history' => 'nullable|in:pending,completed,all',
            $prefix.'kind' => 'required_with:'.$prefix.'reference|nullable|in:profiles,claims,updates,imports',
            $prefix.'reference' => 'nullable|integer|min:1'];
    }

    private function returnFilters(Request $request, string $resetPage): array
    {
        $rules = $this->filterRules();
        foreach (['page', 'claims_page', 'updates_page', 'imports_page'] as $name) {
            $rules[$name] = 'nullable|integer|min:1|max:1000000';
        }
        $nested = ['return_filters' => 'nullable|array'];
        foreach ($rules as $key => $rule) {
            $nested['return_filters.'.$key] = $key === 'kind' ? str_replace('required_with:reference', 'required_with:return_filters.reference', $rule) : $rule;
        }
        $data = $request->validate($nested);
        $allowed = array_intersect_key($data['return_filters'] ?? [], $rules);
        unset($allowed[$resetPage]);

        return array_filter($allowed, fn ($value) => $value !== null && $value !== '');
    }

    private function success(array $filters, string $section)
    {
        $query = http_build_query($filters, '', '&', PHP_QUERY_RFC3986);

        return redirect('/admin/business-review'.($query === '' ? '' : '?'.$query).'#'.$section)->with('status', 'Review decision saved.');
    }
}
