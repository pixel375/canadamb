<?php

namespace App\Support;

use App\Http\Middleware\RestrictPrelaunch;
use App\Models\Site;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class PublicOpeningReadiness
{
    public const PHASES = ['browse' => 'Public browsing only', 'signup' => 'Public browsing and verified signup', 'indexing' => 'Public browsing, signup and indexing'];

    private const HOSTS = ['brandonmb.ca', 'canadamb.ca'];

    public static function target(string $phase, bool $property, bool $activityEmail): array
    {
        if (! array_key_exists($phase, self::PHASES)) {
            throw new InvalidArgumentException('Select browse, signup or indexing.');
        }

        return [
            'network.prelaunch' => false,
            'network.public_registration_enabled' => $phase !== 'browse',
            'network.public_indexing_enabled' => $phase === 'indexing',
            'network.real_estate_public_listings' => $property,
            'network.public_activity_mail' => $activityEmail,
            'network.news_polling' => false,
            'network.commercial_test_checkout' => false,
            ...($property ? ['network.property_saves' => true] : []),
            'mail.default' => 'smtp',
        ];
    }

    public static function current(): array
    {
        $keys = array_keys(self::target('indexing', true, true));
        $state = [];
        foreach ($keys as $key) {
            $state[$key] = $key === 'mail.default' ? (config($key) === 'smtp' ? 'smtp' : 'not smtp') : (bool) config($key);
        }

        return $state;
    }

    private static function matches(array $target, array $current): bool
    {
        foreach ($target as $key => $value) {
            if (($current[$key] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }

    public static function phaseMatches(string $phase, bool $property, bool $activityEmail): bool
    {
        return self::matches(self::target($phase, $property, $activityEmail), self::current());
    }

    public function inspect(string $phase, bool $property = false, bool $activityEmail = false, bool $active = false): array
    {
        $target = self::target($phase, $property, $activityEmail);
        $current = self::current();
        $sites = Site::with(['domain', 'location'])->where('status', 'active')->get()->keyBy(fn (Site $site) => $site->domain?->host);
        $main = $sites->get('canadamb.ca');
        $child = $sites->get('brandonmb.ca');
        $expectedHosts = $sites->keys()->sort()->values()->all() === self::HOSTS;
        $plan = StagedActivationPlan::inspect();
        $professional = ProfessionalProfileReadiness::inspect();
        $settings = app(NetworkSettings::class);
        $queue = app(QueueInventory::class)->inspect();
        $published = $settings->published();
        $credentials = OneSignalCredentials::status();
        $profileFlags = ['member_profiles', 'member_avatars', 'business_verification'];
        $private = $current['network.prelaunch'];
        $sourceConsistent = $private
            ? ! $current['network.public_registration_enabled'] && ! $current['network.public_indexing_enabled']
                && ! $current['network.real_estate_public_listings'] && ! $current['network.public_activity_mail']
                && config('mail.default') === 'array'
            : (! $current['network.public_indexing_enabled'] || $current['network.public_registration_enabled']) && config('mail.default') === 'smtp';

        $checks = [
            ($active ? 'Actual configuration matches the selected opening phase and independent switches' : 'Current preview or public source configuration is consistent') => $active ? self::matches($target, $current) : $sourceConsistent,
            'Production origin, disabled debug and non-staging environment' => app()->isProduction() && config('app.url') === 'https://canadamb.ca' && ! config('network.staging') && ! config('app.debug'),
            'Password gate remains configured for emergency closure' => RestrictPrelaunch::validHash(config('network.prelaunch_password_hash')) && filled(config('app.key')),
            'Secure host-only session cookies and database-backed services' => config('session.secure') === true && config('session.http_only') === true
                && config('session.encrypt') === true && blank(config('session.domain')) && config('session.same_site') === 'lax'
                && config('session.driver') === 'database' && config('cache.default') === 'database' && config('queue.default') === 'database',
            'Exactly CanadaMB and BrandonMB are active with intended scope and SSO callback' => $expectedHosts && $main?->isNetwork() === true
                && $child?->code === 'brandon' && $child?->location?->slug === 'brandon' && Identity::communityClient($child) !== null,
            'Integrated schema and feature profile complete' => $plan['blockers'] === [] && $plan['core_count'] === 29 && $plan['commercial_count'] === 2
                && hash_equals(PrelaunchFeatureRelease::MANIFEST, $plan['manifest_sha256'])
                && collect($plan['migrations'])->every(fn ($row) => $row['recorded'] && $row['schema_ready'])
                && collect(PrelaunchFeatureRelease::FLAGS)->every(fn ($flag) => (bool) config('network.'.$flag)),
            'Signup communities and Other / Custom ready' => SignupLocations::enabled() && SignupLocations::otherRuralEnabled(),
            'No unresolved manually verified legacy preview accounts' => ! PreviewAccounts::manualVerificationOutstanding()->exists(),
            'Member profiles, photos and business verification ready' => $professional['blockers'] === []
                && collect($profileFlags)->every(fn ($flag) => ($professional['flags'][$flag]['configured'] ?? false) && ($professional['flags'][$flag]['dependencies_ready'] ?? false)),
            'Support inbox and public identity SMTP profile configured' => filter_var($main?->contact_email, FILTER_VALIDATE_EMAIL) !== false && IdentityMail::publicConfigured(),
            'Ordinary activity email preferences and delivery records installed' => MemberEmailPreferences::available() && Schema::hasTable('transactional_email_events'),
            'General member OneSignal delivery configured on both portals' => $expectedHosts && OneSignalActivity::memberEnabled()
                && collect(self::HOSTS)->every(fn ($host) => ($credentials['configured'][$host] ?? false) && OneSignalActivity::memberAvailable($sites[$host])),
            'Weather provider configured' => LocalWeather::configured($published),
            'Queue processing configured without failed or overdue work' => config('network.cron_queue_drain') && $queue['database_queue'] === true && $queue['failed'] === 0
                && $queue['retryable_reservations'] === 0 && ($queue['oldest_ready_seconds'] ?? 0) <= 300,
            'Deferred feed polling and commercial checkout remain off' => ! config('network.news_polling') && ! config('network.commercial_test_checkout'),
        ];

        foreach (self::HOSTS as $host) {
            $site = $sites->get($host);
            $effective = $site ? $settings->forSite($site) : [];
            $checks[$host.' — Marketplace, discussions, events, directory, jobs and news browsing available'] = $site !== null
                && collect(['marketplace', 'community', 'events', 'businesses', 'jobs', 'news'])->every(fn ($module) => ($effective['modules'][$module] ?? false) === true);
            $checks[$host.' — weather and PWA enabled'] = ($effective['weather_enabled'] ?? false) === true && ($effective['pwa_install_enabled'] ?? true) === true && $site !== null;
        }

        if ($property) {
            $checks['Selected public real estate: publication, renewal, report and bookmark schema ready'] = $professional['schema_ready']
                && $professional['blockers'] === [] && ($professional['flags']['real_estate_public_listings']['dependencies_ready'] ?? false)
                && config('network.property_drafts') && PublicProperties::schemaReady() && PropertySaves::schemaReady()
                && PropertyPublicationProvenance::enabled();
            if ($active) {
                $checks['Selected public real estate: listings, renewals and bookmarks active on both portals'] = $expectedHosts
                    && collect(self::HOSTS)->every(fn ($host) => PublicProperties::enabled($sites[$host]) && PropertyPublishing::revisionEnabled($sites[$host]) && PropertySaves::enabled($sites[$host]));
            }
        }

        if ($activityEmail && $active) {
            $checks['Selected public ordinary activity email enabled'] = TransactionalEmail::publicReady() && TransactionalEmail::queueReady();
        }

        if ($active && $target['network.public_registration_enabled']) {
            $checks['Verified public signup actually available'] = $settings->registrationAllowed();
        }

        $checks = array_map('boolval', $checks);
        $blockers = array_keys(array_filter($checks, fn ($passed) => ! $passed));

        return [
            'mode' => $active ? 'Read-only active phase verification' : 'Read-only prospective phase assessment',
            'phase' => $phase,
            'phase_label' => self::PHASES[$phase],
            'property_selected' => $property,
            'activity_email_selected' => $activityEmail,
            'release' => config('release.version'),
            'current' => $current,
            'target' => $target,
            'checks' => $checks,
            'blockers' => $blockers,
            'technical_checks_passed' => $blockers === [],
            'content_inventory' => $this->inventory($sites),
            'manual_acceptance' => [
                'Owner approval of exact candidate, selected phase and independent property and activity-mail switches.',
                'Review existing publicly visible records for unintended preview content; no automatic deletion.',
                'Confirm support, actual mail, subscribed-device delivery, relevant legal/policy acceptance and hosting account headroom.',
                'Verify external both-domain HTTPS access, SSO, registration, public/private routes, robots and sitemap after the authorized transition.',
            ],
            'activation_authorized' => false,
        ];
    }

    private function inventory($sites): array
    {
        // Use existing public visibility scopes, never candidate drafts, private
        // addresses, member messages, emails or other record-level information.
        $marketplace = app(Marketplace::class);
        $business = app(BusinessDirectory::class);
        $community = app(Community::class);
        $jobs = app(JobBoard::class);
        $news = app(News::class);
        $result = [];
        foreach (self::HOSTS as $host) {
            $site = $sites->get($host);
            if (! $site) {
                continue;
            }
            $result[$host] = [
                'marketplace' => $marketplace->enabled($site) ? $marketplace->visible($site)->count() : null,
                'businesses' => $business->enabled($site) ? $business->visible($site)->count() : null,
                'community' => $community->enabled($site, 'community') ? $community->threads($site->location_id)->count() : null,
                'upcoming_events' => $community->enabled($site, 'events') ? $community->upcoming($community->events($site->location_id))->count() : null,
                'jobs' => $jobs->enabled($site) ? $jobs->visible($site->location_id)->count() : null,
                'news' => $news->enabled($site) ? $news->visible($site->location_id)->count() : null,
                'property' => PublicProperties::enabled($site) ? PublicProperties::visible($site)->count() : null,
            ];
        }

        return $result;
    }
}
