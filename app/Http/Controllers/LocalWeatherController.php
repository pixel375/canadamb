<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Support\LocalWeather;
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
        $fallback = Location::selectable()->where('slug', 'winnipeg')->first();
        $place = MemberWeather::chosenPlace($request->user()->id, $weather, $published, $fallback);
        if ($request->is('local-weather/*/forecast')) {
            return $this->forecastPage($place, $weather, $published);
        }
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
        if ($request->is('local-weather/*/forecast')) {
            return $this->forecastPage($place, $weather, $published);
        }
        $current = $weather->current($place, $published);

        return response()->json(['weather' => $current, 'place' => $place->name], $current ? 200 : 503)->header('Cache-Control', 'private, no-store');
    }

    private function forecastPage(?Location $place, LocalWeather $weather, array $published)
    {
        $report = $place ? $weather->forecast($place, $published) : null;

        return response()->view('pages.weather-forecast', [
            'place' => $place?->name,
            'days' => $report['days'] ?? [],
            'current' => $report['current'] ?? null,
        ])->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
