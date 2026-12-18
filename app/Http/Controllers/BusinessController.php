<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\BusinessUpdate;
use App\Models\Location;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BusinessAccess;
use App\Support\BusinessChanges;
use App\Support\BusinessDirectory;
use App\Support\BusinessVerification;
use App\Support\CommunityRadius;
use App\Support\JobBoard;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\NetworkUrl;
use App\Support\PublicationCommunity;
use App\Support\ReturnFilters;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{
    public function __construct(private readonly BusinessDirectory $directory) {}

    public function index(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);
        $filters = $request->validate([
            'q' => 'nullable|string|max:100', 'category' => ['nullable', Rule::in(array_keys(BusinessDirectory::CATEGORIES))],
            'location' => ['nullable', 'string', 'max:100', LocationScope::filterRule()],
            'contact' => 'nullable|in:website,phone,email',
            'sort' => 'nullable|in:name,name-desc,newest,nearest',
        ] + ($site->isNetwork() ? ['radius' => ['nullable', 'integer', Rule::in(CommunityRadius::OPTIONS)]] : []));
        $radiusIds = null;
        $radiusDistances = [];
        if (isset($filters['radius'])) {
            $origin = LocationScope::forBrowsing($site, $filters['location'] ?? null);
            if (CommunityRadius::point($origin) === null) {
                throw ValidationException::withMessages(['radius' => 'Choose a community with known coordinates to search by distance.']);
            }
            $filters['radius'] = (int) $filters['radius'];
            $radiusDistances = CommunityRadius::distances($origin, $filters['radius']);
            $radiusIds = array_keys($radiusDistances);
        } elseif (($filters['sort'] ?? null) === 'nearest') {
            unset($filters['sort']);
        }
        $matching = $this->directory->visible($site)
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['name', 'description']))
            ->when($radiusIds !== null, fn ($query) => $query->whereHas('openLocations', fn ($branch) => $branch->whereIntegerInRaw('location_id', $radiusIds)))
            ->when($radiusIds === null && $site->isNetwork() && filled($filters['location'] ?? null), fn ($query) => $query->whereHas('openLocations.location', fn ($location) => $location->where('slug', $filters['location'])));
        if (isset($filters['contact'])) {
            $column = match ($filters['contact']) {
                'email' => 'public_email',
                'phone' => 'phone',
                default => 'website',
            };
            $matching->whereNotNull($column)->where($column, '!=', '');
        }
        $categoryCounts = (clone $matching)->selectRaw('category, COUNT(*) as total')->groupBy('category')->pluck('total', 'category');
        $query = $matching->with(['openLocations' => fn ($branch) => $branch->when($radiusIds !== null, fn ($local) => $local->whereIntegerInRaw('location_id', $radiusIds)), 'openLocations.location'])
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category));
        if (($filters['sort'] ?? null) === 'nearest' && ($order = CommunityRadius::nearestOrder($radiusDistances, 'business_locations.location_id')) !== null) {
            // Aggregate only matching open branches, not the headquarters or closed branches.
            $query->orderBy(BusinessLocation::query()->open()->selectRaw('MIN('.$order.')')
                ->whereColumn('business_locations.business_id', 'businesses.id')
                ->whereIntegerInRaw('location_id', $radiusIds));
        }
        match ($filters['sort'] ?? 'name') {
            'name-desc' => $query->orderByDesc('name')->orderBy('id'),
            'newest' => $query->latest('created_at')->latest('id'),
            default => $query->orderBy('name')->orderBy('id'),
        };
        // The category breakdown already counts the same filtered directory.
        $total = isset($filters['category']) ? (int) ($categoryCounts[$filters['category']] ?? 0) : (int) $categoryCounts->sum();
        $businesses = $query->paginate(18, total: $total)->appends(LocationScope::preserveAll($filters));

        $searchContext = [];
        if (filled($filters['q'] ?? null) || isset($filters['radius'])) {
            $searchContext = array_filter($filters, fn ($value) => $value !== null && $value !== '');
            // Preserve the filter used by this request, not the remembered community.
            if ($site->isNetwork() && array_key_exists('location', $filters)) {
                $searchContext['location'] = $filters['location'] ?? '';
            } else {
                unset($searchContext['location']);
            }
            if ($businesses->currentPage() > 1) {
                $searchContext['page'] = $businesses->currentPage();
            }
        }

        return view('business.index', compact('businesses', 'filters', 'categoryCounts', 'searchContext', 'radiusDistances') + [
            'categories' => BusinessDirectory::CATEGORIES,
            'places' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
        ]);
    }

    public function show(Request $request, string $slug)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);
        $business = $this->directory->visible($site)->with('openLocations.location')->where('slug', $slug)->firstOrFail();
        BoundedPages::validate($request);
        $owner = $this->directory->canonicalSite($business);
        $canonical = NetworkUrl::to($owner, '/businesses/'.$business->slug);
        $multiCommunity = $business->openLocations->pluck('location_id')->unique()->count() > 1;
        $branches = $business->openLocations->when($site->location_id, fn ($locations, $id) => $locations->where('location_id', $id));
        $updates = $this->directory->updates($site->location_id)->whereIn('business_location_id', $branches->pluck('id'))->paginate(12)->appends(LocationScope::detailParams());
        $claimed = $business->members()->wherePivot('role', 'owner')->exists();

        $jobs = app(JobBoard::class);
        $openJobs = $jobs->enabled($site)
            ? $jobs->visible($site->location_id)->whereIn('business_location_id', $branches->pluck('id'))->latest('published_at')->limit(6)->get()
            : collect();
        $managesProfile = $request->user() && $business->members()->whereKey($request->user()->id)
            ->wherePivotIn('role', ['owner', 'manager', 'editor'])->exists();

        $sources = DB::table('business_sources')->whereIn('id', $branches->pluck('source_id')->filter()->unique())->get(['id', 'name', 'license', 'url'])->keyBy('id');

        $searchReturn = null;
        $context = $request->query->all()['from_businesses'] ?? null;
        if (is_array($context)) {
            $rules = [
                'q' => 'required_without:radius|nullable|string|max:100',
                'category' => ['nullable', Rule::in(array_keys(BusinessDirectory::CATEGORIES))],
                'contact' => 'nullable|in:website,phone,email',
                'sort' => 'nullable|in:name,name-desc,newest,nearest',
                'page' => 'nullable|integer|min:1|max:9999999',
            ];
            if ($site->isNetwork()) {
                $rules['location'] = ['nullable', 'string', 'max:100', LocationScope::filterRule()];
                $rules['radius'] = ['nullable', 'integer', Rule::in(CommunityRadius::OPTIONS)];
            }
            $validator = Validator::make($context, $rules);
            if (! $validator->fails()) {
                $returnFilters = $validator->validated();
                if ($site->isNetwork() && array_key_exists('location', $returnFilters)) {
                    $returnFilters['location'] ??= '';
                }
                if (($returnFilters['sort'] ?? null) === 'nearest' && ! isset($returnFilters['radius'])) {
                    unset($returnFilters['sort']);
                }
                if (! isset($returnFilters['radius']) || CommunityRadius::point(LocationScope::forBrowsing($site, $returnFilters['location'] ?? null)) !== null) {
                    $searchReturn = '/businesses?'.http_build_query($returnFilters, '', '&', PHP_QUERY_RFC3986);
                }
            }
        }

        return view('business.show', compact('business', 'branches', 'updates', 'claimed', 'canonical', 'openJobs', 'managesProfile', 'multiCommunity', 'sources', 'searchReturn'));
    }

    public function updates(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);

        $filters = $request->validate([
            'location' => ['nullable', 'string', 'max:100', LocationScope::filterRule()],
            'q' => 'nullable|string|max:100',
            'type' => 'nullable|in:announcement,promotion,update',
        ]);
        $place = LocationScope::forBrowsing($site, $filters['location'] ?? null);
        $updates = $this->directory->updates($place?->id)
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
            ->paginate(18)->appends(LocationScope::preserveAll($filters));

        return view('business.updates', [
            'updates' => $updates,
            'place' => $place,
            'places' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'filters' => $filters,
        ]);
    }

    public function claim(Request $request, string $slug)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);
        DB::transaction(function () use ($site, $slug, $request) {
            $business = $this->directory->visible($site)->where('slug', $slug)->lockForUpdate()->firstOrFail();
            if ($business->members()->wherePivot('role', 'owner')->exists()) {
                throw ValidationException::withMessages(['claim' => 'This profile already has an owner. Contact the network for a dispute.']);
            }
            if (DB::table('business_claims')->where([
                'business_id' => $business->id, 'user_id' => $request->user()->id, 'status' => 'pending',
            ])->exists()) {
                throw ValidationException::withMessages(['claim' => 'You already have a claim waiting for review.']);
            }
            $data = $request->validate(['contact_email' => 'required|email|max:254', 'evidence' => 'required|string|min:30|max:2400']);
            $verification = BusinessVerification::enabled() ? BusinessVerification::validate($request, false) : null;
            $claim = DB::table('business_claims')->insertGetId($data + [
                'business_id' => $business->id, 'user_id' => $request->user()->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($verification !== null) {
                BusinessVerification::record($business->id, $request->user()->id, $claim, $verification + ['business_email' => $data['contact_email'], 'authority_evidence' => $data['evidence']]);
            }
            Audit::record('business.claim-submitted', $request->user()->id, context: ['claim' => $claim, 'business' => $business->id]);
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/businesses'))->with('status', 'Your claim was submitted for manual verification.');
    }

    public function withdrawClaim(Request $request, int $claim)
    {
        DB::transaction(function () use ($request, $claim) {
            $id = $request->user()->id;
            $initial = DB::table('business_claims')->where('user_id', $id)->where('id', $claim)->firstOrFail();
            $business = Business::lockForUpdate()->findOrFail($initial->business_id);
            $row = DB::table('business_claims')->where('user_id', $id)->where('id', $claim)->lockForUpdate()->firstOrFail();
            abort_unless($row->status === 'pending', 409);
            DB::table('business_claims')->where('id', $claim)->update(['status' => 'withdrawn', 'updated_at' => now()]);
            Audit::record('business.claim-withdrawn', $id, context: ['claim' => $claim, 'business' => $business->id]);
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/businesses'))->with('status', 'Claim withdrawn.');
    }

    public function mine(Request $request)
    {
        $user = $request->user()->id;
        BoundedPages::validate($request, 'page', 'claims_page');
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'role' => 'nullable|in:owner,manager,editor',
            'claim_status' => 'nullable|in:pending,approved,rejected,withdrawn,superseded', 'claim_reference' => 'nullable|integer|min:1']);
        $owned = Business::managedBy($user);
        $total = (clone $owned)->count();
        $profileTotal = ! filled($filters['q'] ?? null) && ! isset($filters['role']) ? $total : null;
        $businesses = $owned->when($filters['role'] ?? null, fn ($query, $role) => $query->managedBy($user, [$role]))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['name', 'description']))
            ->with(['locations.location', 'members' => fn ($query) => $query->whereKey($user)])
            ->orderBy('name')->orderBy('id')->paginate(20, total: $profileTotal)->appends($filters + LocationScope::detailParams());
        $ownedClaims = DB::table('business_claims')->join('businesses', 'businesses.id', '=', 'business_claims.business_id')
            ->where('business_claims.user_id', $user);
        $claimCounts = (clone $ownedClaims)->selectRaw('business_claims.status, COUNT(*) as total')->groupBy('business_claims.status')->pluck('total', 'status');
        // The reference filter narrows the list independently of the status counts.
        $claimTotal = isset($filters['claim_reference']) ? null : (isset($filters['claim_status'])
            ? (int) ($claimCounts[$filters['claim_status']] ?? 0) : (int) $claimCounts->sum());
        $claims = $ownedClaims->when($filters['claim_status'] ?? null, fn ($query, $status) => $query->where('business_claims.status', $status))
            ->when($filters['claim_reference'] ?? null, fn ($query, $id) => $query->where('business_claims.id', $id))
            ->latest('business_claims.id')->paginate(15, ['business_claims.id', 'businesses.name', 'business_claims.status', 'business_claims.created_at'], 'claims_page', total: $claimTotal)->appends($filters + LocationScope::detailParams());

        $pendingInvitations = BusinessAccess::pendingReceived($user);

        return view('business.mine', compact('businesses', 'claims', 'filters', 'total', 'claimCounts', 'pendingInvitations'));
    }

    public function create(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);

        return view('business.form', [
            'business' => new Business, 'places' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'branches' => collect(), 'categories' => BusinessDirectory::CATEGORIES,
            'suggestedLocation' => LocationScope::currentBrowsing($site),
        ]);
    }

    public function store(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);
        $data = $request->validate($this->profileRules() + [
            'name' => 'required|string|max:140', 'category' => ['required', Rule::in(array_keys(BusinessDirectory::CATEGORIES))],
            'address' => 'required|string|max:255', 'location_id' => PublicationCommunity::rules($request),
        ]);
        $place = LocationScope::forPublication($site, PublicationCommunity::resolve($request, $data['location_id'] ?? null));
        $verification = BusinessVerification::enabled() ? BusinessVerification::validate($request, true) : null;
        try {
            DB::transaction(function () use ($request, $data, $place, $verification) {
                $branch = [
                    'location_id' => $place, 'address' => $data['address'],
                    'address_key' => BusinessDirectory::addressKey($data['name'], $data['address']),
                ];
                $business = Business::create(collect($data)->except('address', 'location_id')->all() + [
                    'slug' => BusinessDirectory::slug($data['name']), 'status' => 'pending',
                ]);
                $business->locations()->create($branch);
                $business->members()->attach($request->user()->id, ['role' => 'owner']);
                if ($verification !== null) {
                    BusinessVerification::record($business->id, $request->user()->id, null, $verification);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['address' => 'This business and address already appear in the directory. Please request a claim.']);
        }

        return redirect(LocationScope::detailUrl('/account/businesses'))->with('status', 'Business profile submitted for review.');
    }

    public function edit(Request $request, int $business)
    {
        $item = $this->managed($request, $business);
        $site = $request->attributes->get('site');
        $branches = $item->locations()->with('location')->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))->get();

        $recentUpdates = BusinessUpdate::with('branch.location')->whereIn('business_location_id', $branches->pluck('id'))
            ->latest('id')->limit(10)->get();
        $directoryEnabled = $this->directory->enabled($site);

        return view('business.form', ['business' => $item, 'branches' => $branches, 'recentUpdates' => $recentUpdates, 'directoryEnabled' => $directoryEnabled]);
    }

    public function update(Request $request, int $business)
    {
        $this->managed($request, $business);
        $data = $request->validate($this->profileRules() + ['version' => 'required|string|size:64']);
        DB::transaction(function () use ($request, $business, $data) {
            $item = Business::lockForUpdate()->findOrFail($business);
            $this->managed($request, $business);
            if (! hash_equals($item->profileVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'The business profile changed. Reload before saving.']);
            }
            if ($item->status === 'pending' && BusinessVerification::enabled()
                && $item->members()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists()
                && ! BusinessVerification::application($item->id, null)) {
                BusinessVerification::record($item->id, $request->user()->id, null, BusinessVerification::validate($request, true));
            }
            $previousEmail = $item->public_email;
            $item->fill(collect($data)->except('version')->all());
            if ($item->isDirty()) {
                $item->save();
                if ($previousEmail !== $item->public_email) {
                    BusinessChanges::invalidateContact($item->id);
                }
                Audit::record('business.profile-updated', $request->user()->id, context: ['business' => $item->id]);
            }
        });

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business))->with('status', 'Business profile saved.');
    }

    public function postUpdate(Request $request, int $business)
    {
        $item = $this->managed($request, $business);
        $data = $request->validate([
            'business_location_id' => 'required|integer', 'type' => 'required|in:announcement,promotion,update',
            'title' => 'required|string|max:140', 'body' => 'required|string|max:3000',
        ]);
        $branch = $item->openLocations()->findOrFail($data['business_location_id']);
        LocationScope::forPublication($request->attributes->get('site'), $branch->location_id);

        $created = DB::transaction(function () use ($request, $item, $data) {
            $locked = Business::lockForUpdate()->findOrFail($item->id);
            $this->managed($request, $locked->id);
            abort_unless($locked->status === 'active', 409);
            $branch = $locked->openLocations()->findOrFail($data['business_location_id']);
            LocationScope::forPublication($request->attributes->get('site'), $branch->location_id);
            $author = $request->user()->id;
            // Match only identical recent submissions by this member and branch.
            // Compare text exactly, independent of database collation.
            $recent = BusinessUpdate::where('business_location_id', $branch->id)->where('author_id', $author)
                ->where('created_at', '>=', now()->subMinute())->whereIn('status', ['pending', 'approved'])
                ->where('type', $data['type'])->where('title', $data['title'])->get(['title', 'body', 'type']);
            if ($recent->contains(fn (BusinessUpdate $row) => $row->title === $data['title'] && $row->body === $data['body'] && $row->type === $data['type'])) {
                return false;
            }
            if (DB::table('business_updates')->whereIn('business_location_id', $locked->locations()->select('id'))
                ->where('created_at', '>=', now()->subDay())->count() >= 5) {
                throw ValidationException::withMessages(['title' => 'This profile has reached its daily update limit.']);
            }
            $update = BusinessUpdate::create($data + ['author_id' => $author, 'status' => 'pending']);
            Audit::record('business.update-submitted', $author, context: ['business' => $locked->id, 'update' => $update->id]);

            return true;
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business))->with('status', $created ? 'Business update submitted for review.' : 'This update was already submitted.');
    }

    public function manageUpdates(Request $request, int $business)
    {
        $item = $this->managed($request, $business);
        BoundedPages::validate($request);
        $site = $request->attributes->get('site');
        $filters = $request->validate($this->updateFilters());
        $branches = $item->locations()->with('location')->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))->orderBy('id')->get();
        $owned = BusinessUpdate::with('branch.location')->whereIn('business_location_id', $branches->pluck('id'))
            ->when($filters['branch'] ?? null, fn ($query, $id) => $query->where('business_location_id', $id))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']));
        $counts = (clone $owned)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();
        $updates = $owned->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('id', ($filters['sort'] ?? 'newest') === 'oldest' ? 'asc' : 'desc')->paginate(20, total: $total)->appends($filters + LocationScope::detailParams());
        $canManageAll = $item->members()->whereKey($request->user()->id)->wherePivotIn('role', ['owner', 'manager'])->exists();

        $directoryEnabled = $this->directory->enabled($site);

        return view('business.manage-updates', compact('item', 'updates', 'filters', 'canManageAll', 'branches', 'counts', 'directoryEnabled'));
    }

    public function reviseUpdate(Request $request, int $business, int $update)
    {
        $return = $this->updateReturn($request, $business);
        $changed = DB::transaction(function () use ($request, $business, $update) {
            $record = $this->lockedUpdate($request, $business, $update);
            abort_unless($record->branch->isOpen() && $record->branch->business->status === 'active'
                && in_array($record->status, ['pending', 'approved', 'rejected'], true), 409);
            $data = $request->validate([
                'type' => 'required|in:announcement,promotion,update', 'title' => 'required|string|max:140',
                'body' => 'required|string|max:3000', 'version' => 'required|string|size:64',
            ]);
            abort_unless(hash_equals($record->reviewVersion(), $data['version']), 409, 'This update changed. Reload before editing.');
            $record->fill(collect($data)->except('version')->all());
            if ($record->isDirty() || $record->status === 'rejected') {
                $record->forceFill(['status' => 'pending', 'published_at' => null])->save();
                Audit::record('business.update-revised', $request->user()->id, context: ['business' => $business, 'update' => $update]);

                return true;
            }

            return false;
        }, attempts: 3);

        return redirect($return)->with('status', $changed ? 'Business update submitted for review.' : 'No changes. Your update status is unchanged.');
    }

    public function withdrawUpdate(Request $request, int $business, int $update)
    {
        $return = $this->updateReturn($request, $business);
        DB::transaction(function () use ($request, $business, $update) {
            $record = $this->lockedUpdate($request, $business, $update);
            abort_unless(in_array($record->status, ['pending', 'approved', 'rejected'], true), 409);
            $data = $request->validate(['version' => 'required|string|size:64']);
            abort_unless(hash_equals($record->reviewVersion(), $data['version']), 409, 'This update changed. Reload before withdrawing.');
            $record->update(['status' => 'withdrawn', 'published_at' => null]);
            Audit::record('business.update-withdrawn', $request->user()->id, context: ['business' => $business, 'update' => $update]);
        }, attempts: 3);

        return redirect($return)->with('status', 'Business update withdrawn.');
    }

    public function withdrawSelectedUpdates(Request $request, int $business)
    {
        $return = $this->updateReturn($request, $business);
        $data = $request->validate([
            'updates' => 'required|array|list|min:1|max:10', 'updates.*' => 'required|integer|distinct|min:1',
            'versions' => 'required|array|max:20', 'versions.*' => 'required|string|size:64', 'confirm_withdraw' => 'accepted',
        ]);
        DB::transaction(function () use ($request, $business, $data) {
            Business::lockForUpdate()->findOrFail($business);
            $item = $this->managed($request, $business);
            $site = $request->attributes->get('site');
            $canManageAll = $item->members()->whereKey($request->user()->id)->wherePivotIn('role', ['owner', 'manager'])->exists();
            $records = BusinessUpdate::whereHas('branch', fn ($branch) => $branch->where('business_id', $business)
                ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id)))
                ->when(! $canManageAll, fn ($query) => $query->where('author_id', $request->user()->id))
                ->whereIn('id', $data['updates'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($records->count() === count($data['updates']), 404);
            foreach ($records as $record) {
                if (! in_array($record->status, ['pending', 'approved', 'rejected'], true)
                    || ! isset($data['versions'][$record->id]) || ! hash_equals($record->reviewVersion(), $data['versions'][$record->id])) {
                    throw ValidationException::withMessages(['updates' => 'A selected update changed or cannot be withdrawn. No updates changed.']);
                }
            }
            foreach ($records as $record) {
                $record->update(['status' => 'withdrawn', 'published_at' => null]);
                Audit::record('business.update-withdrawn', $request->user()->id, context: ['business' => $business, 'update' => $record->id]);
            }
        }, attempts: 3);

        return redirect($return)->with('status', count($data['updates']).' business updates withdrawn.');
    }

    private function updateFilters(): array
    {
        return ['status' => 'nullable|in:pending,approved,rejected,withdrawn', 'q' => 'nullable|string|max:100',
            'type' => 'nullable|in:announcement,promotion,update', 'branch' => 'nullable|integer|min:1', 'reference' => 'nullable|integer|min:1', 'sort' => 'nullable|in:newest,oldest'];
    }

    private function updateReturn(Request $request, int $business): string
    {
        $filters = ReturnFilters::validated($request, $this->updateFilters());

        return LocationScope::detailUrl('/account/businesses/'.$business.'/updates', $filters, $request->has('return_filters') ? '#business-update-results' : '');
    }

    private function lockedUpdate(Request $request, int $business, int $update): BusinessUpdate
    {
        Business::lockForUpdate()->findOrFail($business);
        $item = $this->managed($request, $business);
        $record = BusinessUpdate::with('branch.business')->whereHas('branch', fn ($branch) => $branch->where('business_id', $business))
            ->lockForUpdate()->findOrFail($update);
        abort_unless($record->author_id === $request->user()->id || $item->members()->whereKey($request->user()->id)->wherePivotIn('role', ['owner', 'manager'])->exists(), 404);
        LocationScope::forPublication($request->attributes->get('site'), $record->branch->location_id);

        return $record;
    }

    private function managed(Request $request, int $id): Business
    {
        return Business::managedBy($request->user()->id)->findOrFail($id);
    }

    private function profileRules(): array
    {
        return [
            'description' => 'nullable|string|max:2500', 'website' => 'nullable|url:http,https|max:255',
            'public_email' => 'nullable|email|max:254', 'phone' => 'nullable|string|max:32',
            'hours' => 'nullable|string|max:1000',
        ];
    }
}
