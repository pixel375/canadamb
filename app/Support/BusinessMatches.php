<?php

namespace App\Support;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\Location;
use App\Models\Site;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BusinessMatches
{
    private const STREET_WORDS = [
        'street' => 'st', 'avenue' => 'ave', 'road' => 'rd', 'drive' => 'dr', 'boulevard' => 'blvd', 'lane' => 'ln',
        'court' => 'ct', 'crescent' => 'cres', 'place' => 'pl', 'trail' => 'trl', 'way' => 'way',
        'highway' => 'hwy', 'parkway' => 'pkwy', 'terrace' => 'ter', 'north' => 'n', 'south' => 's', 'east' => 'e', 'west' => 'w',
    ];

    public static function directoryRows(): Builder
    {
        return DB::table('business_locations as branch')
            ->join('businesses as profile', 'profile.id', '=', 'branch.business_id')
            ->join('locations as community', 'community.id', '=', 'branch.location_id')
            ->whereIn('profile.status', ['active', 'pending'])
            ->select('branch.id', 'branch.location_id', 'branch.business_id', 'branch.address', 'branch.location_status',
                'branch.phone as branch_phone', 'branch.website as branch_website', 'profile.name', 'profile.status',
                'profile.phone', 'profile.website', 'community.name as community');
    }

    public static function input(array $data, Location $place): array
    {
        [$street, $unit] = self::address($data['address'], $place->name);

        return ['location' => (int) $place->id, 'street' => $street, 'unit' => $unit, 'name' => self::name($data['name']),
            'phone' => self::phone($data['phone'] ?? null), 'website' => self::website($data['website'] ?? null)];
    }

    public static function premisesKey(BusinessLocation $location): string
    {
        [$street, $unit] = self::address($location->address, $location->location->name);

        return $location->location_id.':'.$street.':'.$unit;
    }

    public static function candidate(object $row): array
    {
        [$street, $unit] = self::address($row->address, $row->community);

        return ['branch' => (int) $row->id, 'business' => (int) $row->business_id, 'location' => (int) $row->location_id,
            'street' => $street, 'unit' => $unit, 'name' => self::name($row->name),
            'phones' => array_values(array_unique(array_filter([self::phone($row->phone), self::phone($row->branch_phone)]))),
            'websites' => array_values(array_unique(array_filter([self::website($row->website), self::website($row->branch_website)]))),
            'closed' => $row->location_status === 'closed', 'public' => $row->status === 'active'];
    }

    public static function match(array $input, array $candidate): ?array
    {
        $local = $input['location'] === $candidate['location'];
        $sameUnit = $input['unit'] === $candidate['unit'];
        $samePremises = $local && $input['street'] !== '' && $input['street'] === $candidate['street']
            && ($sameUnit || $input['unit'] === '' || $candidate['unit'] === '');
        $sameName = $input['name'] !== '' && $input['name'] === $candidate['name'];
        $similar = $sameName || self::similar($input['name'], $candidate['name']);
        $samePhone = in_array($input['phone'], $candidate['phones'], true);
        $sameWebsite = in_array($input['website'], $candidate['websites'], true);
        $relatedWebsite = $sameWebsite;
        foreach ($candidate['websites'] as $other) {
            $relatedWebsite = $relatedWebsite || self::relatedWebsite($input['website'], $other);
        }
        $duplicate = $samePremises && ($sameName || ($similar && $sameUnit && $samePhone && $sameWebsite));

        if (! ($samePremises || $local && $similar || $samePhone || $relatedWebsite)) {
            return null;
        }

        return [
            'business' => $candidate['business'], 'branch' => $candidate['branch'], 'duplicate' => $duplicate,
            'closed' => $candidate['closed'], 'public' => $candidate['public'],
            'score' => ($duplicate ? 100 : 0) + ($samePremises ? 25 : 0) + ($sameName ? 14 : ($similar ? 8 : 0))
                + ($samePhone ? 15 : 0) + ($sameWebsite ? 15 : ($relatedWebsite ? 7 : 0)) + ($local ? 6 : 0),
            'signals' => array_keys(array_filter(['address' => $samePremises, 'name' => $similar, 'phone' => $samePhone, 'website' => $relatedWebsite])),
        ];
    }

    public static function find(array $data, Location $place, bool $includeRemote): array
    {
        $input = self::input($data, $place);
        $candidates = self::directoryRows()->where(function ($query) use ($place, $input, $includeRemote) {
            $query->where('branch.location_id', $place->id);
            if ($includeRemote && $input['phone'] !== '') {
                // Separators and country/extension digits are allowed in stored phone text.
                $pattern = '%'.implode('%', str_split($input['phone'])).'%';
                $query->orWhere('branch.phone', 'like', $pattern)->orWhere('profile.phone', 'like', $pattern);
            }
            if ($includeRemote && $input['website'] !== '') {
                $pattern = '%'.strtr(self::websiteHost($input['website']), ['%' => '!%', '_' => '!_', '!' => '!!']).'%';
                $query->orWhereRaw("LOWER(branch.website) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(profile.website) LIKE ? ESCAPE '!'", [$pattern]);
            }
        })->lazyById(250, 'branch.id', 'id');

        $matches = [];
        $blocked = false;
        foreach ($candidates as $row) {
            $match = self::match($input, self::candidate($row));
            if (! $match) {
                continue;
            }
            $blocked = $blocked || $match['duplicate'];
            if (! $match['public'] || ($match['closed'] && ! $match['duplicate'])) {
                continue;
            }
            $business = $match['business'];
            if ($match['score'] > ($matches[$business]['score'] ?? 0)) {
                $matches[$business] = $match;
            }
        }
        uasort($matches, fn ($left, $right) => ($right['score'] <=> $left['score']) ?: ($left['branch'] <=> $right['branch']));

        return [
            'blocked' => $blocked,
            'matches' => array_slice($matches, 0, 12, preserve_keys: true),
            'fingerprint' => hash('sha256', json_encode([$input, $matches], JSON_THROW_ON_ERROR)),
        ];
    }

    public static function cards(array $matches, Site $site, int $member): array
    {
        $directory = app(BusinessDirectory::class);
        $main = NetworkUrl::main();
        $profiles = Business::where('status', 'active')->whereKey(array_keys($matches))->with(['locations.location', 'members'])->get()->keyBy('id');
        $cards = [];
        foreach ($matches as $id => $match) {
            $profile = $profiles->get($id);
            $branch = $profile?->locations->firstWhere('id', $match['branch']);
            if (! $branch) {
                continue;
            }
            $samePortal = $site->isNetwork() || (int) $branch->location_id === (int) $site->location_id;
            if (! $samePortal && ! $directory->enabled($main)) {
                continue;
            }
            $closed = ! $branch->isOpen();
            $owner = $profile->members->firstWhere('id', $member);
            $reopen = $owner?->pivot->role === 'owner' && BusinessChanges::enabled()
                ? '/account/businesses/'.$profile->id.'/changes?reopen='.$branch->id.'#branch-existing'
                : '/contact?topic=business';
            $path = $closed ? $reopen : '/businesses/'.$profile->slug;
            $portal = $samePortal ? $site : $main;
            $url = $samePortal ? $path : NetworkUrl::to($portal, $path);
            if (! $closed && $samePortal) {
                $url = LocationScope::detailUrl($path);
            }
            $cards[] = [
                'name' => $profile->name, 'address' => $branch->address, 'community' => $branch->location->name, 'url' => $url, 'closed' => $closed,
                'claim' => ! $closed && $profile->members->isEmpty() ? self::actionUrl($url, 'claim_location', $branch->id, '#claim-business-heading') : null,
                'access' => ! $closed && self::canRequestAccess($profile, $member) ? self::actionUrl($url, 'request_access', 1, '#business-message') : null,
            ];
            if (count($cards) === 4) {
                break;
            }
        }

        return $cards;
    }

    private static function canRequestAccess(Business $profile, int $member): bool
    {
        if (! BusinessAccess::enabled() || $profile->members->contains('id', $member)) {
            return false;
        }
        $owner = BusinessInquirySettings::recipient($profile, false);

        return $owner !== null && $profile->members->firstWhere('id', $owner)?->hasVerifiedEmail()
            && ! AccountRestrictions::blocked($owner);
    }

    private static function actionUrl(string $url, string $key, int $value, string $anchor): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').$key.'='.$value.$anchor;
    }

    private static function address(string $value, string $community): array
    {
        $value = strtolower(Str::ascii($value));
        $value = preg_replace('/\b[a-z]\d[a-z][\s-]*\d[a-z]\d\b/i', '', $value);
        $unit = '';
        $value = preg_replace_callback('/(?:\b(?:unit|suite|ste|apt|apartment)\.?\s*#?\s*|#\s*)([a-z0-9]+)\b/i',
            function ($match) use (&$unit) {
                $unit = ltrim($match[1], '0') ?: '0';

                return ' ';
            }, $value, 1);
        if ($unit === '' && preg_match('/^\s*([a-z0-9]+)\s*-\s*(\d+[a-z]?)\s+/', $value, $prefix)) {
            $unit = ltrim($prefix[1], '0') ?: '0';
            $value = $prefix[2].' '.substr($value, strlen($prefix[0]));
        }
        $value = preg_replace('/\s+(?:canada|manitoba|mb)(?:\s+(?:canada|manitoba|mb))*$/', '', self::words($value));
        $town = preg_quote(self::words($community), '/');
        $value = preg_replace('/\s+'.$town.'$/', '', $value);
        $tokens = explode(' ', $value);
        $street = implode(' ', array_map(fn ($word) => self::STREET_WORDS[$word] ?? $word, $tokens));

        return [$street, $unit];
    }

    private static function name(string $value): string
    {
        $words = self::words(str_replace(['&', '.'], [' and ', ''], $value));
        $words = preg_replace('/(?: (?:incorporated|inc|limited|ltd|corporation|corp|llc|ulc|company|co))+$/', '', $words);

        return str_replace(' ', '', $words);
    }

    private static function similar(string $left, string $right): bool
    {
        $size = max(strlen($left), strlen($right));

        return min(strlen($left), strlen($right)) >= 5 && levenshtein($left, $right) <= max(1, intdiv($size, 5));
    }

    private static function words(string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($value))));
    }

    private static function phone(?string $value): string
    {
        $number = preg_replace('/\D/', '', preg_replace('/\s*(?:ext\.?|x|#)\s*\d+\s*$/i', '', $value ?? ''));

        return match (true) {
            strlen($number) === 10 => $number,
            strlen($number) === 11 && $number[0] === '1' => substr($number, 1),
            default => '',
        };
    }

    // A root domain and a location page can be a lead, but a shared
    // platform host alone is insufficient.
    public static function websiteHost(string $website): string
    {
        return explode('?', explode('/', $website, 2)[0], 2)[0];
    }

    private static function relatedWebsite(string $left, string $right): bool
    {
        $host = self::websiteHost($left);

        return $host !== '' && $host === self::websiteHost($right) && ($left === $host || $right === $host)
            && ! in_array($host, ['facebook.com', 'instagram.com', 'linktr.ee', 'google.com', 'yelp.ca', 'yellowpages.ca'], true);
    }

    private static function website(?string $value): string
    {
        $parts = parse_url(trim($value ?? ''));
        $host = preg_replace('/^www\./i', '', strtolower(rtrim($parts['host'] ?? '', '.')));
        if ($host === '') {
            return '';
        }
        $path = rtrim($parts['path'] ?? '', '/');
        parse_str($parts['query'] ?? '', $query);
        $query = array_filter($query, fn ($key) => ! str_starts_with($key, 'utm_') && ! in_array($key, ['gclid', 'fbclid'], true), ARRAY_FILTER_USE_KEY);
        ksort($query);

        return $host.(isset($parts['port']) ? ':'.$parts['port'] : '').$path.($query ? '?'.http_build_query($query) : '');
    }
}
