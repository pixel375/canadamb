<?php

namespace App\Support;

use App\Models\Location;
use Illuminate\Validation\ValidationException;

final class CommunityRadius
{
    public const OPTIONS = [25, 50, 100, 250];

    private const MAX_CANDIDATES = 5000;

    // Exact CGNDB starter mapping and public point receipt: Actions 48712748191.
    // Archive SHA-256: 702474db0b71bd1e4b025f292aede77acced3f9b8f282af87093cac3cf0ce70f.
    // Match editorial slug, name and type; never override stored coordinates.
    private const STARTER_POINTS = [
        'brandon' => ['Brandon', 'city', 49.846944, -99.952222], // GADMZ
        'dauphin' => ['Dauphin', 'city', 51.149444, -100.04944], // GAGDE
        'elkhorn' => ['Elkhorn', 'rural community', 49.975556, -101.23944], // GAHPW
        'flin-flon' => ['Flin Flon', 'city', 54.768056, -101.8641699], // GAILW
        'portage-la-prairie' => ['Portage la Prairie', 'city', 49.972778, -98.291944], // GAWDD
        'steinbach' => ['Steinbach', 'city', 49.525833, -96.683889], // GBAML
        'thompson' => ['Thompson', 'city', 55.743333, -97.855278], // GBBRP
        'virden' => ['Virden', 'town', 49.850833, -100.93167], // GBCSD
        'winkler' => ['Winkler', 'city', 49.181667, -97.940278], // GBSLJ
        'winnipeg' => ['Winnipeg', 'city', 49.884444, -97.146389], // GBEIN
    ];

    public static function point(?Location $place): ?array
    {
        if (! $place || $place->province !== 'MB' || ! $place->selectable || $place->type === Location::CUSTOM_TYPE) {
            return null;
        }
        $lat = $place->latitude;
        $lon = $place->longitude;
        if ($lat === null && $lon === null && isset(self::STARTER_POINTS[$place->slug])) {
            [$name, $type, $fallbackLat, $fallbackLon] = self::STARTER_POINTS[$place->slug];
            if ($place->name === $name && $place->type === $type) {
                [$lat, $lon] = [$fallbackLat, $fallbackLon];
            }
        }
        if (! is_numeric($lat) || ! is_numeric($lon) || ! is_finite((float) $lat) || ! is_finite((float) $lon)
            || (float) $lat < 48.9 || (float) $lat > 60.1 || (float) $lon < -102.1 || (float) $lon > -88.8) {
            return null;
        }

        return [(float) $lat, (float) $lon];
    }

    public static function within(?Location $origin, int $radius): array
    {
        return array_keys(self::distances($origin, $radius));
    }

    /** @return array<int, float> Community IDs and straight-line kilometres. */
    public static function distances(?Location $origin, int $radius, bool $rejectOverflow = false): array
    {
        if (! in_array($radius, self::OPTIONS, true) || ($point = self::point($origin)) === null) {
            return [];
        }
        // Bound the DB work using a conservative bounding rectangle, then
        // compute exact spherical distance in PHP (same SQLite/MariaDB behavior).
        // Near Manitoba's northern edge, a longitude degree is ~55 km.
        [$lat, $lon] = $point;
        $places = Location::selectable()->where(function ($query) use ($lat, $lon, $radius) {
            $query->where(fn ($bounds) => $bounds->whereBetween('latitude', [$lat - $radius / 110, $lat + $radius / 110])
                ->whereBetween('longitude', [$lon - $radius / 50, $lon + $radius / 50]))
                ->orWhereIn('slug', array_keys(self::STARTER_POINTS));
        })->select(['id', 'name', 'slug', 'type', 'province', 'selectable', 'latitude', 'longitude'])
            ->orderBy('id')->limit(self::MAX_CANDIDATES + 1)->cursor();

        $distances = [];
        foreach ($places as $index => $place) {
            if ($index >= self::MAX_CANDIDATES) {
                if ($rejectOverflow) {
                    throw ValidationException::withMessages(['radius' => 'This radius covers too many communities. Choose a smaller radius or the selected community only.']);
                }

                return [];
            }
            $candidate = self::point($place);
            if ($candidate !== null && ($km = self::distance($point, $candidate)) <= $radius) {
                $distances[(int) $place->id] = $km;
            }
        }

        return $distances;
    }

    /** Compare community centres only, never private addresses or GPS. */
    public static function label(?Location $origin, ?Location $place): ?string
    {
        $from = self::point($origin);
        $to = self::point($place);
        if ($from === null || $to === null) {
            return null;
        }
        if ($origin->id === $place->id) {
            return 'Same community';
        }
        $km = self::distance($from, $to);

        return $km < 1 ? 'Less than 1 km away' : 'Approx. '.(int) round($km).' km away';
    }

    /**
     * A bounded, portable SQL ordering expression. Its keys are canonical
     * database IDs and its values are integer metres, not request strings.
     * Callers use only these two fixed location columns.
     */
    public static function nearestOrder(array $distances, string $column = 'location_id'): ?string
    {
        if ($distances === [] || ! in_array($column, ['location_id', 'business_locations.location_id'], true)) {
            return null;
        }
        $cases = [];
        foreach ($distances as $id => $km) {
            $cases[] = 'WHEN '.(int) $id.' THEN '.(int) round($km * 1000);
        }

        return 'CASE '.$column.' '.implode(' ', $cases).' ELSE 250001 END';
    }

    private static function distance(array $from, array $to): float
    {
        [$lat1, $lon1] = array_map('deg2rad', $from);
        [$lat2, $lon2] = array_map('deg2rad', $to);
        $a = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lon2 - $lon1) / 2) ** 2;

        return 6371.0088 * 2 * asin(sqrt(min(1, max(0, $a))));
    }
}
