<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\BusinessUpdate;
use App\Models\Location;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BrowseReturn;
use App\Support\BusinessAccess;
use App\Support\BusinessActors;
use App\Support\BusinessDirectory;
use App\Support\BusinessMatches;
use App\Support\BusinessMedia;
use App\Support\BusinessOwnership;
use App\Support\BusinessVerification;
use App\Support\CommunityRadius;
use App\Support\JobBoard;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\NetworkUrl;
use App\Support\ProfilePublicationReviews;
use App\Support\PublicationCommunity;
use App\Support\PublicationPolicy;
use App\Support\ReturnFilters;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{
    private const CREATION_DRAFT = 'business.creation_draft';

    public function __construct(private readonly BusinessDirectory $directory) {}

    public function index(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);
        $filters = $request->validate(BrowseReturn::businessRules($site));
        $selectedPlace = $site->isNetwork() ? LocationScope::forBrowsing($site, $filters['location'] ?? null) : null;
        $radiusIds = null;
        $radiusDistances = [];
        if (isset($filters['radius'])) {
            $origin = $selectedPlace;
            if (CommunityRadius::point($origin) === null) {
                throw ValidationException::withMessages(['radius' => 'Choose a community with known coordinates to search by distance.']);
            }
            $filters['radius'] = (int) $filters['radius'];
            try {
                $radiusDistances = CommunityRadius::distances($origin, $filters['radius'], rejectOverflow: true);
            } catch (ValidationException $exception) {
                if ($request->expectsJson()) {
                    throw $exception;
                }
                unset($filters['radius']);
                if (($filters['sort'] ?? null) === 'nearest') {
                    unset($filters['sort']);
                }

                return redirect('/businesses?'.http_build_query($filters, '', '&', PHP_QUERY_RFC3986))
                    ->withErrors($exception->errors())->header('Cache-Control', 'private, no-store');
            }
            $radiusIds = array_keys($radiusDistances);
        } elseif (($filters['sort'] ?? null) === 'nearest') {
            unset($filters['sort']);
        }
        $locationIds = $radiusIds;
        if ($radiusIds === null && $site->isNetwork() && filled($filters['location'] ?? null)) {
            $locationIds = $selectedPlace ? [$selectedPlace->id] : [];
        }
        $matching = $this->directory->browse($site, $locationIds)
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['name', 'description']));
        if (isset($filters['contact'])) {
            $column = match ($filters['contact']) {
                'email' => 'public_email',
                'phone' => 'phone',
                default => 'website',
            };
            $matching->whereNotNull($column)->where($column, '!=', '');
        }
        $category = $filters['category'] ?? null;
        $categoryCounts = (clone $matching)->selectRaw('category, COUNT(*) as total')->groupBy('category')->pluck('total', 'category');
        $query = $matching->when($category !== null, fn ($query) => $query->where('category', $category));
        if ($radiusIds !== null) {
            $query->with([
                'openLocations' => fn ($branch) => $branch->select(['id', 'business_id', 'location_id'])->whereIntegerInRaw('location_id', $radiusIds),
                'openLocations.location:id,name,slug,type,province,selectable,latitude,longitude',
            ]);
        } elseif (! $selectedPlace && ! $site->location_id) {
            $query->with(['openLocations:id,business_id,location_id', 'openLocations.location:id,name']);
        }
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
        $total = $category === null ? (int) $categoryCounts->sum() : (int) ($categoryCounts[$category] ?? 0);
        $businesses = $query->paginate(18, total: $total)->appends(LocationScope::preserveAll($filters));

        $searchContext = BrowseReturn::capture($request, 'from_businesses', $filters, $businesses->currentPage())['from_businesses'] ?? [];

        $businessLogos = BusinessMedia::approvedLogos($businesses->pluck('id')->all());

        return view('business.index', compact('businesses', 'filters', 'categoryCounts', 'searchContext', 'radiusDistances', 'selectedPlace', 'businessLogos') + [
            'categories' => BusinessDirectory::CATEGORIES,
            'places' => $site->isNetwork()
                ? Location::selectable()->orderBy('name')->orderBy('id')->get(['id', 'slug', 'name', 'type', 'province', 'selectable', 'latitude', 'longitude'])
                : collect(),
        ]);
    }

    public function show(Request $request, string $slug)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);
        $visible = $this->directory->visible($site);
        $business = (clone $visible)->with('openLocations.location')->where('slug', $slug)->first();
        if (! $business) {
            $previous = Business::whereIn('status', ['active', 'merged'])->where('slug', $slug)->firstOrFail();
            $redirects = $previous->consolidated_into_id
                ? [(int) $previous->consolidated_into_id]
                : DB::table('business_claims')->where('business_id', $previous->id)->where('status', 'approved')
                    ->whereNotNull('awarded_business_id')->distinct()->pluck('awarded_business_id')->all();
            $destinations = $visible->where(fn ($query) => $query->whereKey($redirects)->orWhereIn('id',
                Business::whereKey($redirects)->whereNotNull('consolidated_into_id')->select('consolidated_into_id')))
                ->limit(2)->pluck('slug');
            abort_unless($destinations->count() === 1, 404);

            return redirect(LocationScope::detailUrl('/businesses/'.$destinations->first()), 301);
        }
        BoundedPages::validate($request);
        $owner = $this->directory->canonicalSite($business);
        $canonical = NetworkUrl::to($owner, '/businesses/'.$business->slug);
        $multiCommunity = $business->openLocations->pluck('location_id')->unique()->count() > 1;
        $branches = $business->openLocations->sortBy('id')->when($site->location_id, fn ($locations, $id) => $locations->where('location_id', $id));
        $browseContext = BrowseReturn::read($request, 'from_businesses') ?: BrowseReturn::read($request, 'from_business_updates');
        $searchReturn = BrowseReturn::url($browseContext);
        $updates = $this->directory->updates($site->location_id)->whereIn('business_location_id', $branches->pluck('id'))->paginate(12)->appends($browseContext + LocationScope::detailParams());
        $claimed = $business->members()->wherePivot('role', 'owner')->exists();
        $verifiedOwner = $claimed && BusinessVerification::verifiedOwner($business);
        $member = $request->user();
        $claimable = ! $claimed && $business->members()->doesntExist();
        $canClaim = $claimable && $member?->hasVerifiedEmail();
        $pendingClaim = $canClaim && DB::table('business_claims')->where([
            'business_id' => $business->id, 'user_id' => $member->id, 'status' => 'pending',
        ])->exists();

        $jobs = app(JobBoard::class);
        $openJobs = $jobs->enabled($site)
            ? $jobs->visible($site->location_id)->whereIn('business_location_id', $branches->pluck('id'))->latest('published_at')->limit(6)->get()
            : collect();
        $managesProfile = $member?->hasVerifiedEmail() && $business->members()->whereKey($member->id)
            ->wherePivotIn('role', ['owner', 'manager', 'editor'])->exists();

        $sources = DB::table('business_sources')->whereIn('id', $branches->pluck('source_id')->filter()->unique())->get(['id', 'name', 'license', 'url'])->keyBy('id');

        return view('business.show', compact('business', 'branches', 'updates', 'claimed', 'claimable', 'canClaim', 'pendingClaim', 'verifiedOwner', 'canonical', 'openJobs', 'managesProfile', 'multiCommunity', 'sources', 'searchReturn'));
    }

    public function updates(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);

        $filters = $request->validate(BrowseReturn::updateRules($site));
        $place = LocationScope::forBrowsing($site, $filters['location'] ?? null);
        $updates = $this->directory->updates($place?->id)
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
            ->paginate(18)->appends(LocationScope::preserveAll($filters));

        $browseContext = BrowseReturn::capture($request, 'from_business_updates', $filters, $updates->currentPage());

        return view('business.updates', [
            'browseContext' => $browseContext,
            'updates' => $updates,
            'place' => $place,
            'places' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'filters' => $filters,
        ]);
    }

    public function claimLocations(Request $request, string $slug)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);
        $business = $this->directory->visible($site)->where('slug', $slug)->whereDoesntHave('members')->firstOrFail();
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'branch_ids' => 'nullable|array|max:100',
            'branch_ids.*' => 'integer|min:1|distinct', 'review' => 'nullable|boolean']);
        $search = $filters['q'] ?? $business->name;
        $selected = BusinessOwnership::eligibleBranches($business, $site)->whereKey($filters['branch_ids'] ?? [])
            ->orderBy('id')->get();
        $branches = BusinessOwnership::claimBranches($business, $site)->each(fn ($branch) => $branch->setRelation('business', $business))
            ->concat($selected)->keyBy('id');
        if (filled($search)) {
            $matches = BusinessOwnership::eligibleBranches($business, $site)->where('business_id', '!=', $business->id)
                ->whereHas('business', fn ($query) => KeywordSearch::apply($query, $search, ['name']))
                ->orderBy('id')->limit(20)->get();
            $branches = $branches->union($matches->keyBy('id'));
        }
        $review = (bool) ($filters['review'] ?? false) && $selected->contains('business_id', $business->id);

        return response()->view('business.claim-locations', compact('business', 'branches', 'selected', 'search', 'review'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function claim(Request $request, string $slug)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->directory->enabled($site), 404);
        DB::transaction(function () use ($site, $slug, $request) {
            $business = $this->directory->visible($site)->where('slug', $slug)->firstOrFail();
            if ($business->members()->exists()) {
                throw ValidationException::withMessages(['claim' => 'This profile already has an owner. Contact the network for a dispute.']);
            }
            if (DB::table('business_claims')->where([
                'business_id' => $business->id, 'user_id' => $request->user()->id, 'status' => 'pending',
            ])->exists()) {
                throw ValidationException::withMessages(['claim' => 'You already have a claim waiting for review.']);
            }
            $data = $request->validate(['contact_email' => 'required|email|max:254', 'evidence' => 'required|string|min:30|max:2400',
                'branch_ids' => 'sometimes|required|array|min:1', 'branch_ids.*' => 'required|integer|min:1|distinct']);
            $available = BusinessOwnership::claimBranches($business, $site);
            $requested = $data['branch_ids'] ?? ($available->count() === 1 ? $available->modelKeys() : []);
            $eligible = BusinessOwnership::eligibleBranches($business, $site)->whereKey($requested);
            $profiles = (clone $eligible)->pluck('business_id')->unique()->all();
            $locked = Business::whereKey($profiles)->orderBy('id')->lockForUpdate()->get();
            $selected = $eligible->orderBy('id')->lockForUpdate()->get();
            $taken = $locked->contains(fn (Business $profile) => $profile->status !== 'active' || $profile->members()->lockForUpdate()->exists());
            if ($taken || $selected->count() !== count($requested) || ! $selected->contains('business_id', $business->id)
                || $selected->pluck('business_id')->diff($profiles)->isNotEmpty()) {
                throw ValidationException::withMessages(['branch_ids' => 'Select available locations, including one from this profile.']);
            }
            if (DB::table('business_claims')->where(['user_id' => $request->user()->id, 'status' => 'pending'])->get()
                ->contains(fn ($claim) => (int) $claim->business_id === $business->id
                    || array_intersect($selected->modelKeys(), array_column(BusinessOwnership::scope($claim), 'id')))) {
                throw ValidationException::withMessages(['claim' => 'You already have a claim waiting for review for these locations.']);
            }
            unset($data['branch_ids']);
            $scope = BusinessOwnership::snapshot($selected);
            $verification = BusinessVerification::enabled() ? BusinessVerification::validate($request, false) : null;
            $claim = DB::table('business_claims')->insertGetId($data + [
                'business_id' => $business->id, 'user_id' => $request->user()->id, 'status' => 'pending',
                'branch_scope' => json_encode($scope, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($verification !== null) {
                BusinessVerification::record($business->id, $request->user()->id, $claim, $verification + ['business_email' => $data['contact_email'], 'authority_evidence' => $data['evidence']]);
            }
            Audit::record('business.claim-submitted', $request->user()->id, context: ['claim' => $claim, 'business' => $business->id, 'branch_ids' => $selected->modelKeys()]);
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

        $draft = $this->creationDraft($request);
        if ($draft) {
            $old = $request->session()->getOldInput();
            $request->session()->now('_old_input', (($old['business_editor'] ?? null) === '1' ? $old : []) + $draft['input']);
        }
        $matchCards = $draft ? BusinessMatches::cards($draft['matches'], $site, $request->user()->id) : [];

        return response()->view('business.form', [
            'draft' => $draft, 'matchCards' => $matchCards, 'business' => new Business, 'places' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'branches' => collect(), 'categories' => BusinessDirectory::CATEGORIES,
            'suggestedLocation' => LocationScope::currentBrowsing($site),
        ])->header('Cache-Control', 'private, no-store');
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
        $draft = $this->creationDraft($request);
        $includeRemote = $site->isNetwork() || $this->directory->enabled(NetworkUrl::main());
        try {
            $published = DB::transaction(function () use ($request, $data, $place, $verification, $draft, $includeRemote) {
                // Serialize creation within a community before checking normalized matches.
                $location = Location::lockForUpdate()->findOrFail($place);
                $match = BusinessMatches::find($data, $location, $includeRemote);
                $match['blocked'] = $match['blocked'] || BusinessDirectory::branchAtAddress($data['name'], $data['address'], $place) !== null;
                $confirmed = $request->input('confirm_match');
                $reviewed = $draft && is_string($confirmed) && hash_equals($draft['token'], $confirmed)
                    && hash_equals($draft['fingerprint'], $match['fingerprint']);
                if ($match['blocked'] || $match['matches'] && ! $reviewed) {
                    return $match;
                }

                // Independent evidence must still be signed off before a verified profile is activated.
                $publish = $verification === null && PublicationPolicy::allows('businesses', $request->user(), $place);
                $branch = [
                    'location_id' => $place, 'address' => $data['address'],
                    'address_key' => BusinessDirectory::addressKey($data['name'], $data['address']),
                ];
                $business = Business::create(collect($data)->except('address', 'location_id')->all() + [
                    'slug' => BusinessDirectory::slug($data['name']), 'status' => $publish ? 'active' : 'pending',
                ]);
                $business->locations()->create($branch);
                $business->members()->attach($request->user()->id, ['role' => 'owner']);
                if ($verification !== null) {
                    BusinessVerification::record($business->id, $request->user()->id, null, $verification);
                }
                if ($publish) {
                    Audit::record('business.auto-approved', $request->user()->id, context: ['business' => $business->id]);
                }

                return $publish;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['address' => 'This business and address already appear in the directory. Please request a claim.']);
        }

        if (is_array($published)) {
            $input = array_replace($data, ['location_id' => $place], $verification ? $verification + ['authority_declaration' => 1] : []);
            $request->session()->put(self::CREATION_DRAFT, $published + [
                'input' => $input, 'user' => $request->user()->id, 'site' => $site->id, 'token' => Str::random(48),
            ]);
            $response = redirect(LocationScope::detailUrl('/account/businesses/new', [], '#business-matches'));
            if ($published['blocked']) {
                $message = 'A profile already matches this business and location.';
                if ($request->expectsJson()) {
                    throw ValidationException::withMessages(['address' => $message]);
                }
                $response->withErrors(['address' => $message]);
            }

            return $response;
        }

        $request->session()->forget(self::CREATION_DRAFT);

        return redirect(LocationScope::detailUrl('/account/businesses'))->with('status', $published ? 'Business profile published.' : 'Business profile submitted for review.');
    }

    private function creationDraft(Request $request): ?array
    {
        $draft = $request->session()->get(self::CREATION_DRAFT);

        return $draft && $draft['user'] === $request->user()->id && $draft['site'] === $request->attributes->get('site')->id ? $draft : null;
    }

    public function edit(Request $request, int $business)
    {
        $item = $this->managed($request, $business);
        $site = $request->attributes->get('site');
        $branches = $item->locations()->with('location')->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))->get();

        $recentUpdates = BusinessUpdate::with('branch.location')->whereIn('business_location_id', $branches->pluck('id'))
            ->latest('id')->limit(10)->get();
        $directoryEnabled = $this->directory->enabled($site);

        $canEditBranches = $item->status === 'active' && $item->members()->whereKey($request->user()->id)->wherePivotIn('role', ['owner', 'manager'])->exists();

        return view('business.form', ['business' => $item, 'branches' => $branches, 'recentUpdates' => $recentUpdates,
            'directoryEnabled' => $directoryEnabled, 'canEditBranches' => $canEditBranches]);
    }

    public function update(Request $request, int $business)
    {
        $this->managed($request, $business);
        $data = $request->validate($this->profileRules() + ['version' => 'required|string|size:64']);
        $queued = DB::transaction(function () use ($request, $business, $data) {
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
            abort_unless(in_array($item->status, ['pending', 'active'], true), 409);
            $changes = collect($data)->except('version')->all();
            if (! $item->fill($changes)->isDirty()) {
                return false;
            }
            if ($item->status === 'active' && ! PublicationPolicy::allowsForLocations('businesses', $request->user(),
                $item->openLocations()->pluck('location_id')->all(), 'edit')) {
                ProfilePublicationReviews::queue('business', $item->id, $request->user()->id, $data['version'], $changes);

                return true;
            }
            ProfilePublicationReviews::discard('business', $item->id);
            ProfilePublicationReviews::saveBusiness($item, $request->user()->id);

            return false;
        });

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business))->with('status', $queued ? 'Business profile changes submitted for review.' : 'Business profile saved.');
    }

    public function updateLocation(Request $request, int $business, int $branch)
    {
        $data = $request->validate(collect($this->profileRules())->only(BusinessLocation::DETAIL_FIELDS)->all() + [
            'version' => 'required|string|size:64',
        ]);
        $queued = DB::transaction(function () use ($request, $business, $branch, $data) {
            $item = Business::lockForUpdate()->findOrFail($business);
            abort_unless($item->status === 'active' && BusinessActors::currentMember($item, $request->user()->id, ['owner', 'manager']), 404);
            $site = $request->attributes->get('site');
            $location = $item->openLocations()
                ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))
                ->lockForUpdate()->findOrFail($branch);
            abort_unless(hash_equals($location->detailsVersion(), $data['version']), 409);
            $changes = collect($data)->except('version')->all();
            if (! $location->fill($changes)->isDirty()) {
                return false;
            }
            if (! PublicationPolicy::allowsForLocations('business_branches', $request->user(), [$location->location_id], 'edit')) {
                ProfilePublicationReviews::queue('branch', $branch, $request->user()->id, $data['version'], $changes);

                return true;
            }
            ProfilePublicationReviews::discard('branch', $branch);
            ProfilePublicationReviews::saveBranch($location, $request->user()->id);

            return false;
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business, [], '#business-location-'.$branch))
            ->with('status', $queued ? 'Location details submitted for review.' : 'Location details saved.');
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
            $publish = BusinessVerification::mayPublishUpdates($locked)
                && PublicationPolicy::allows('business_updates', $request->user(), $branch->location_id);
            $update = BusinessUpdate::create($data + ['author_id' => $author, 'status' => $publish ? 'approved' : 'pending']);
            if ($update->status === 'approved') {
                $update->forceFill(['published_at' => now()])->save();
                Audit::record('business.update.auto-approved', $author, context: ['business' => $locked->id, 'update' => $update->id]);
            }
            Audit::record('business.update-submitted', $author, context: ['business' => $locked->id, 'update' => $update->id]);

            return $update->status;
        }, attempts: 3);

        return redirect(LocationScope::detailUrl('/account/businesses/'.$business.($request->boolean('return_to_updates') ? '/updates' : '')))->with('status', $created === 'approved' ? 'Business update published.' : ($created ? 'Business update submitted for review.' : 'This update was already submitted.'));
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
                $eligible = $record->status === 'approved' && BusinessVerification::mayPublishUpdates($record->branch->business)
                    && PublicationPolicy::allows('business_updates', $request->user(), $record->branch->location_id, 'edit');
                $record->forceFill(['status' => $eligible ? 'approved' : 'pending', 'published_at' => $eligible ? ($record->published_at ?? now()) : null])->save();
                Audit::record('business.update-revised', $request->user()->id, context: ['business' => $business, 'update' => $update]);

                return $record->status;
            }

            return false;
        }, attempts: 3);

        return redirect($return)->with('status', $changed === 'approved' ? 'Business update published.' : ($changed ? 'Business update submitted for review.' : 'No changes. Your update status is unchanged.'));
    }

    public function withdrawUpdate(Request $request, int $business, int $update)
    {
        $return = $this->updateReturn($request, $business);
        DB::transaction(function () use ($request, $business, $update) {
            $record = $this->lockedUpdate($request, $business, $update);
            abort_unless(in_array($record->status, ['pending', 'approved', 'rejected'], true), 409);
            $data = $request->validate(['version' => 'required|string|size:64']);
            abort_unless(hash_equals($record->reviewVersion(), $data['version']), 409, 'Update changed. Reload before deleting.');
            $record->update(['status' => 'withdrawn', 'published_at' => null]);
            Audit::record('business.update-withdrawn', $request->user()->id, context: ['business' => $business, 'update' => $update]);
        }, attempts: 3);

        return redirect($return)->with('status', 'Update deleted.');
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
