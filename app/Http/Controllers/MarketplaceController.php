<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveListing;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\Location;
use App\Support\AccountRestrictions;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\BrowseReturn;
use App\Support\KeywordSearch;
use App\Support\ListingPhotos;
use App\Support\LocationScope;
use App\Support\Marketplace;
use App\Support\MarketplaceCategories;
use App\Support\MarketplaceSearch;
use App\Support\NetworkUrl;
use App\Support\PublicationPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class MarketplaceController extends Controller
{
    public function __construct(private readonly Marketplace $marketplace) {}

    public function index(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->marketplace->enabled($site), 404);
        $categories = $this->categories();
        $categoryGroups = MarketplaceCategories::grouped($categories->all());
        $filters = MarketplaceSearch::filters($request, $site, $categoryGroups);
        // Location is a browsing scope, not a search term. A location-only
        // visit still starts with main categories; search, direct legacy leaf
        // links and explicit "View all" show listing results immediately.
        $isDiscovery = ! $request->is('api/*')
            && ! isset($filters['category']) && ! isset($filters['group']) && ! isset($filters['view'])
            && ! array_intersect_key($filters, array_flip(['q', 'condition', 'negotiable', 'min_price', 'max_price', 'sort', 'radius']));
        $selectedGroup = $filters['group'] ?? null;
        $query = MarketplaceSearch::matching($site, $filters, $categories->all());
        // The category chooser needs no listing query or count on large datasets.
        $items = $isDiscovery ? null : $query->latest('published_at')->orderByDesc('id')->paginate(18)->appends(LocationScope::preserveAll($filters + ['view' => 'all']));

        if ($request->is('api/*')) {
            return response()->json([
                'data' => $items->map(fn (Listing $listing) => $this->publicData($listing)),
                'meta' => ['page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total()],
            ]);
        }

        $browseContext = $items ? BrowseReturn::capture($request, 'from_marketplace', $filters + ['view' => 'all'], $items->currentPage()) : [];

        return view('marketplace.index', [
            'browseContext' => $browseContext,
            'items' => $items, 'filters' => $filters, 'categories' => $categories,
            'categoryGroups' => $categoryGroups, 'selectedGroup' => $selectedGroup, 'isDiscovery' => $isDiscovery,
            'removableFilters' => MarketplaceSearch::removableFilters($filters, $categories->all(), $categoryGroups),
            'sortOptions' => MarketplaceSearch::SORT_OPTIONS, 'activeFilterCount' => count(array_diff_key($filters, ['location' => true, 'view' => true, 'category' => true, 'group' => true])),
            'locations' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
        ]);
    }

    public function show(Request $request, int $listing)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->marketplace->enabled($site), 404);
        $item = $this->marketplace->visible($site)->with('seller:id,name,created_at')->whereKey($listing)->firstOrFail();
        $owner = $this->marketplace->canonicalSite($item);
        $canonical = NetworkUrl::to($owner, '/marketplace/'.$item->id);

        // Browsing stays on the visitor's portal; search engines use the single
        // canonical community URL. City portals still enforce their own scope.
        $related = $this->marketplace->visible($site)->whereKeyNot($item->id)
            ->where('category', $item->category)->orderByRaw('CASE WHEN location_id = ? THEN 0 ELSE 1 END', [$item->location_id])
            ->latest('published_at')->latest('id')->limit(4)->get();
        $recent = $this->marketplace->visible($site)->whereKeyNot($item->id)
            ->where('location_id', $item->location_id)->whereNotIn('id', $related->pluck('id'))
            ->latest('published_at')->latest('id')->limit(4)->get();

        $member = $request->user();
        // These buyer actions are not displayed to guests or the seller.
        $isBuyer = $member && $member->id !== $item->user_id;
        $saved = $isBuyer && DB::table('listing_favourites')->where(['user_id' => $member->id, 'listing_id' => $item->id])->exists();
        $conversation = $isBuyer
            ? Conversation::where(['buyer_id' => $member->id, 'listing_id' => $item->id])->first()
            : null;
        $reported = $isBuyer && DB::table('listing_reports')->where(['listing_id' => $item->id, 'reporter_id' => $member->id])->exists();
        // Existing conversations remain accessible for history; the chat and
        // message submission endpoints independently enforce current blocks.
        $messagingBlocked = $isBuyer && ! $conversation && (AccountRestrictions::blocked($item->user_id)
            || DB::table('user_blocks')->where(fn ($query) => $query->where(['user_id' => $member->id, 'blocked_id' => $item->user_id])->orWhere(['user_id' => $item->user_id, 'blocked_id' => $member->id]))->exists());
        $sellerListingCount = $this->marketplace->visible($site)->where('user_id', $item->user_id)->count();

        $browseContext = BrowseReturn::read($request, 'from_marketplace');
        $browseReturn = BrowseReturn::url($browseContext);
        $details = Marketplace::details($item);
        $structuredData = Marketplace::structuredData($item, $canonical, $details);

        return view('marketplace.show', compact('browseContext', 'browseReturn', 'item', 'canonical', 'details', 'structuredData', 'related', 'recent', 'saved', 'conversation', 'sellerListingCount', 'reported', 'messagingBlocked'));
    }

    public function create(Request $request)
    {
        $category = $request->query('category');
        $item = new Listing;
        if (is_string($category) && strlen($category) <= 64 && ListingCategory::whereKey($category)->exists()) {
            $item->category = $category;
        }

        return $this->form($request, $item);
    }

    public function store(SaveListing $request, ListingPhotos $photos)
    {
        abort_unless($this->marketplace->enabled($request->attributes->get('site')), 404);
        $data = $request->attributesForPersistence();
        $filters = $request->is('api/*') ? [] : $this->sellerReturnFilters($request);
        // A browser retry of a completed form is not another listing. The
        // web route serializes this session; API callers retain their contract.
        $token = $request->is('api/*') ? null : $request->validated('submission_token');
        $receipts = $token ? $request->session()->get('listing_submission_receipts', []) : [];
        $receiptKey = $token ? $request->user()->id.':'.$request->attributes->get('site')->id.':'.$token : null;
        if ($receiptKey && isset($receipts[$receiptKey])) {
            return redirect($this->sellerReturnPath($filters))->with('status', 'This form was already submitted. Check My listings.');
        }
        $media = $photos->store($request->file('photos', []));
        try {
            $item = DB::transaction(function () use ($request, $data, $media) {
                $item = Listing::create($data + ['user_id' => $request->user()->id, 'status' => 'pending']);
                $item->media()->createMany($media);
                $this->marketplace->history($item, null, $request->user()->id);
                if (PublicationPolicy::allows('listings', $request->user(), $item->location_id)) {
                    $this->marketplace->changeStatus($item, 'active', null, 'Published by configured automatic approval policy.', notifyOwner: false);
                    Audit::record('marketplace.listing.auto-approved', null, context: ['listing' => $item->id]);
                }

                return $item;
            });
        } catch (Throwable $exception) {
            $photos->delete($media);
            throw $exception;
        }
        if ($request->is('api/*')) {
            return response()->json(['data' => $this->publicData($item) + ['status' => $item->status]], 201);
        }

        if ($receiptKey) {
            $receipts[$receiptKey] = true;
            $request->session()->put('listing_submission_receipts', array_slice($receipts, -20, null, true));
        }

        return redirect($this->sellerReturnPath($filters))->with('status', $item->status === 'active' ? 'Your listing was published.' : 'Your listing was submitted for review.');
    }

    public function mine(Request $request)
    {
        $site = $request->attributes->get('site');

        abort_unless($this->marketplace->enabled($site), 404);
        BoundedPages::validate($request);
        $statuses = ['active', 'pending', 'expired', 'rejected', 'sold'];
        $asOf = now();
        $effectiveStatus = "CASE WHEN status = 'active' AND (expires_at IS NULL OR expires_at <= ?) THEN 'expired' ELSE status END";
        $filters = $request->validate($this->sellerFilterRules());
        if ($site->location_id !== null && isset($filters['location']) && (int) $filters['location'] !== $site->location_id) {
            throw ValidationException::withMessages(['location' => 'Use CanadaMB to manage listings in another community.']);
        }
        $owned = Listing::query()->where('user_id', $request->user()->id)
            ->whereIn('status', $statuses)
            ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id));
        $places = $site->isNetwork() ? Location::whereIn('id', (clone $owned)->select('location_id'))->orderBy('name')->get(['id', 'name']) : collect();
        $categories = $this->categories();
        $matching = $owned->when($filters['location'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']));
        if (($filters['expiry'] ?? null) === 'soon') {
            $matching->where('status', 'active')->where('expires_at', '>', $asOf)->where('expires_at', '<=', $asOf->copy()->addDays(7));
        } elseif (($filters['expiry'] ?? null) === 'ended') {
            $matching->whereRaw($effectiveStatus.' = ?', [$asOf, 'expired']);
        }
        $statusTotals = (clone $matching)->selectRaw($effectiveStatus." AS effective_status, COUNT(*) AS total, SUM(CASE WHEN status = 'active' AND expires_at > ? AND expires_at <= ? THEN 1 ELSE 0 END) AS soon_total", [$asOf, $asOf, $asOf->copy()->addDays(7)])->groupBy('effective_status')->get();
        $counts = $statusTotals->pluck('total', 'effective_status');
        $soonCount = (int) $statusTotals->sum('soon_total');
        $query = $matching->with(['location', 'media', 'categoryRecord'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->whereRaw($effectiveStatus.' = ?', [$asOf, $status]));
        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->oldest()->orderBy('id'),
            'price-low' => $query->orderBy('price_cents')->latest('id'),
            'price-high' => $query->orderByDesc('price_cents')->latest('id'),
            'expiry' => $query->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')->orderBy('expires_at')->latest('id'),
            default => $query->latest()->latest('id'),
        };
        // Use the same effective-status totals, including unswept expiries.
        $total = isset($filters['status']) ? (int) ($counts[$filters['status']] ?? 0) : (int) $counts->sum();
        $items = $query->paginate(18, total: $total)->appends($filters + LocationScope::detailParams());

        return view('marketplace.mine', compact('items', 'counts', 'statuses', 'filters', 'places', 'categories', 'asOf', 'soonCount'));
    }

    public function history(Request $request, int $listing)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->marketplace->enabled($site), 404);
        $item = Listing::with('location')->where('user_id', $request->user()->id)
            ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))->findOrFail($listing);

        return redirect(LocationScope::detailUrl('/account/listings', ['reference' => $item->id]));
    }

    public function duplicate(Request $request, int $listing)
    {
        $source = $this->owned($request, $listing);
        abort_unless(in_array($source->sellerStatus(), ['sold', 'expired', 'rejected'], true), 409);
        $item = new Listing($source->only(['location_id', 'title', 'description', 'category', 'condition', 'price_cents', 'negotiable', 'attributes']));

        return $this->form($request, $item, $source->location);
    }

    public function edit(Request $request, int $listing)
    {
        $item = $this->owned($request, $listing);
        abort_unless(in_array($item->status, ['pending', 'active', 'expired', 'rejected'], true), 409);

        return $this->form($request, $item);
    }

    public function update(SaveListing $request, int $listing, ListingPhotos $photos)
    {
        abort_unless($this->marketplace->enabled($request->attributes->get('site')), 404);
        $editable = $this->owned($request, $listing);
        abort_unless(in_array($editable->status, ['pending', 'active', 'expired', 'rejected'], true), 409);
        abort_unless(hash_equals($editable->reviewVersion(), $request->validated('version')), 409, 'Listing changed. Reload before editing.');
        if ($request->boolean('manage_photos') && ! hash_equals($editable->photoVersion(), (string) $request->validated('photo_version'))) {
            throw ValidationException::withMessages(['photos' => 'The existing photos changed. Reload the editor before trying again.']);
        }
        $data = $request->attributesForPersistence();
        $filters = $this->sellerReturnFilters($request);
        $media = $photos->store($request->file('photos', []));
        try {
            [$removed, $message] = DB::transaction(function () use ($request, $listing, $data, $media) {
                $item = $this->owned($request, $listing, true);
                abort_unless(in_array($item->status, ['pending', 'active', 'expired', 'rejected'], true), 409);
                abort_unless(hash_equals($item->reviewVersion(), $request->validated('version')), 409, 'Listing changed. Reload before editing.');
                $item->fill($data);
                $changed = $item->isDirty() || $media !== [];
                $removed = [];
                if ($request->boolean('manage_photos')) {
                    if (! hash_equals($item->photoVersion(), (string) $request->validated('photo_version'))) {
                        throw ValidationException::withMessages(['photos' => 'The existing photos changed. Reload the editor before trying again.']);
                    }
                    $current = $item->media()->get()->keyBy('id');
                    $keep = array_map('intval', $request->validated('keep_photos', []));
                    if (array_diff($keep, $current->keys()->all()) || count($keep) + count($media) > 5) {
                        throw ValidationException::withMessages(['photos' => 'Keep only photos from this listing, with at most five photos in total.']);
                    }
                    $changed = $changed || $keep !== $current->keys()->all();
                    $discard = $current->except($keep);
                    $removed = $discard->values()->toArray();
                    $item->media()->whereIn('id', $discard->modelKeys())->delete();
                    // Move retained photos only when their order or positions change.
                    if ($keep !== $current->keys()->all()) {
                        foreach ($keep as $position => $id) {
                            $current[$id]->update(['position' => 100 + $position]);
                        }
                        foreach ($keep as $position => $id) {
                            $current[$id]->update(['position' => $position]);
                        }
                    }
                    foreach ($media as $position => $photo) {
                        $item->media()->create(array_replace($photo, ['position' => count($keep) + $position]));
                    }
                } elseif ($media !== []) {
                    $removed = $item->media()->get()->toArray();
                    $item->media()->delete();
                    $item->media()->createMany($media);
                }
                $needsReview = $changed || in_array($item->sellerStatus(), ['expired', 'rejected'], true);
                if ($needsReview) {
                    $this->marketplace->changeStatus($item, 'pending', $request->user()->id);
                }

                return [$removed, $needsReview ? 'Listing submitted for review.' : 'No changes. Your listing status is unchanged.'];
            });
        } catch (Throwable $exception) {
            $photos->delete($media);
            throw $exception;
        }
        $photos->delete($removed);

        return redirect($this->sellerReturnPath($filters))->with('status', $message);
    }

    public function status(Request $request, int $listing)
    {
        abort_unless($this->marketplace->enabled($request->attributes->get('site')), 404);
        [$filters, $previouslyPublished, $renewed] = DB::transaction(function () use ($request, $listing) {
            $item = $this->owned($request, $listing, true);
            $data = $request->validate(['status' => ['required', Rule::in(['removed', 'sold', 'pending'])], 'version' => 'required|string|size:64']);
            abort_unless(hash_equals($item->reviewVersion(), $data['version']), 409, 'Listing changed. Reload before changing status.');
            abort_unless($item->allowsSellerStatus($data['status']), 409);
            $filters = $this->sellerReturnFilters($request);
            $previouslyPublished = $item->published_at !== null;
            $renewed = $data['status'] === 'pending' && $previouslyPublished
                && PublicationPolicy::allows('listings', $request->user(), $item->location_id);
            $this->marketplace->changeStatus($item, $renewed ? 'active' : $data['status'], $request->user()->id);
            if ($renewed) {
                Audit::record('marketplace.listing.auto-renewed', $request->user()->id, context: ['listing' => $item->id]);
            }

            return [$filters, $previouslyPublished, $renewed];
        });

        $message = match ($request->input('status')) {
            'sold' => 'Listing marked sold and removed from Marketplace.',
            'pending' => $renewed ? 'Listing renewed for 7 days.' : ($previouslyPublished
                ? 'Renewal submitted for review. Once approved, the listing is available for another 7 days.'
                : 'Listing submitted for review. Publication begins once approved.'),
            'removed' => 'Listing removed from your dashboard and Marketplace.',
        };

        return redirect($this->sellerReturnPath($filters))->with('status', $message);
    }

    public function batchStatus(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->marketplace->enabled($site), 404);
        $data = $request->validate([
            'status' => 'required|in:sold,pending',
            'listings' => 'required|array|list|min:1|max:10',
            'listings.*' => 'required|integer|distinct|min:1',
            'versions' => 'required|array|max:18', 'versions.*' => 'required|string|size:64',
            'confirm_batch' => 'accepted',
        ]);
        $member = $request->user()->id;
        $filters = $this->sellerReturnFilters($request);
        DB::transaction(function () use ($data, $member, $site) {
            $items = Listing::where('user_id', $member)->where('status', '!=', 'removed')
                ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))
                ->whereIn('id', $data['listings'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($data['listings']), 404);
            foreach ($items as $item) {
                if (! isset($data['versions'][$item->id]) || ! hash_equals($item->reviewVersion(), $data['versions'][$item->id])) {
                    throw ValidationException::withMessages(['listings' => 'A selected listing changed. Reload and select again.']);
                }
                if (! $item->allowsSellerStatus($data['status'])) {
                    throw ValidationException::withMessages(['listings' => 'All selected listings must be eligible for the requested action. No listings changed.']);
                }
            }
            foreach ($items as $item) {
                $this->marketplace->changeStatus($item, $data['status'], $member);
            }
        }, attempts: 3);

        return redirect($this->sellerReturnPath($filters))->with('status', count($data['listings']).($data['status'] === 'sold'
            ? ' selected listings marked sold.' : ' selected renewals submitted for review.'));
    }

    private function sellerFilterRules(): array
    {
        return [
            'status' => 'nullable|in:active,pending,expired,rejected,sold',
            'q' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'integer', 'min:1'],
            'category' => ['nullable', 'string', 'exists:listing_categories,slug'],
            'reference' => ['nullable', 'integer', 'min:1'],
            'expiry' => ['nullable', 'in:soon,ended'],
            'sort' => ['nullable', 'in:newest,oldest,price-low,price-high,expiry'],
        ];
    }

    private function sellerReturnFilters(Request $request): array
    {
        $rules = ['return_filters' => 'nullable|array'];
        foreach ($this->sellerFilterRules() as $key => $rule) {
            $rules['return_filters.'.$key] = $rule;
        }
        $data = $request->validate($rules);
        $filters = array_intersect_key($data['return_filters'] ?? [], $this->sellerFilterRules());
        $site = $request->attributes->get('site');
        if ($site->location_id !== null && isset($filters['location']) && (int) $filters['location'] !== $site->location_id) {
            throw ValidationException::withMessages(['return_filters.location' => 'Use CanadaMB to manage listings in another community.']);
        }

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    private function sellerReturnPath(array $filters): string
    {
        return LocationScope::detailUrl('/account/listings', $filters);
    }

    private function form(Request $request, Listing $item, ?Location $duplicateLocation = null)
    {
        $site = $request->attributes->get('site');
        abort_unless($this->marketplace->enabled($site), 404);

        $returnFilters = $this->sellerReturnFilters($request);

        return view('marketplace.form', [
            'returnFilters' => $returnFilters, 'returnUrl' => $this->sellerReturnPath($returnFilters),
            'item' => $item, 'categories' => $this->categories(), 'conditions' => Marketplace::CONDITIONS,
            'fields' => Marketplace::FIELDS, 'locations' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'suggestedLocation' => $item->exists ? null : ($duplicateLocation ?? LocationScope::currentBrowsing($site)),
            'duplicating' => $duplicateLocation !== null,
            'photoVersion' => $item->exists ? $item->photoVersion() : null,
        ]);
    }

    private function owned(Request $request, int $id, bool $lock = false): Listing
    {
        $site = $request->attributes->get('site');

        return Listing::where('user_id', $request->user()->id)->where('status', '!=', 'removed')
            ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function categories()
    {
        return ListingCategory::orderBy('name')->pluck('name', 'slug');
    }

    private function publicData(Listing $listing): array
    {
        return [
            'id' => $listing->id, 'title' => $listing->title, 'description' => $listing->description,
            'category' => $listing->category, 'location' => $listing->location->name,
            'price_cents' => $listing->price_cents, 'negotiable' => $listing->negotiable,
            'condition' => $listing->condition, 'published_at' => $listing->published_at,
        ];
    }
}
