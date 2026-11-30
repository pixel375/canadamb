<?php

namespace App\Support;

use App\Models\Location;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

final class LocalWeather
{
    public const DAILY_LIMIT = 2000;

    public const SECOND_LIMIT = 5;

    private static function budgetKey(): string
    {
        return 'local-weather:budget:'.now('UTC')->toDateString();
    }

    public function dailyUsage(): ?int
    {
        try {
            return RateLimiter::attempts(self::budgetKey());
        } catch (Throwable) {
            return null;
        }
    }

    public static function configured(array $settings): bool
    {
        return ($settings['weather_enabled'] ?? false) === true && filled($settings['weather_key_encrypted'] ?? null);
    }

    public static function supported(?Location $place): bool
    {
        return $place && $place->province === 'MB' && (bool) $place->selectable
            && is_numeric($place->latitude) && is_numeric($place->longitude)
            && (float) $place->latitude >= 49 && (float) $place->latitude <= 60
            && (float) $place->longitude + 103 >= 0 && (float) $place->longitude + 88 <= 0;
    }

    public function current(Location $place, array $settings, bool $diagnostic = false): ?array
    {
        if (self::configured($settings) === false || self::supported($place) === false) {
            return null;
        }
        $coordinates = sprintf('%.3f,%.3f', $place->latitude, $place->longitude);
        $credentialHash = hash('sha256', $settings['weather_key_encrypted']);
        $cooldownKey = 'local-weather:provider-cooldown:'.$credentialHash;
        $cacheKey = 'local-weather:v3:'.($diagnostic ? 'diagnostic:' : '').$place->id.':'.hash('sha256', $coordinates.'|'.$settings['weather_key_encrypted']);
        try {
            if (($cached = Cache::get($cacheKey)) !== null) {
                return ($cached['unavailable'] ?? false) ? null : $cached;
            }
            $result = Cache::lock($cacheKey.':lock', 15)->get(function () use ($coordinates, $settings, $cacheKey, $cooldownKey) {
                if (($cached = Cache::get($cacheKey)) !== null) {
                    return ($cached['unavailable'] ?? false) ? null : $cached;
                }
                // A rejected credential or exhausted provider quota must not trigger
                // a fresh request for each community or diagnostic cache key.
                if (Cache::has($cooldownKey)) {
                    return null;
                }
                try {
                    $key = Crypt::decryptString($settings['weather_key_encrypted']);
                    if (! preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key)) {
                        return null;
                    }
                } catch (Throwable) {
                    return null;
                }
                // Shared daily ceiling: a 31-day month remains below 100,000 calls.
                $allowed = Cache::lock('local-weather:budget-lock', 5)->get(function () {
                    $bucket = self::budgetKey();
                    // Five per UTC second leaves headroom under the provider's
                    // ten-per-second free plan even across adjacent buckets.
                    $second = 'local-weather:burst:'.now('UTC')->timestamp;
                    if (RateLimiter::tooManyAttempts($bucket, self::DAILY_LIMIT) || RateLimiter::tooManyAttempts($second, self::SECOND_LIMIT)) {
                        return false;
                    }
                    RateLimiter::hit($second, 2);
                    RateLimiter::hit($bucket, 86400);

                    return true;
                });
                if ($allowed !== true) {
                    return null;
                }
                try {
                    $response = Http::acceptJson()->connectTimeout(2)->timeout(4)->withoutRedirecting()
                        ->get('https://api.weatherapi.com/v1/current.json', [
                            'key' => $key, 'q' => $coordinates, 'aqi' => 'no',
                        ]);
                    if (in_array($response->status(), [401, 403, 429], true)) {
                        Cache::put($cooldownKey, true, now()->addMinutes(30));
                    }
                    $current = $response->successful() ? $response->json('current') : null;
                    if (is_array($current) && is_numeric($current['temp_c'] ?? null) && abs((float) $current['temp_c']) <= 80
                        && is_string($current['condition']['text'] ?? null) && trim($current['condition']['text']) !== ''
                        && mb_strlen($current['condition']['text']) <= 80
                        && is_numeric($current['last_updated_epoch'] ?? null)
                        && (int) $current['last_updated_epoch'] <= now()->addMinutes(5)->timestamp
                        && (int) $current['last_updated_epoch'] >= now()->subHours(2)->timestamp) {
                        $result = ['temperature_c' => round((float) $current['temp_c']), 'condition' => $current['condition']['text'],
                            'observed_at' => (int) $current['last_updated_epoch']];
                        $seconds = min(2700, $result['observed_at'] + 7200 - now()->timestamp);
                        if ($seconds > 0) {
                            Cache::put($cacheKey, $result, $seconds);
                        }

                        return $result;
                    }
                } catch (Throwable) {
                    // Provider exceptions may contain request URLs with credentials. Never log them.
                }
                Cache::put($cacheKey, ['unavailable' => true], now()->addMinutes(10));

                return null;
            });

            return is_array($result) ? $result : null;
        } catch (Throwable) {
            // Weather is optional. Cache/provider failure must not break site navigation.
            return null;
        }
    }
}
