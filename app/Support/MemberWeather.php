<?php

namespace App\Support;

use App\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MemberWeather
{
    public static function available(): bool
    {
        return Schema::hasTable('member_weather_preferences');
    }

    public static function preference(int $member): ?object
    {
        return self::available() ? DB::table('member_weather_preferences')->where('user_id', $member)->first() : null;
    }

    public static function accountCommunity(int $member): ?Location
    {
        if (! SignupLocations::enabled()) {
            return null;
        }

        $id = DB::table('user_signup_locations')->where('user_id', $member)->value('location_id');

        return $id ? Location::usable()->find($id) : null;
    }

    public static function providerPlace(array $match): Location
    {
        // This is a public provider location used for weather only, never a saved community.
        return new Location([
            'name' => $match['place_name'],
            'province' => 'MB',
            'latitude' => $match['latitude'],
            'longitude' => $match['longitude'],
            'selectable' => true,
        ]);
    }

    public static function chosenPlace(int $member, LocalWeather $weather, array $settings, ?Location $guestFallback): ?Location
    {
        if ($preference = self::preference($member)) {
            return self::providerPlace((array) $preference);
        }

        if (! ($community = self::accountCommunity($member))) {
            return $guestFallback;
        }

        if (LocalWeather::supported($community)) {
            return $community;
        }

        // Resolve only an unambiguous matching public town for an account default.
        $matches = array_values(array_filter($weather->searchManitoba($community->name, $settings),
            fn (array $result) => LocalWeather::communityKey($result['place_name']) === LocalWeather::communityKey($community->name)));

        return count($matches) === 1 ? self::providerPlace($matches[0]) : null;
    }
}
