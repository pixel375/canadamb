<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class AdminNavigation
{
    public static function groups(User $user): array
    {
        $network = Gate::forUser($user)->allows('manage-network');
        $settings = Gate::forUser($user)->allows('manage-theme');
        $news = Gate::forUser($user)->allows('manage-news');
        $groups = [];
        if ($network) {
            $groups['Workspace'] = [
                ['/admin', 'Moderation inbox', 'shield'],
                ['/admin/communities', 'Community websites', 'map'],
                ['/admin/members', 'Members', 'person'],
                ['/admin/announcements', 'Site announcements', 'news'],
            ];
            $groups['Manage content'] = self::contentLinks();
        }
        if (! $network && Gate::forUser($user)->allows('moderate-community')) {
            $groups['Local moderation'] = [['/admin/community', 'Discussions & events', 'discussions']];
        }
        if ($news) {
            $groups['Editorial'] = [
                ['/admin/news', 'News editorial', 'news'],
                ['/admin/news/feed-health', 'Feed health', 'clock'],
            ];
        }
        if ($settings) {
            $groups['Settings & experience'] = [
                ['/admin/settings', 'Global settings', 'settings'],
                ['/admin/theme', 'Theme & appearance', 'moon'],
                ['/admin/seo', 'SEO & search visibility', 'search'],
                ['/admin/og-images', 'OG Images', 'photo'],
                ['/admin/local-context', 'Local time & weather', 'clock'],
                ['/admin/notifications', 'Notifications', 'bell'],
                ['/admin/publication-policy', 'Moderation policy', 'shield'],
                ...((! config('network.staging') && ! config('onesignal.private_pilot') && (! config('network.prelaunch') || (! config('network.public_registration_enabled') && ! config('network.public_indexing_enabled')))) ? [['/admin/onesignal', 'OneSignal', 'bell']] : []),
            ];
            $groups['Commercial planning'] = array_values(array_filter([
                ['/admin/commercial', 'Advertising & subscriptions', 'tag'],
                CommercialRecords::enabled() ? ['/admin/advertising', 'Campaign requests', 'tag'] : null,
                CommercialRecords::enabled() ? ['/admin/advertising/schedule', 'Campaign schedule', 'calendar'] : null,
                CommercialRecords::enabled() ? ['/admin/entitlements', 'Business trials', 'check'] : null,
                TestCheckoutAttempts::enabled() ? ['/admin/commercial/test-ledger', 'Test payment ledger', 'shield'] : null,
            ]));
        }
        if ($network) {
            $groups['Operations & privacy'] = array_values(array_filter([
                ['/admin/readiness', 'Launch readiness', 'shield'],
                ['/admin/audit', 'Audit log', 'news'],
                $settings ? ['/admin/media-inventory', 'Media inventory', 'photo'] : null,
                $settings && PrivacyRequests::enabled() ? ['/admin/privacy-requests', 'Privacy requests', 'shield'] : null,
            ]));
        }

        if ($network && config('network.prelaunch')) {
            $groups['Operations & privacy'][] = ['/admin/newcomers', 'Move to Manitoba guide', 'globe'];
        }

        return $groups;
    }

    public static function contentLinks(): array
    {
        return array_values(array_filter([
            ['/admin/community', 'Discussions, replies & events', 'discussions'],
            ['/admin/moderation', 'Marketplace listings', 'shopping-bag'],
            ['/admin/moderation#reports', 'Open listing reports', 'shield'],
            ['/admin/business-review?history=all', 'Businesses & updates', 'building'],
            ['/admin/business-claims', 'Ownership claims', 'person'],
            BusinessMedia::enabled() ? ['/admin/business-media', 'Business media', 'photo'] : null,
            ['/admin/jobs', 'Job listings', 'briefcase'],
            config('network.property_drafts') ? ['/admin/properties', 'Real estate listings', 'house'] : null,
            AgentProfiles::enabled() ? ['/admin/agent-profiles', 'Agent profiles', 'person'] : null,
            ['/admin/business-ownership', 'Business ownership', 'person'],
            ContentReports::enabled() ? ['/admin/content-reports', 'Content reports', 'shield'] : null,
        ]));
    }

    public static function active(array $groups, string $path): ?string
    {
        $path = '/'.ltrim($path, '/');
        $best = null;
        foreach ($groups as $links) {
            foreach ($links as [$url]) {
                $route = parse_url($url, PHP_URL_PATH);
                if (($path === $route || ($route !== '/admin' && str_starts_with($path, $route.'/')))
                    && strlen($route) > strlen((string) parse_url($best ?? '', PHP_URL_PATH))) {
                    $best = $url;
                }
            }
        }

        if ($best === null && isset($groups['Workspace'])) {
            return match (true) {
                preg_match('~^/admin/business-(?:verifications|media)(?:/|$)~', $path) === 1 => '/admin/business-review?history=all',
                preg_match('~^/admin/business-(?:changes|disputes|transfers)(?:/|$)~', $path) === 1 => '/admin/business-ownership',
                preg_match('~^/admin/community-suggestions(?:/|$)~', $path) === 1 => '/admin/communities',
                preg_match('~^/admin/(?:public-opening|test-accounts|retention)(?:/|$)~', $path) === 1 => '/admin/readiness',
                default => null,
            };
        }

        return $best;
    }
}
