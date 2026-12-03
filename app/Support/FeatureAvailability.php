<?php

namespace App\Support;

use App\Models\Site;

final class FeatureAvailability
{
    public function inspect(array $plan): array
    {
        $settings = app(NetworkSettings::class);
        $flags = [];
        foreach ($plan['migrations'] as $migration) {
            foreach ($migration['flags'] as $flag => $state) {
                $flags[$flag] = [
                    'configured' => $state['configured'],
                    'schema_ready' => $migration['schema_ready'],
                    'dependencies_ready' => $state['ready'],
                ];
            }
        }
        $flags['community_suggestions'] = [
            'configured' => $plan['other_rural_review']['configured'],
            'schema_ready' => $plan['other_rural_review']['schema_ready'],
            'dependencies_ready' => SignupLocations::otherRuralEnabled(),
        ];
        foreach (['recurring_events', 'commercial_trial_export', 'property_drafts', 'news_polling', 'sso_enabled'] as $flag) {
            $flags[$flag] = ['configured' => (bool) config('network.'.$flag)];
        }
        ksort($flags);
        $unexpectedOff = array_values(array_filter(PrelaunchFeatureRelease::FLAGS, fn ($flag) => ! ($flags[$flag]['configured'] ?? false)));
        $retiredEnabled = array_values(array_filter(['job_searches', 'marketplace_searches', 'marketplace_search_alerts'], fn ($flag) => (bool) config('network.'.$flag)));
        $sites = [];
        foreach (Site::with('domain')->where('status', 'active')->orderBy('code')->get() as $site) {
            $effective = $settings->forSite($site);
            $modules = [];
            foreach (NetworkSettings::OPERATIONAL_MODULES as $module => $label) {
                $modules[$module] = (bool) ($effective['modules'][$module] ?? false);
            }
            $sites[] = [
                'code' => $site->code,
                'host' => $site->domain?->host,
                'modules' => $modules,
                'pwa_install' => (bool) ($effective['pwa_install_enabled'] ?? true),
                'weather' => (bool) ($effective['weather_enabled'] ?? false),
                'push_registration_available' => PushDevices::available($site),
                'push_delivery_available' => PushDelivery::available($site),
                'site_announcement_count' => count(SiteAnnouncements::visible($effective, $site)),
            ];
        }

        return [
            'mode' => 'Read-only configuration and runtime guards; not authenticated UI acceptance.',
            'integrated_profile_receipt' => PrelaunchFeatureRelease::markerPresent(),
            'other_rural_receipt' => OtherRuralRelease::markerPresent(),
            'flags' => $flags,
            'approved_profile_flags_off' => $unexpectedOff,
            'retired_flags_on' => $retiredEnabled,
            'runtime' => [
                'signup_community' => SignupLocations::enabled(),
                'other_rural' => SignupLocations::otherRuralEnabled(),
                'registration_allowed' => $settings->registrationAllowed(),
                'public_registration_switch' => (bool) config('network.public_registration_enabled'),
                'specific_comment_replies' => ReplyLinks::enabled(),
                'direct_messaging' => DirectMessaging::enabled(),
                'photo_attachments' => MessageAttachments::enabled(),
                'text_attachments' => MessageDocuments::enabled(),
                'business_media' => BusinessMedia::enabled(),
                'commercial_planning' => CommercialRecords::enabled(),
                'member_announcement_delivery' => Announcements::canSend(),
                'push_sender_enabled' => PushDelivery::enabled(),
                'push_public_key_ready' => PushDevices::publicKey() !== null,
                'public_property_advertising' => (bool) config('network.real_estate_public_listings'),
                'commercial_checkout' => (bool) config('network.commercial_test_checkout'),
                'mail_non_delivering' => in_array(config('mail.default'), ['array', 'log'], true),
            ],
            'sites' => $sites,
        ];
    }
}
