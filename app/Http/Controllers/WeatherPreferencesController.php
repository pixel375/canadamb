<?php

namespace App\Http\Controllers;

use App\Support\LocalWeather;
use App\Support\LocationScope;
use App\Support\MemberWeather;
use App\Support\NetworkSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WeatherPreferencesController extends Controller
{
    public const MATCHES = 'weather-location-matches';

    public function search(Request $request, NetworkSettings $settings, LocalWeather $weather): RedirectResponse
    {
        $site = $request->attributes->get('site');
        abort_unless($site->isNetwork() && MemberWeather::available(), 404);
        $published = $settings->forSite($site);
        abort_unless(LocalWeather::configured($published), 404);
        $request->session()->forget(self::MATCHES);

        $name = $request->input('community');
        if (! is_string($name) || LocalWeather::communityKey($name) === null) {
            return $this->invalid($request, ['community' => 'Enter a Manitoba community name, not an address.']);
        }

        $matches = $weather->searchManitoba($name, $published);
        if ($matches === []) {
            return $this->invalid($request, ['community' => 'No verified Manitoba matches. Try a different spelling or a nearby town.'], ['community' => $name]);
        }

        $request->session()->put(self::MATCHES, [
            'member' => $request->user()->id,
            'expires' => now()->addMinutes(10)->timestamp,
            'places' => $matches,
        ]);

        return redirect(LocationScope::detailUrl('/account/settings', [], '#weather-location-heading'))->withInput(['community' => $name]);
    }

    public function save(Request $request): RedirectResponse
    {
        abort_unless($request->attributes->get('site')->isNetwork() && MemberWeather::available(), 404);
        try {
            $data = $request->validate([
                'action' => 'required|in:save,reset',
                'provider_id' => 'exclude_unless:action,save|required|integer|min:1',
            ]);
        } catch (ValidationException $error) {
            return $this->invalid($request, $error->errors());
        }
        $member = $request->user()->id;

        if ($data['action'] === 'reset') {
            DB::table('member_weather_preferences')->where('user_id', $member)->delete();
            $request->session()->forget(self::MATCHES);

            return redirect(LocationScope::detailUrl('/account/settings', [], '#weather-location-heading'))->with('status', 'Default weather location restored.');
        }

        $offer = $request->session()->get(self::MATCHES);
        $matches = is_array($offer) && ($offer['member'] ?? null) === $member
            && ($offer['expires'] ?? 0) >= now()->timestamp ? $offer['places'] : [];
        $match = $matches[(int) $data['provider_id']] ?? null;
        if (! $match || ! LocalWeather::supported(MemberWeather::providerPlace($match))) {
            return $this->invalid($request, ['provider_id' => 'Choose a Manitoba result from a fresh search.']);
        }

        DB::table('member_weather_preferences')->upsert([[
            'user_id' => $member, ...$match, 'updated_at' => now(),
        ]], ['user_id'], ['provider_id', 'place_name', 'latitude', 'longitude', 'updated_at']);
        $request->session()->forget(self::MATCHES);

        return redirect(LocationScope::detailUrl('/account/settings', [], '#weather-location-heading'))->with('status', 'Weather location saved.');
    }

    private function invalid(Request $request, array $errors, array $input = []): RedirectResponse
    {
        if ($request->expectsJson()) {
            throw ValidationException::withMessages($errors);
        }

        return redirect(LocationScope::detailUrl('/account/settings', [], '#weather-location-heading'))
            ->withErrors($errors)->withInput($input);
    }
}
