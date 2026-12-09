<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Support\LocalWeather;
use App\Support\LocationScope;
use App\Support\MemberWeather;
use App\Support\NetworkSettings;
use Illuminate\Http\Request;

final class LocalWeatherController extends Controller
{
    public function account(Request $request, LocalWeather $weather, NetworkSettings $settings)
    {
        $site = $request->attributes->get('site');
        abort_unless($site->isNetwork(), 404);
        $published = $settings->forSite($site);
        abort_unless(LocalWeather::configured($published), 404);
        $fallback = LocationScope::preferred($site, $request->cookie(LocationScope::PREFERENCE_COOKIE));
        $place = MemberWeather::chosenPlace($request->user()->id, $weather, $published, $fallback);
        $current = $place ? $weather->current($place, $published) : null;

        return response()->json(['weather' => $current, 'place' => $place?->name], $current ? 200 : 503)
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $location, LocalWeather $weather, NetworkSettings $settings)
    {
        $site = $request->attributes->get('site');
        $published = $settings->forSite($site);
        abort_unless(LocalWeather::configured($published), 404);
        $place = Location::selectable()->when($site->location_id, fn ($query, $id) => $query->whereKey($id))->findOrFail($location);
        abort_unless(LocalWeather::supported($place), 404);
        $current = $weather->current($place, $published);

        return response()->json(['weather' => $current, 'place' => $place->name], $current ? 200 : 503)->header('Cache-Control', 'private, no-store');
    }
}
