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
        return ($settings['weather_enabled'] ?? false) === true
            && is_string($settings['weather_key_encrypted'] ?? null) && filled($settings['weather_key_encrypted']);
    }

    public static function supported(?Location $place): bool
    {
        return self::coordinates($place) !== null;
    }

    /** @return array{float, float}|null */
    private static function coordinates(?Location $place): ?array
    {
        if (! $place || $place->province !== 'MB' || ! $place->selectable) {
            return null;
        }

        $latitude = $place->latitude;
        $longitude = $place->longitude;
        if ($latitude === null && $longitude === null && $place->type === 'city') {
            // Official Canadian Geographical Names Database city points, used only
            // for weather when the exact starter city has no stored coordinates.
            [$latitude, $longitude] = match ([$place->slug, $place->name]) {
                ['brandon', 'Brandon'] => [49.846944, -99.952222], // GADMZ
                ['winnipeg', 'Winnipeg'] => [49.884444, -97.146389], // GBEIN
                default => [null, null],
            };
        }

        if (! is_numeric($latitude) || ! is_numeric($longitude)
            || (float) $latitude < 49 || (float) $latitude > 60
            || (float) $longitude < -103 || (float) $longitude > -88) {
            return null;
        }

        return [(float) $latitude, (float) $longitude];
    }

    public static function communityKey(string $name): ?string
    {
        if (strlen($name) > 300) {
            return null;
        }
        $name = preg_replace('/[ \t]+/u', ' ', trim($name));
        if (! is_string($name) || ! preg_match('/^[\p{L}][\p{L}\p{M}\p{N} .’\x27-]{1,79}$/uD', $name)) {
            return null;
        }

        return mb_strtolower($name);
    }

    /** @return array<int, array{provider_id: int, place_name: string, latitude: float, longitude: float}> */
    public function searchManitoba(string $entered, array $settings): array
    {
        $name = self::communityKey($entered);
        if ($name === null || ! self::configured($settings)) {
            return [];
        }

        try {
            $key = Crypt::decryptString($settings['weather_key_encrypted']);
            if (! preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key)) {
                return [];
            }
            $credentialHash = hash_hmac('sha256', $key, (string) config('app.key'));
            $cooldownKey = 'local-weather:provider-cooldown:v2:'.$credentialHash;
            $cacheKey = 'local-weather:place-search:v1:'.hash('sha256', $name.'|'.$credentialHash);
            if (is_array($cached = Cache::get($cacheKey))) {
                return $cached;
            }

            $result = Cache::lock($cacheKey.':lock', 15)->get(function () use ($key, $name, $cacheKey, $cooldownKey) {
                if (is_array($cached = Cache::get($cacheKey))) {
                    return $cached;
                }
                if (Cache::has($cooldownKey) || ! self::reserveProviderRequest()) {
                    return [];
                }
                $response = Http::acceptJson()->connectTimeout(2)->timeout(4)->withoutRedirecting()
                    ->get('https://api.weatherapi.com/v1/search.json', ['key' => $key, 'q' => $name]);
                if (in_array($response->status(), [401, 403, 429], true)) {
                    Cache::put($cooldownKey, true, now()->addMinutes(30));
                }
                if (! $response->successful() || ! is_array($items = $response->json()) || ! array_is_list($items)) {
                    return [];
                }
                $verified = [];
                foreach (array_slice($items, 0, 60) as $item) {
                    if (! is_array($item) || ($item['country'] ?? null) !== 'Canada' || ($item['region'] ?? null) !== 'Manitoba'
                        || ! is_string($item['name'] ?? null) || self::communityKey($item['name']) === null) {
                        continue;
                    }
                    $id = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    $point = self::coordinates(new Location([
                        'province' => 'MB', 'selectable' => true, 'latitude' => $item['lat'] ?? null,
                        'longitude' => $item['lon'] ?? null,
                    ]));
                    if ($id && $point !== null) {
                        $verified[$id] = ['provider_id' => $id, 'place_name' => trim($item['name']),
                            'latitude' => $point[0], 'longitude' => $point[1]];
                    }
                    if (count($verified) >= 12) {
                        break;
                    }
                }
                Cache::put($cacheKey, $verified, now()->addHours(6));

                return $verified;
            });

            return is_array($result) ? $result : [];
        } catch (Throwable) {
            // Provider exceptions may include the secret query string.
            return [];
        }
    }

    private static function reserveProviderRequest(): bool
    {
        return Cache::lock('local-weather:budget-lock', 5)->get(function () {
            $bucket = self::budgetKey();
            $second = 'local-weather:burst:'.now('UTC')->timestamp;
            if (RateLimiter::tooManyAttempts($bucket, self::DAILY_LIMIT) || RateLimiter::tooManyAttempts($second, self::SECOND_LIMIT)) {
                return false;
            }
            RateLimiter::hit($second, 2);
            RateLimiter::hit($bucket, 86400);

            return true;
        }) === true;
    }

    public function current(Location $place, array $settings, bool $diagnostic = false): ?array
    {
        if (! self::configured($settings) || ($point = self::coordinates($place)) === null) {
            return null;
        }
        try {
            // Locale-independent coordinates and a keyed fingerprint of the actual
            // credential: encrypting the same key twice must not bypass cooldown.
            $coordinates = sprintf('%.3F,%.3F', ...$point);
            $key = Crypt::decryptString($settings['weather_key_encrypted']);
            if (! preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key)) {
                return null;
            }
            $credentialHash = hash_hmac('sha256', $key, (string) config('app.key'));
            $cooldownKey = 'local-weather:provider-cooldown:v2:'.$credentialHash;
            $cacheKey = 'local-weather:v4:'.($diagnostic ? 'diagnostic:' : '').$place->id.':'.hash('sha256', $coordinates.'|'.$credentialHash);
            if (($cached = Cache::get($cacheKey)) !== null) {
                return self::validObservation($cached) ? $cached : null;
            }
            $result = Cache::lock($cacheKey.':lock', 15)->get(function () use ($coordinates, $key, $cacheKey, $cooldownKey) {
                if (($cached = Cache::get($cacheKey)) !== null) {
                    return self::validObservation($cached) ? $cached : null;
                }
                // A rejected credential or exhausted provider quota must not trigger
                // a fresh request for each community or diagnostic cache key.
                if (Cache::has($cooldownKey)) {
                    return null;
                }
                if (! self::reserveProviderRequest()) {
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
                    if (is_array($current) && is_numeric($current['temp_c'] ?? null)
                        && abs((float) $current['temp_c']) <= 80
                        && filter_var($current['last_updated_epoch'] ?? null, FILTER_VALIDATE_INT) !== false) {
                        $result = ['temperature_c' => round((float) $current['temp_c']), 'condition' => $current['condition']['text'] ?? null,
                            'observed_at' => (int) $current['last_updated_epoch']];
                        if (self::validObservation($result)) {
                            $seconds = min(2700, $result['observed_at'] + 7200 - now()->timestamp);
                            if ($seconds > 0) {
                                Cache::put($cacheKey, $result, $seconds);

                                return $result;
                            }
                        }
                    }
                } catch (Throwable) {
                    // Provider exceptions may contain request URLs with credentials. Never log them.
                }
                Cache::put($cacheKey, ['unavailable' => true], now()->addMinutes(10));

                return null;
            });

            return self::validObservation($result) ? $result : null;
        } catch (Throwable) {
            // Weather is optional. Cache/provider failure must not break site navigation.
            return null;
        }
    }

    private static function validObservation(mixed $value): bool
    {
        return is_array($value)
            && (is_float($value['temperature_c'] ?? null) || is_int($value['temperature_c'] ?? null))
            && abs($value['temperature_c']) <= 80
            && is_string($value['condition'] ?? null) && trim($value['condition']) !== ''
            && mb_strlen($value['condition']) <= 80 && preg_match('/[\x00-\x1f\x7f]/', $value['condition']) === 0
            && is_int($value['observed_at'] ?? null)
            && $value['observed_at'] <= now()->addMinutes(5)->timestamp
            && $value['observed_at'] > now()->subHours(2)->timestamp;
    }
}
