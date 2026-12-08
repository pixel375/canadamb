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
                'Public registration switch off' => ! $publicRegistration,
                'Public indexing switch off' => ! $publicIndexing,
                'Public property advertising disabled' => ! config('network.real_estate_public_listings'),
                'Debug disabled' => ! config('app.debug'),
                'Host-only sessions' => ! filled(config('session.domain')),
                'Secure session cookies' => config('session.secure') === true && config('session.http_only') === true,
                'Commercial checkout disabled' => ! config('network.commercial_test_checkout'),
            ],
            'registration_mode' => $prelaunch ? ($settings->registrationAllowed() ? 'Password-protected testing enabled' : 'Password-protected testing disabled') : ($publicRegistration ? 'Public registration enabled' : 'Registration disabled'),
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

    public function inspect(): array
    {
        $plan = StagedActivationPlan::inspect();
        $queue = app(QueueInventory::class)->inspect();
        $propertyPreview = PublicProperties::privatePreviewEnabled();
        $previewPortals = $propertyPreview ? Site::with('domain')->where('status', 'active')->get()
            ->filter(fn (Site $site) => PublicProperties::enabled($site) && PropertySaves::enabled($site))
            ->map(fn (Site $site) => $site->domain?->host)->filter()->sort()->values()->all() : [];

        return [
            'mode' => 'read-only; no approval or activation',
            'configuration' => $this->configuration(),
            'staged' => ['core_count' => $plan['core_count'], 'commercial_count' => $plan['commercial_count'], 'blockers' => $plan['blockers']],
            'availability' => app(FeatureAvailability::class)->inspect($plan),
            'professional_profiles' => ProfessionalProfileReadiness::inspect(),
            'private_property_preview' => ['enabled' => $propertyPreview, 'listing_and_bookmark_portals' => $previewPortals],
            'queue' => $queue,
            'operations' => app(OperationalObservations::class)->inspect($queue),
            'media' => app(PropertyMediaInventory::class)->inspect(100),
            'attachments' => app(MessageFileInventory::class)->inspect(100),
        ];
    }
}
