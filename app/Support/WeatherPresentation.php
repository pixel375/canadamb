<?php

namespace App\Support;

final class WeatherPresentation
{
    public static function icon(string $condition, ?bool $daylight = null): string
    {
        $condition = mb_strtolower($condition);

        return match (true) {
            str_contains($condition, 'thunder') => 'storm',
            preg_match('/freezing rain|freezing drizzle|sleet|ice pellets/', $condition) === 1 => 'mixed',
            preg_match('/snow|blizzard/', $condition) === 1 => 'snow',
            preg_match('/rain|drizzle|shower/', $condition) === 1 => 'rain',
            preg_match('/fog|mist|haze/', $condition) === 1 => 'fog',
            str_contains($condition, 'partly cloudy') => $daylight === false ? 'partly-night' : 'partly',
            preg_match('/cloud|overcast/', $condition) === 1 => 'cloud',
            preg_match('/sunny|clear/', $condition) === 1 => $daylight === false ? 'night' : 'sun',
            default => 'neutral',
        };
    }
}
