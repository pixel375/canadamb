<?php

namespace App\Console\Commands;

use App\Support\BusinessActors;
use App\Support\BusinessMedia;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MatchBusinessLogos extends Command
{
    protected $signature = 'businesses:match-logos {--admin= : Authorized network administrator ID}
        {--limit=100 : Maximum candidate domains}
        {--lookup : Evaluate candidates using the Logo.dev API}';

    protected $description = 'Report existing logo candidates by business website domain';

    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $admin = filter_var($this->option('admin'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($limit === false || $admin === false || ! BusinessMedia::enabled()) {
            $this->error('Supply an authorized network administrator and a limit of 1 to 100 with business media available.');

            return self::FAILURE;
        }
        BusinessActors::reviewer($admin);
        $lookup = $this->option('lookup');
        $key = config('services.logo_dev.secret');
        if ($lookup && ! filled($key)) {
            $this->error('Configure the server-side LOGO_DEV_SECRET_KEY to run lookups.');

            return self::FAILURE;
        }

        $businesses = BusinessMedia::logoCandidates();
        $candidates = [];
        $sharedDomains = [];
        foreach ((clone $businesses)->lazyById(250, 'id') as $business) {
            $domain = self::domain($business->website);
            if ($domain === null) {
                continue;
            }
            $sharedDomains[$domain] = ($sharedDomains[$domain] ?? 0) + 1;
            if (count($candidates) < $limit && ! isset($candidates[$domain])) {
                $candidates[$domain] = ['business_id' => $business->id, 'business' => $business->name, 'domain' => $domain];
            }
        }
        $rows = [];
        $blocked = null;
        foreach ($candidates as $domain => $row) {
            $row['eligible_profiles_with_domain'] = $sharedDomains[$domain];
            $row['status'] = $lookup ? 'unqueried' : 'domain_candidate';
            if ($lookup && $blocked === null) {
                [$row['status'], $blocked] = $this->lookup($domain, $key);
            }
            $rows[] = $row;
        }

        $this->line(json_encode([
            'eligible_profiles' => $businesses->count(), 'profiles_with_supported_domain' => array_sum($sharedDomains),
            'distinct_supported_domains' => count($sharedDomains), 'lookup' => (bool) $lookup, 'blocker' => $blocked, 'candidates' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return $blocked === null ? self::SUCCESS : self::FAILURE;
    }

    private function lookup(string $domain, string $key): array
    {
        try {
            $response = Http::withToken($key)->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->get('https://api.logo.dev/v2/brands/logo', ['domain' => $domain]);
        } catch (ConnectionException) {
            return ['lookup_failed', 'Provider connection failed.'];
        }

        if ($response->status() === 202) {
            return ['indexing', null];
        }
        if ($response->status() === 404) {
            return ['no_logo', null];
        }
        if (! $response->ok()) {
            return ['lookup_failed', 'Provider returned HTTP '.$response->status().'.'];
        }

        $direct = $response->json('metadata.resolution.type') === 'domain'
            && $response->json('metadata.resolution.method') === 'direct'
            && $response->json('metadata.resolution.value') === $domain;
        $logo = $response->json('data.kind') === 'logo' && $response->json('data.status') === 'ready'
            && str_starts_with((string) $response->json('data.url'), 'https://img.logo.dev/assets/');

        return [$direct && $logo ? 'logo_found_needs_rights_review' : 'identity_or_asset_uncertain', null];
    }

    private static function domain(?string $website): ?string
    {
        $url = parse_url($website ?? '');
        $domain = preg_replace('/^www\./', '', strtolower($url['host'] ?? ''));
        if (! in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true)
            || isset($url['user']) || isset($url['pass'])
            || ! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || ! str_contains($domain, '.') || filter_var($domain, FILTER_VALIDATE_IP)) {
            return null;
        }
        foreach (['facebook.com', 'instagram.com', 'linkedin.com', 'google.com', 'linktr.ee', 'wixsite.com', 'square.site', 'business.site'] as $platform) {
            if ($domain === $platform || str_ends_with($domain, '.'.$platform)) {
                return null;
            }
        }

        return $domain;
    }
}
