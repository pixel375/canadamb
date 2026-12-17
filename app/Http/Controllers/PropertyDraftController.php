<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\User;
use App\Support\AgentPortfolios;
use App\Support\Audit;
use App\Support\BoundedPages;
use App\Support\KeywordSearch;
use App\Support\ListingPhotos;
use App\Support\LocationScope;
use App\Support\PropertyPublishing;
use App\Support\PropertySubmission;
use App\Support\PublicationCommunity;
use App\Support\PublicProperties;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PropertyDraftController extends Controller
{
    public function index(Request $request)
    {
        $this->owned($request);
        BoundedPages::validate($request);
        $filters = $request->validate($this->ownerFilterRules($request));
        $statuses = $this->workspaceStatuses();
        $owned = $this->owned($request);
        $places = Location::whereIn('id', (clone $owned)->select('location_id'))->orderBy('name')->get(['id', 'name']);
        $matching = $owned->whereIn('status', $statuses)
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($filters['location'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when(isset($filters['min_price']), fn ($query) => $query->where('price_cents', '>=', (int) round($filters['min_price'] * 100)))
            ->when(isset($filters['max_price']), fn ($query) => $query->where('price_cents', '<=', (int) round($filters['max_price'] * 100)))
            ->when($filters['transaction'] ?? null, fn (Builder $query, string $value) => $query->where('transaction', $value))
            ->when($filters['property_type'] ?? null, fn (Builder $query, string $value) => $query->where('property_type', $value))
            ->when(filled($filters['q'] ?? null), fn (Builder $query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']));
        $counts = (clone $matching)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $items = $matching->with('photos')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status));
        match ($filters['sort'] ?? 'recent') {
            'price-low' => $items->orderBy('price_cents'),
            'price-high' => $items->orderByDesc('price_cents'),
            default => $items->latest('updated_at'),
        };
        $items = $items->latest('id')->paginate(20)->appends($filters);

        $publicationDates = PropertyPublishing::hasSnapshots()
            ? DB::table('property_publications')->whereIn('property_listing_id', $items->getCollection()->modelKeys())->pluck('expires_at', 'property_listing_id')
            : collect();

        return response()->view('properties.index', compact('items', 'filters', 'statuses', 'counts', 'places', 'publicationDates'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function history(Request $request)
    {
        abort_unless(config('network.property_drafts'), 404);
        BoundedPages::validate($request);
        $site = $request->attributes->get('site');
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'reference' => 'nullable|integer|min:1']);
        $returnFilters = $this->ownerReturnFilters($request);
        $items = PropertyListing::where('owner_id', $request->user()->id)->where('status', 'archived')
            ->when($site->location_id, fn ($query, $id) => $query->where('location_id', $id))
            ->when($filters['reference'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title']))
            ->with('location:id,name')->latest('updated_at')->latest('id')
            ->paginate(20, ['id', 'title', 'location_id', 'transaction', 'property_type', 'updated_at'])->appends($filters + ($returnFilters ? ['return_filters' => $returnFilters] : []));

        return response()->view('properties.history', compact('items', 'filters', 'returnFilters'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function show(Request $request, int $property)
    {
        $item = $this->owned($request)->with('photos')->findOrFail($property);

        $publication = PropertyPublishing::hasSnapshots() ? DB::table('property_publications')->where('property_listing_id', $item->id)->first() : null;

        $soldPreference = AgentPortfolios::soldPreference($item);
        $canShowSold = $soldPreference && AgentPortfolios::canShowSold($request->attributes->get('site'), $request->user()->id, $item->id);

        return response()->view('properties.show', ['item' => $item, 'review' => false, 'publication' => $publication,
            'soldPreference' => $soldPreference, 'canShowSold' => $canShowSold, 'returnFilters' => $this->ownerReturnFilters($request)])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function create(Request $request)
    {
        abort_unless(config('network.property_drafts'), 404);

        return $this->form($request, new PropertyListing);
    }

    public function duplicate(Request $request, int $property)
    {
        $source = $this->owned($request)->findOrFail($property);
        $item = new PropertyListing($source->only(['location_id', 'title', 'description', 'transaction', 'property_type',
            'seller_type', 'price_cents', 'bedrooms', 'bathrooms', 'floor_area', 'acreage', 'year_built', 'pets_allowed']));

        return $this->form($request, $item, true);
    }

    public function store(Request $request, ListingPhotos $photos)
    {
        abort_unless(config('network.property_drafts'), 404);
        $returnFilters = $this->ownerReturnFilters($request);
        $owner = $request->user()->id;
        $token = $request->validate(['submission' => 'nullable|string|max:160'])['submission'] ?? null;
        $receipt = PropertySubmission::receipt($owner, $request->attributes->get('site')->id, $token);
        $data = $this->draftData($request);
        $files = $request->file('photos', []);
        $fingerprint = $receipt ? PropertySubmission::fingerprint($data, $files) : '';
        $paths = $photos->store($files, 'property-drafts', 'local');
        try {
            [$property, $created] = DB::transaction(function () use ($request, $owner, $data, $paths, $receipt, $fingerprint) {
                User::lockForUpdate()->findOrFail($owner);
                if (($existing = PropertySubmission::existing($receipt, $fingerprint)) !== null) {
                    return [$this->owned($request)->find($existing)?->id, false];
                }
                $item = PropertyListing::create($data + ['owner_id' => $owner]);
                $item->photos()->createMany($paths);
                Audit::record('property-draft.created', $owner, context: ['property' => $item->id]);
                PropertySubmission::record($receipt, $fingerprint, $owner, $item->id);

                return [$item->id, true];
            }, attempts: 3);
        } catch (Throwable $exception) {
            $photos->delete($paths, 'local', 'property-drafts');
            throw $exception;
        }
        if (! $created) {
            $photos->delete($paths, 'local', 'property-drafts');

            return redirect($property ? $this->ownerDetailPath($property, $returnFilters) : $this->ownerReturnPath($returnFilters))
                ->with('status', 'This draft was already saved.');
        }

        return redirect($this->ownerDetailPath($property, $returnFilters))->with('status', 'Private property draft saved.');
    }

    public function edit(Request $request, int $property)
    {
        $item = $this->owned($request)->findOrFail($property);
        abort_unless(in_array($item->status, ['draft', 'changes_requested'], true), 409);

        return $this->form($request, $item);
    }

    public function update(Request $request, int $property, ListingPhotos $photos)
    {
        $editable = $this->owned($request)->findOrFail($property);
        abort_unless(in_array($editable->status, ['draft', 'changes_requested'], true), 409);
        $version = $request->validate(['version' => 'required|string|size:64'])['version'];
        abort_unless(hash_equals($editable->contentVersion(), $version), 409, 'Draft changed. Reload the editor.');
        $returnFilters = $this->ownerReturnFilters($request);
        $data = $this->draftData($request);
        $selection = $request->validate([
            'version' => 'required|string|size:64',
            'manage_photos' => 'nullable|boolean',
            'keep_photos' => 'nullable|array|list|max:6',
            'keep_photos.*' => 'integer|distinct|min:1',
        ]);
        $paths = $photos->store($request->file('photos', []), 'property-drafts', 'local');
        try {
            $replaced = DB::transaction(function () use ($request, $property, $data, $paths, $selection) {
                $item = $this->owned($request)->lockForUpdate()->findOrFail($property);
                abort_unless(in_array($item->status, ['draft', 'changes_requested'], true), 409);
                abort_unless(hash_equals($item->contentVersion(), $selection['version']), 409, 'Draft changed. Reload the editor.');
                $item->fill($data);
                $changed = $item->isDirty() || $paths !== [];
                if ($request->boolean('manage_photos')) {
                    $current = $item->photos()->get()->keyBy('id');
                    $keep = array_map('intval', $selection['keep_photos'] ?? []);
                    if (array_diff($keep, $current->keys()->all()) || count($keep) + count($paths) > 6) {
                        throw ValidationException::withMessages(['photos' => 'Keep only photos from this draft, with at most six photos total.']);
                    }
                    $changed = $changed || $keep !== $current->keys()->all();
                    $discard = $current->except($keep);
                    if ($discard->isNotEmpty()) {
                        $item->photos()->whereIn('id', $discard->modelKeys())->delete();
                    }
                    if ($keep !== $current->keys()->all()) {
                        foreach ($keep as $position => $id) {
                            $current[$id]->update(['position' => 100 + $position]);
                        }
                        foreach ($keep as $position => $id) {
                            $current[$id]->update(['position' => $position]);
                        }
                    }
                    foreach ($paths as $position => $photo) {
                        $item->photos()->create(array_replace($photo, ['position' => count($keep) + $position]));
                    }

                    $this->saveRevision($item, $request->user()->id, $changed);

                    return $discard->values()->toArray();
                }
                $this->saveRevision($item, $request->user()->id, $changed);
                if ($paths === []) {
                    return [];
                }
                $old = $item->photos()->get(['image_path', 'thumbnail_path'])->toArray();
                $item->photos()->delete();
                $item->photos()->createMany($paths);

                return $old;
            });
        } catch (Throwable $exception) {
            $photos->delete($paths, 'local', 'property-drafts');
            throw $exception;
        }
        $photos->delete($replaced, 'local', 'property-drafts');

        return redirect($this->ownerDetailPath($property, $returnFilters))->with('status', 'Private property draft updated.');
    }

    private function saveRevision(PropertyListing $item, int $member, bool $changed): void
    {
        if ($changed) {
            $item->save();
            Audit::record('property-draft.revised', $member, context: ['property' => $item->id]);
        }
    }

    public function submit(Request $request, int $property)
    {
        abort_unless(config('network.property_drafts'), 404);
        $returnFilters = DB::transaction(function () use ($request, $property) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($property);
            abort_unless(in_array($item->status, ['draft', 'changes_requested'], true), 409);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            abort_unless(hash_equals($item->contentVersion(), $version), 409, 'Draft changed. Reload before submitting.');
            $data = $request->validate([
                'authorization_capacity' => 'required|in:owner,authorized-agent',
                'advertising_consent' => 'required|accepted',
            ]);
            $filters = $this->ownerReturnFilters($request);
            $item->forceFill(['status' => 'submitted', 'review_note' => null])->save();
            // Store declaration in the existing append-only audit log, without
            // placing consent details on any public property record.
            Audit::record('property-draft.authority-declared', $request->user()->id,
                context: ['property' => $item->id, 'capacity' => $data['authorization_capacity'], 'version' => 1, 'content_sha256' => $item->contentFingerprint()]);

            return $filters;
        });

        return redirect($this->ownerDetailPath($property, $returnFilters))->with('status', 'Authority declaration recorded. Submitted for private review only.');
    }

    public function submitSelected(Request $request)
    {
        $this->owned($request);
        $data = $request->validate([
            'properties' => 'required|array|list|min:1|max:10', 'properties.*' => 'required|integer|distinct|min:1',
            'versions' => 'required|array|max:20', 'versions.*' => 'required|string|size:64',
            'authorization_capacity' => 'required|in:owner,authorized-agent', 'advertising_consent' => 'required|accepted',
        ]);
        $filters = $this->ownerReturnFilters($request);
        DB::transaction(function () use ($request, $data) {
            $items = $this->owned($request)->whereIn('id', $data['properties'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($data['properties']), 404);
            foreach ($items as $item) {
                if (! in_array($item->status, ['draft', 'changes_requested'], true)
                    || ! isset($data['versions'][$item->id]) || ! hash_equals($item->contentVersion(), $data['versions'][$item->id])) {
                    throw ValidationException::withMessages(['properties' => 'A selected draft changed or is already in review. No drafts were submitted.']);
                }
            }
            foreach ($items as $item) {
                $item->forceFill(['status' => 'submitted', 'review_note' => null])->save();
                Audit::record('property-draft.authority-declared', $request->user()->id,
                    context: ['property' => $item->id, 'capacity' => $data['authorization_capacity'], 'version' => 1, 'content_sha256' => $item->contentFingerprint()]);
            }
        }, attempts: 3);

        return redirect($this->ownerReturnPath($filters))->with('status', count($data['properties']).' properties submitted for private review only.');
    }

    public function withdraw(Request $request, int $property)
    {
        $returnFilters = DB::transaction(function () use ($request, $property) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($property);
            abort_unless(in_array($item->status, ['submitted', 'reviewed'], true), 409);
            $data = $request->validate(['version' => 'required|string|size:64']);
            abort_unless(hash_equals($item->contentVersion(), $data['version']), 409);
            $filters = $this->ownerReturnFilters($request);
            $item->forceFill(['status' => 'draft', 'review_note' => null])->save();
            Audit::record('property-draft.review-withdrawn', $request->user()->id, context: ['property' => $item->id]);

            return $filters;
        });

        return redirect($this->ownerDetailPath($property, $returnFilters))->with('status', 'Returned to private draft. Photos retained.');
    }

    public function withdrawSelected(Request $request)
    {
        $this->owned($request);
        $data = $request->validate([
            'properties' => 'required|array|list|min:1|max:10', 'properties.*' => 'required|integer|distinct|min:1',
            'versions' => 'required|array|max:20', 'versions.*' => 'required|string|size:64',
            'confirm_withdraw' => 'accepted',
        ]);
        $filters = $this->ownerReturnFilters($request);
        DB::transaction(function () use ($request, $data) {
            $items = $this->owned($request)->whereIn('id', $data['properties'])->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($data['properties']), 404);
            foreach ($items as $item) {
                if (! in_array($item->status, ['submitted', 'reviewed'], true)
                    || ! isset($data['versions'][$item->id]) || ! hash_equals($item->contentVersion(), $data['versions'][$item->id])) {
                    throw ValidationException::withMessages(['properties' => 'A selected property changed or is not in review. No drafts changed.']);
                }
            }
            foreach ($items as $item) {
                $item->forceFill(['status' => 'draft', 'review_note' => null])->save();
                Audit::record('property-draft.review-withdrawn', $request->user()->id, context: ['property' => $item->id]);
            }
        }, attempts: 3);

        return redirect($this->ownerReturnPath($filters))->with('status', count($data['properties']).' properties returned to private drafts. Photos retained.');
    }

    public function archive(Request $request, int $property, ListingPhotos $photos)
    {
        [$paths, $returnFilters] = DB::transaction(function () use ($request, $property) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($property);
            $data = $request->validate(['version' => 'required|string|size:64']);
            abort_unless(hash_equals($item->contentVersion(), $data['version']), 409, 'Draft changed. Reload before archiving.');
            abort_unless(in_array($item->status, ['draft', 'changes_requested', 'submitted', 'reviewed'], true), 409);
            $filters = $this->ownerReturnFilters($request);
            $old = $item->photos()->get(['image_path', 'thumbnail_path'])->toArray();
            $item->photos()->delete();
            $item->forceFill(['status' => 'archived'])->save();
            Audit::record('property-draft.withdrawn', $request->user()->id, context: ['property' => $item->id]);

            return [$old, $filters];
        });
        $photos->delete($paths, 'local', 'property-drafts');

        return redirect($this->ownerReturnPath($returnFilters))->with('status', 'Private property draft archived.');
    }

    public function media(Request $request, int $property, int $photo)
    {
        $item = $this->owned($request)->findOrFail($property);

        return self::privatePhoto($item, $photo, $request->query('size') === 'full');
    }

    public static function privatePhoto(PropertyListing $item, int $id, bool $full = false, bool $approvedOnly = false)
    {
        $query = $item->photos();
        if ($approvedOnly) {
            PublicProperties::approvedPhotos($query);
        }
        $photo = $query->findOrFail($id);
        $disk = Storage::disk('local');
        $path = $full ? $photo->image_path : $photo->thumbnail_path;
        abort_unless(ListingPhotos::readablePath('local', 'property-drafts', $path, ! $full), 404);

        $headers = ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'];
        if ($approvedOnly) {
            $approval = DB::table('property_publication_photos')->where('property_listing_id', $item->id)
                ->where('property_photo_id', $id)->where('image_path', $photo->image_path)
                ->where('thumbnail_path', $photo->thumbnail_path)->first();
            $expected = $full ? $approval?->image_sha256 : $approval?->thumbnail_sha256;
            $bytes = @file_get_contents($disk->path($path), false, null, 0, 8 * 1024 * 1024 + 1);
            abort_unless(is_string($expected) && is_string($bytes) && strlen($bytes) <= 8 * 1024 * 1024
                && hash_equals($expected, hash('sha256', $bytes)), 404);

            return response($bytes, 200, $headers);
        }

        return $disk->response($path, 'property-photo.webp', $headers);
    }

    private function workspaceStatuses(): array
    {
        $statuses = ['draft', 'submitted', 'changes_requested', 'reviewed'];

        return PropertyPublishing::hasWorkspacePublications() ? [...$statuses, 'published', 'withdrawn', 'sold'] : $statuses;
    }

    private function ownerFilterRules(Request $request, string $prefix = ''): array
    {
        $rules = [
            'transaction' => 'nullable|in:sale,rent', 'property_type' => ['nullable', Rule::in(array_keys(PropertyListing::TYPES))],
            'q' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in($this->workspaceStatuses())],
            'sort' => 'nullable|in:recent,price-low,price-high',
            'reference' => 'nullable|integer|min:1',
            'min_price' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000',
            'max_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:1000000000', Rule::when($request->filled($prefix.'min_price'), 'gte:'.$prefix.'min_price')],
        ];
        if ($request->attributes->get('site')->isNetwork()) {
            $rules['location'] = 'nullable|integer|exists:locations,id';
        }

        return $rules;
    }

    private function ownerReturnFilters(Request $request): array
    {
        $rules = ['return_filters' => 'nullable|array'];
        $allowed = $this->ownerFilterRules($request, 'return_filters.');
        foreach ($allowed as $key => $rule) {
            $rules['return_filters.'.$key] = $rule;
        }
        $data = $request->validate($rules);

        return array_filter(array_replace(array_fill_keys(array_keys($allowed), null), array_intersect_key($data['return_filters'] ?? [], $allowed)), fn ($value) => $value !== null && $value !== '');
    }

    private function ownerReturnPath(array $filters): string
    {
        $query = http_build_query($filters, '', '&', PHP_QUERY_RFC3986);

        return '/account/properties'.($query === '' ? '' : '?'.$query);
    }

    private function ownerDetailPath(int $property, array $filters): string
    {
        $query = $filters ? '?'.http_build_query(['return_filters' => $filters], '', '&', PHP_QUERY_RFC3986) : '';

        return '/account/properties/'.$property.$query;
    }

    private function owned(Request $request): Builder
    {
        abort_unless(config('network.property_drafts'), 404);
        $site = $request->attributes->get('site');

        return PropertyListing::with('location')->where('owner_id', $request->user()->id)->whereIn('status', $this->workspaceStatuses())
            ->when($site->location_id, fn (Builder $query, int $location) => $query->where('location_id', $location));
    }

    private function form(Request $request, PropertyListing $item, bool $duplicating = false)
    {
        $site = $request->attributes->get('site');

        return response()->view('properties.form', [
            'item' => $item, 'duplicating' => $duplicating,
            'returnFilters' => $this->ownerReturnFilters($request),
            'places' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'suggestedLocation' => $item->exists ? null : LocationScope::currentBrowsing($site),
            'suggestedTransaction' => in_array($request->query('transaction'), ['sale', 'rent'], true) ? $request->query('transaction') : null,
            'suggestedType' => is_string($request->query('property_type')) && isset(PropertyListing::TYPES[$request->query('property_type')]) ? $request->query('property_type') : null,
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    private function draftData(Request $request): array
    {
        $data = $request->validate([
            'location_id' => PublicationCommunity::rules($request),
            'title' => 'required|string|max:140', 'description' => 'required|string|min:20|max:6000',
            'transaction' => 'required|in:sale,rent',
            'property_type' => ['required', Rule::in(array_keys(PropertyListing::TYPES))],
            'seller_type' => ['required', Rule::in(array_keys(PropertyListing::SELLERS))],
            'price' => 'required|numeric|decimal:0,2|gt:0|max:1000000000',
            'bedrooms' => 'nullable|integer|min:0|max:100',
            'bathrooms' => 'nullable|numeric|decimal:0,1|multiple_of:0.5|min:0|max:100',
            'floor_area' => 'nullable|integer|min:0|max:10000000',
            'acreage' => 'nullable|numeric|decimal:0,4|min:0|max:10000000',
            'year_built' => 'nullable|integer|min:1600|max:'.(now()->year + 5),
            'private_address' => 'nullable|string|max:240',
            'legal_land_description' => 'nullable|string|max:240',
            'available_on' => 'nullable|date_format:Y-m-d',
            'pets_allowed' => 'nullable|boolean',
            'photos' => 'nullable|array|list|max:6',
            'photos.*' => 'image|mimes:jpeg,jpg,png,webp|max:5120',
        ]);
        $data['location_id'] = LocationScope::forPublication($request->attributes->get('site'), PublicationCommunity::resolve($request, $data['location_id'] ?? null));
        $data['price_cents'] = (int) round($data['price'] * 100);
        unset($data['price'], $data['photos']);

        return $data;
    }
}
