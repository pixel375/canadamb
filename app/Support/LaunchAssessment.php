<?php

namespace App\Support;

use App\Http\Middleware\RestrictPrelaunch;
use App\Models\Site;

final class LaunchAssessment
{
    public function configuration(): array
    {
        $settings = app(NetworkSettings::class);
        $published = $settings->published();
        $prelaunch = (bool) config('network.prelaunch');
        $publicRegistration = (bool) config('network.public_registration_enabled');
        $publicIndexing = (bool) config('network.public_indexing_enabled');

        return [
            'checks' => [
                'Prelaunch access enabled' => (bool) config('network.prelaunch'),
                'Password gate configured' => RestrictPrelaunch::validHash(config('network.prelaunch_password_hash')),
                'Password-gated real registration enabled' => app(NetworkSettings::class)->privateRegistrationEnabled(),
                'Public registration switch off' => ! $publicRegistration,
                'Public indexing switch off' => ! $publicIndexing,
                'Public property advertising disabled' => ! config('network.real_estate_public_listings'),
                'Debug disabled' => ! config('app.debug'),
                'Host-only sessions' => ! filled(config('session.domain')),
                'Secure session cookies' => config('session.secure') === true && config('session.http_only') === true,
                'Commercial checkout disabled' => ! config('network.commercial_test_checkout'),
            ],
            'registration_mode' => $prelaunch ? ($settings->registrationAllowed() ? 'Password-protected testing enabled' : 'Password-protected testing disabled') : ($settings->registrationAllowed() ? 'Public registration enabled' : ($publicRegistration ? 'Public registration paused — account email unavailable' : 'Registration disabled')),
            'indexing_mode' => $prelaunch || config('network.staging') || ! $publicIndexing ? 'Blocked' : 'Public indexing permitted',
            'active_portals' => Site::where('status', 'active')->count(),
            'weather' => [
                'selected_scope' => true,
                'enabled' => (bool) ($published['weather_enabled'] ?? false),
                'provider_configured' => LocalWeather::configured($published),
                'live_acceptance_verified' => false,
            ],
            'support_configured' => filled(NetworkUrl::main()->contact_email),
            'manual_acceptance' => 'Required; this report does not authorize launch.',
        ];
    }

    public function deliveryConfiguration(): array
    {
        $smtpHost = strtolower(trim((string) config('mail.mailers.smtp.host')));
        $smtpPort = filter_var(config('mail.mailers.smtp.port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $smtpUrl = (string) config('mail.mailers.smtp.url');
        $urlScheme = parse_url($smtpUrl, PHP_URL_SCHEME);
        $urlHost = strtolower((string) parse_url($smtpUrl, PHP_URL_HOST));
        $configuredEndpoint = fn (string $host) => $host !== '' && ! in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
        $configuredSmtp = $smtpUrl !== ''
            ? in_array($urlScheme, ['smtp', 'smtps'], true) && $configuredEndpoint($urlHost)
            : $configuredEndpoint($smtpHost) && $smtpPort !== false;
        $sender = (string) config('mail.from.address');
        $senderDomain = strtolower(substr(strrchr($sender, '@') ?: '', 1));
        $support = NetworkUrl::main()->contact_email;

        return [
            'mail' => [
                'suppressed_for_preview' => (bool) config('network.prelaunch'),
                'non_delivering_transport' => in_array(config('mail.default'), ['array', 'log'], true),
                'smtp_endpoint_configured' => $configuredSmtp,
                'branded_sender_configured' => filter_var($sender, FILTER_VALIDATE_EMAIL) !== false
                    && in_array($senderDomain, ['canadamb.ca', 'brandonmb.ca'], true),
                'private_identity_mail_ready' => PrivateMail::ready('identity'),
                'private_activity_mail_ready' => PrivateMail::ready('activity'),
                'public_identity_mail_configured_after_preview' => IdentityMail::publicConfigured(),
                'public_identity_profile_checks' => IdentityMail::configurationChecks(),
                'public_activity_mail_ready' => TransactionalEmail::publicReady(),
                'private_mail_all_members' => (bool) config('network.private_mail_all_members'),
                'delivery_verified' => false,
            ],
            'support' => [
                'address_configured' => filter_var($support, FILTER_VALIDATE_EMAIL) !== false,
                'monitoring_verified' => false,
            ],
            'onesignal' => OneSignalActivity::readiness(),
            'web_push' => [
                'suppressed_for_preview' => (bool) config('network.prelaunch'),
                'device_intake_enabled' => PushDevices::enabled(),
                'signing_configuration_valid' => VapidPush::signingKey() !== null,
                'sender_enabled' => PushDelivery::enabled(),
                'physical_device_delivery_verified' => false,
            ],
        ];
    }

    public function privatePropertyPreview(): array
    {
        $enabled = PublicProperties::privatePreviewEnabled();
        $portals = $enabled ? Site::with('domain')->where('status', 'active')->get()
            ->filter(fn (Site $site) => PublicProperties::enabled($site) && PropertySaves::enabled($site))
            ->map(fn (Site $site) => $site->domain?->host)->filter()->sort()->values()->all() : [];

        return ['enabled' => $enabled, 'listing_and_bookmark_portals' => $portals];
    }

    public function inspect(): array
    {
        $plan = StagedActivationPlan::inspect();
        $queue = app(QueueInventory::class)->inspect();

        return [
            'mode' => 'read-only; no approval or activation',
            'configuration' => $this->configuration(),
            'staged' => ['core_count' => $plan['core_count'], 'commercial_count' => $plan['commercial_count'], 'blockers' => $plan['blockers']],
            'availability' => app(FeatureAvailability::class)->inspect($plan),
            'professional_profiles' => ProfessionalProfileReadiness::inspect(),
            'private_property_preview' => $this->privatePropertyPreview(),
            'delivery_readiness' => $this->deliveryConfiguration(),
            'governance' => app(LaunchGovernance::class)->inspect(),
            'queue' => $queue,
            'operations' => app(OperationalObservations::class)->inspect($queue),
            'media' => app(PropertyMediaInventory::class)->inspect(100),
            'attachments' => app(MessageFileInventory::class)->inspect(100),
        ];
    }
}
