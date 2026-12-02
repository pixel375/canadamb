<?php

namespace App\Http\Controllers;

use App\Models\ListingCategory;
use App\Models\Location;
use App\Models\MarketplaceSearch as SavedSearch;
use App\Models\User;
use App\Support\LocationScope;
use App\Support\MarketplaceCategories;
use App\Support\MarketplaceSearch;
use App\Support\MarketplaceSearches;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MarketplaceSearchController extends Controller
{
    public function index(Request $request)
    {
        $site = $request->attributes->get('site');
        $items = $this->owned($request)->latest('id')->get();
        $categories = ListingCategory::pluck('name', 'slug')->all();
        $counts = $items->mapWithKeys(fn (SavedSearch $item) => [$item->id => MarketplaceSearch::matching($site, $item->filters, $categories)->count()]);

        $alertsAvailable = MarketplaceSearches::alertsAvailable($site);
        $cutoff = now()->startOfSecond()->timestamp;
        $newCounts = $alertsAvailable ? $items->mapWithKeys(fn (SavedSearch $item) => [
            $item->id => $item->alerts && $item->checked_at ? MarketplaceSearches::newMatches($item, $site, $categories)->count() : 0,
        ]) : collect();

        $groups = MarketplaceCategories::grouped($categories);
        $places = $site->isNetwork() ? Location::selectable()->pluck('name', 'slug')->all() : [];

        return view('marketplace.searches', compact('items', 'counts', 'categories', 'groups', 'places', 'alertsAvailable', 'cutoff', 'newCounts'));
    }

    public function store(Request $request)
    {
        $this->owned($request);
        $site = $request->attributes->get('site');
        $data = $request->validate(['name' => 'required|string|max:80']);
        $filters = $this->normalizedFilters($request);
        $key = hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR));
        DB::transaction(function () use ($request, $site, $data, $filters, $key) {
            $member = $request->user()->id;
            User::lockForUpdate()->findOrFail($member);
            $owned = SavedSearch::where('user_id', $member);
            if ((clone $owned)->where('site_id', $site->id)->where('filter_key', $key)->exists()) {
                throw ValidationException::withMessages(['name' => 'You already saved these filters on this portal.']);
            }
            if ($owned->count() >= 15) {
                throw ValidationException::withMessages(['name' => 'You can save up to 15 Marketplace searches across the network.']);
            }
            SavedSearch::create([
                'user_id' => $member, 'site_id' => $site->id, 'name' => $data['name'], 'filters' => $filters, 'filter_key' => $key,
            ]);
        }, attempts: 3);

        return $this->done();
    }

    public function edit(Request $request, int $search)
    {
        $item = $this->owned($request)->findOrFail($search);
        $site = $request->attributes->get('site');
        $groups = MarketplaceCategories::grouped(ListingCategory::pluck('name', 'slug')->all());
        $places = $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect();

        return view('marketplace.edit-search', compact('item', 'groups', 'places'));
    }

    public function revise(Request $request, int $search)
    {
        DB::transaction(function () use ($request, $search) {
            User::lockForUpdate()->findOrFail($request->user()->id);
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            $version = $request->validate(['version' => 'required|string|size:64'])['version'];
            if (! hash_equals($item->editVersion(), $version)) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $data = $request->validate(['name' => 'required|string|max:80']);
            $filters = $this->normalizedFilters($request);
            $key = hash('sha256', json_encode($filters, JSON_THROW_ON_ERROR));
            if ($this->owned($request)->where('id', '!=', $search)->where('filter_key', $key)->exists()) {
                throw ValidationException::withMessages(['name' => 'You already saved these filters on this portal.']);
            }
            if ($item->filter_key !== $key && Schema::hasColumns('marketplace_searches', ['alerts', 'checked_at'])) {
                $item->checked_at = $item->alerts ? now()->startOfSecond() : null;
            }
            $item->fill(['name' => $data['name'], 'filters' => $filters, 'filter_key' => $key])->save();
        }, attempts: 3);

        return $this->done();
    }

    public function alerts(Request $request, int $search)
    {
        abort_unless(MarketplaceSearches::alertsAvailable($request->attributes->get('site')), 404);
        DB::transaction(function () use ($request, $search) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            $data = $request->validate(['alerts' => 'required|boolean', 'version' => 'required|string|size:64']);
            if (! hash_equals($item->editVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $alerts = (bool) $data['alerts'];
            if ($item->alerts !== $alerts) {
                $item->forceFill(['alerts' => $alerts, 'checked_at' => $alerts ? now()->startOfSecond() : null])->save();
            }
        }, attempts: 3);

        return $this->done();
    }

    public function checked(Request $request, int $search)
    {
        abort_unless(MarketplaceSearches::alertsAvailable($request->attributes->get('site')), 404);
        DB::transaction(function () use ($request, $search) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            abort_unless($item->alerts && $item->checked_at, 409);
            $data = $request->validate(['version' => 'required|string|size:64', 'cutoff' => 'required|integer|min:0|max:'.now()->timestamp]);
            if (! hash_equals($item->editVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $cutoff = Carbon::createFromTimestamp((int) $data['cutoff'], config('app.timezone'));
            if ($cutoff->greaterThan($item->checked_at)) {
                $item->forceFill(['checked_at' => $cutoff])->save();
            }
        }, attempts: 3);

        return $this->done();
    }

    public function rename(Request $request, int $search)
    {
        DB::transaction(function () use ($request, $search) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            $data = $request->validate(['name' => 'required|string|max:80', 'version' => 'required|string|size:64']);
            if (! hash_equals($item->editVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $item->update(['name' => $data['name']]);
        }, attempts: 3);

        return $this->done();
    }

    public function destroy(Request $request, int $search)
    {
        DB::transaction(function () use ($request, $search) {
            $item = $this->owned($request)->lockForUpdate()->findOrFail($search);
            $data = $request->validate(['version' => 'required|string|size:64']);
            if (! hash_equals($item->editVersion(), $data['version'])) {
                throw ValidationException::withMessages(['version' => 'This saved search changed. Reload before continuing.']);
            }
            $item->delete();
        }, attempts: 3);

        return $this->done();
    }

    private function normalizedFilters(Request $request): array
    {
        $site = $request->attributes->get('site');
        $categories = ListingCategory::pluck('name', 'slug')->all();
        $filters = MarketplaceSearch::filters($request, $site, MarketplaceCategories::grouped($categories));
        unset($filters['view'], $filters['sort']);
        foreach (['min_price', 'max_price'] as $price) {
            if (isset($filters[$price])) {
                $filters[$price] = number_format((float) $filters[$price], 2, '.', '');
            }
        }
        ksort($filters);

        return $filters;
    }

    private function owned(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless(MarketplaceSearches::enabled($site), 404);

        return SavedSearch::where('user_id', $request->user()->id)->where('site_id', $site->id);
    }

    private function done()
    {
        return redirect(LocationScope::detailUrl('/account/marketplace-searches'))->with('status', 'Saved Marketplace searches updated.');
    }
}
