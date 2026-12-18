<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\User;
use App\Support\BrowseReturn;
use App\Support\LocationScope;
use App\Support\PropertySaves;
use App\Support\PublicProperties;
use App\Support\RealEstateSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PropertySavedController extends Controller
{
    public function index(Request $request)
    {
        $site = $request->attributes->get('site');
        $owned = PropertySaves::owned($request);
        $bookmarks = (clone $owned)->where('kind', 'property')->latest('id')->limit(50)->get();
        $searches = $owned->where('kind', 'search')->latest('id')->limit(15)->get();
        $properties = PublicProperties::visible($site)->with(PublicProperties::relations($site))
            ->whereIn('id', $bookmarks->pluck('property_listing_id'))->get()->keyBy('id');

        $browsingAvailable = PublicProperties::enabled($site);
        $places = $site->isNetwork() ? Location::selectable()->pluck('name', 'slug')->all() : [];

        return response()->view('real-estate.saved', compact('bookmarks', 'searches', 'properties', 'browsingAvailable', 'places'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, int $property)
    {
        $site = $request->attributes->get('site');
        abort_unless(PropertySaves::enabled($site), 404);
        DB::transaction(function () use ($request, $property, $site) {
            User::lockForUpdate()->findOrFail($request->user()->id);
            PublicProperties::visible($site)->findOrFail($property);
            $owned = PropertySaves::owned($request)->where('kind', 'property');
            if ((clone $owned)->where('property_listing_id', $property)->exists()) {
                return;
            }
            if ($owned->count() >= 50) {
                throw ValidationException::withMessages(['property' => 'Remove a saved property before adding another (limit 50 per portal).']);
            }
            DB::table('property_saved_items')->insert(['user_id' => $request->user()->id, 'site_id' => $site->id, 'kind' => 'property',
                'item_key' => hash('sha256', (string) $property), 'property_listing_id' => $property, 'created_at' => now()]);
        }, attempts: 3);

        return $this->propertyDone($request, $property);
    }

    public function search(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless(PropertySaves::searchesEnabled($site), 404);
        $name = $request->validate(['name' => 'required|string|max:80'])['name'];
        $filters = RealEstateSearch::filters($request);
        if (($filters['sort'] ?? null) === 'newest') {
            unset($filters['sort']);
        }
        foreach (['min_price', 'max_price', 'bathrooms', 'min_acreage'] as $field) {
            if (isset($filters[$field])) {
                $filters[$field] = (float) $filters[$field];
            }
        }
        foreach (['bedrooms', 'min_floor_area', 'year_min'] as $field) {
            if (isset($filters[$field])) {
                $filters[$field] = (int) $filters[$field];
            }
        }
        ksort($filters);
        $json = json_encode($filters, JSON_THROW_ON_ERROR);
        $key = hash('sha256', $json);
        DB::transaction(function () use ($request, $site, $name, $json, $key) {
            User::lockForUpdate()->findOrFail($request->user()->id);
            $owned = PropertySaves::owned($request)->where('kind', 'search');
            if ((clone $owned)->where('item_key', $key)->exists() || $owned->count() >= 15) {
                throw ValidationException::withMessages(['name' => 'This search is already saved or the limit of 15 searches has been reached.']);
            }
            DB::table('property_saved_items')->insert(['user_id' => $request->user()->id, 'site_id' => $site->id, 'kind' => 'search',
                'item_key' => $key, 'name' => $name, 'filters' => $json, 'created_at' => now()]);
        }, attempts: 3);

        return $this->done();
    }

    public function removeProperty(Request $request, int $property)
    {
        abort_unless(PropertySaves::owned($request)->where('kind', 'property')->where('property_listing_id', $property)->delete(), 404);

        return $this->propertyDone($request, $property);
    }

    public function removeSearch(Request $request, int $search)
    {
        abort_unless(PropertySaves::owned($request)->where('kind', 'search')->where('id', $search)->delete(), 404);

        return $this->done();
    }

    private function propertyDone(Request $request, int $property)
    {
        if ($request->input('return_to') === 'property'
            && PublicProperties::visible($request->attributes->get('site'))->whereKey($property)->exists()) {
            return redirect(LocationScope::detailUrl('/real-estate/'.$property, BrowseReturn::read($request, 'from_properties')))->with('status', 'Saved properties and searches updated.');
        }

        return $this->done();
    }

    private function done()
    {
        return redirect(LocationScope::detailUrl('/account/saved-properties'))->with('status', 'Saved properties and searches updated.');
    }
}
