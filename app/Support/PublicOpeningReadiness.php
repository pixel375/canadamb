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

    /**
     * Allowlisted prospective environment assignments only; never read or
     * modify production .env or output values for credentials.
     */
    public static function environmentTarget(string $phase, bool $property, bool $activityEmail): array
    {
        $target = self::target($phase, $property, $activityEmail);

        return [
            'CANADAMB_PRELAUNCH' => false,
            'CANADAMB_PUBLIC_REGISTRATION_ENABLED' => $target['network.public_registration_enabled'],
            'CANADAMB_PUBLIC_INDEXING_ENABLED' => $target['network.public_indexing_enabled'],
            'CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS' => $property,
            'CANADAMB_PUBLIC_ACTIVITY_MAIL' => $activityEmail,
            'CANADAMB_NEWS_POLLING' => false,
            'CANADAMB_COMMERCIAL_TEST_CHECKOUT' => false,
            ...($property ? ['CANADAMB_PROPERTY_SAVES' => true] : []),
            'CANADAMB_PUBLIC_MAILER' => 'smtp',
        ];
    }

    public static function emergencyReclosure(): array
    {
        return [
            'CANADAMB_PRELAUNCH' => true,
            'CANADAMB_PUBLIC_REGISTRATION_ENABLED' => false,
            'CANADAMB_PUBLIC_INDEXING_ENABLED' => false,
            'CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS' => false,
            'CANADAMB_PUBLIC_ACTIVITY_MAIL' => false,
            'CANADAMB_NEWS_POLLING' => false,
            'CANADAMB_COMMERCIAL_TEST_CHECKOUT' => false,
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

    public function inspect(string $phase, bool $property = false, bool $activityEmail = false, bool $active = false, bool $includeInventory = true): array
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

        $observations = app(OperationalObservations::class)->inspect($queue);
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
            'Published privacy contact matches the approved support address' => LaunchGovernance::primaryContactMatches($main?->contact_email),
            'Ordinary activity email preferences and delivery records installed' => MemberEmailPreferences::available() && Schema::hasTable('transactional_email_events'),
            'General member OneSignal delivery configured on both portals' => $expectedHosts && OneSignalActivity::memberEnabled()
                && collect(self::HOSTS)->every(fn ($host) => ($credentials['configured'][$host] ?? false) && OneSignalActivity::memberAvailable($sites[$host])),
            'Weather provider configured' => LocalWeather::configured($published),
            'Queue processing configured without failed or overdue work' => config('network.cron_queue_drain') && $queue['database_queue'] === true && $queue['failed'] === 0
                && $queue['retryable_reservations'] === 0 && ($queue['oldest_ready_seconds'] ?? 0) <= 300,
            'Recent scheduler log observation (not execution proof)' => $observations['scheduler']['state'] === 'Recent log activity only',
            'Private member requests, messaging, image and document attachments available' => PrivacyRequests::enabled()
                && DirectMessaging::enabled() && MessageAttachments::enabled() && MessageDocuments::enabled(),
            'Deferred feed polling and commercial checkout remain off' => ! config('network.news_polling') && ! config('network.commercial_test_checkout'),
        ];

        foreach (self::HOSTS as $host) {
            $site = $sites->get($host);
            $effective = $site ? $settings->forSite($site) : [];
            $checks[$host.' — Marketplace, discussions, events, directory, jobs and news browsing available'] = $site !== null
                && app(Marketplace::class)->enabled($site) && app(Community::class)->enabled($site, 'community')
                && app(Community::class)->enabled($site, 'events') && app(BusinessDirectory::class)->enabled($site)
                && app(JobBoard::class)->enabled($site) && app(News::class)->enabled($site);
            $checks[$host.' — weather and PWA enabled'] = ($effective['weather_enabled'] ?? false) === true && ($effective['pwa_install_enabled'] ?? true) === true && $site !== null;
        }

        if ($property) {
            $checks['Selected public real estate: publication, renewal, report and bookmark schema ready'] = $professional['schema_ready']
                && $professional['blockers'] === [] && ($professional['flags']['real_estate_public_listings']['dependencies_ready'] ?? false)
                && config('network.property_drafts') && PublicProperties::schemaReady() && PropertySaves::schemaReady()
                && PropertyPublicationProvenance::enabled();
        }

        // Only these read-only feature predicates are evaluated against a
        // proposed configuration. No route, mail, queue, migration, configuration-file write or
        // provider action is executed. Current inventory stays in current mode.
        $targetChecks = $active
            ? $this->phaseChecks($target, $sites, $expectedHosts, $settings)
            : $this->prospectiveChecks($target, $sites, $expectedHosts, $settings);
        $checks += $targetChecks;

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
            'environment_target' => self::environmentTarget($phase, $property, $activityEmail),
            'emergency_reclosure' => self::emergencyReclosure(),
            'checks' => $checks,
            'blockers' => $blockers,
            'technical_checks_passed' => $blockers === [],
            'content_inventory' => $includeInventory ? $this->inventory($sites) : [],
            'phase_checks' => $targetChecks,
            'phase_checks_mode' => $active ? 'Actual runtime predicates' : 'Projected runtime predicates (temporary in-memory configuration only)',
            'scheduler_observation' => $observations['scheduler'],
            'manual_acceptance' => [
                'Owner approval of exact candidate, selected phase and independent property and activity-mail switches.',
                'Review existing publicly visible records for unintended preview content; no automatic deletion.',
                'Confirm support, actual mail, subscribed-device delivery, relevant legal/policy acceptance and hosting account headroom.',
                'Verify external both-domain HTTPS access, SSO, registration, public/private routes, robots and sitemap after the authorized transition.',
            ],
            'activation_authorized' => false,
        ];
    }

    private function prospectiveChecks(array $target, $sites, bool $expectedHosts, NetworkSettings $settings): array
    {
        // Project the configured future transport, not the desired one.
        // A disabled/missing SMTP profile must stay a prospective blocker.
        $target['mail.default'] = config('mail.after_preview');
        if (config('mail.prepared_public_profile')) {
            $target['mail.from.name'] = config('mail.after_preview_sender_name');
        }
        $original = [];
        foreach (array_keys($target) as $key) {
            $original[$key] = config($key);
        }

        try {
            config($target);

            return $this->phaseChecks($target, $sites, $expectedHosts, $settings);
        } finally {
            config($original);
        }
    }

    private function phaseChecks(array $target, $sites, bool $expectedHosts, NetworkSettings $settings): array
    {
        $property = $target['network.real_estate_public_listings'];
        $mail = $target['network.public_activity_mail'];
        $signup = $target['network.public_registration_enabled'];

        return [
            'Phase — identity email usable; existing members can recover accounts' => ! config('network.prelaunch') && config('mail.default') === 'smtp'
                && IdentityMail::publicUsable() && IdentityMail::publicConfigured(),
            'Phase — registration availability matches selected phase' => $settings->registrationAllowed() === $signup,
            'Phase — ordinary activity email matches independent selection' => TransactionalEmail::publicReady() === $mail
                && TransactionalEmail::queueReady() === $mail,
            'Phase — real estate visibility matches independent selection on both portals' => $expectedHosts
                && collect(self::HOSTS)->every(fn ($host) => PublicProperties::enabled($sites[$host]) === $property
                    && (! $property || (PropertyPublishing::revisionEnabled($sites[$host]) && PropertySaves::enabled($sites[$host])))),
            'Phase — general-member device notifications remain available on both portals' => $expectedHosts
                && collect(self::HOSTS)->every(fn ($host) => OneSignalActivity::memberAvailable($sites[$host])),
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
