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
            $groups['Content management'] = self::contentLinks();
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
            $groups['Experience & configuration'] = [
                ['/admin/settings', 'Global settings', 'settings'],
                ['/admin/theme', 'Theme & appearance', 'moon'],
                ['/admin/seo', 'SEO & search visibility', 'search'],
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
            ]));
        }

        if ($network && config('network.prelaunch')) {
            $groups['Deferred work'] = [['/admin/newcomers', 'Newcomer source review (standby)', 'globe']];
        }

        return $groups;
    }

    public static function contentLinks(): array
    {
        return array_values(array_filter([
            ['/admin/community', 'Discussions, replies & events', 'discussions'],
            ['/admin/moderation', 'Marketplace listings', 'shopping-bag'],
            ['/admin/business-review?history=all', 'Businesses & updates', 'building'],
            ['/admin/jobs', 'Job listings', 'briefcase'],
            config('network.property_drafts') ? ['/admin/properties', 'Real estate listings', 'house'] : null,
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

        if ($best === null && isset($groups['Workspace']) && preg_match('~^/admin/(moderation|community|jobs|properties|agent-profiles|content-reports|business-review|business-verifications|business-media|business-changes|business-disputes|business-transfers|privacy-requests|community-suggestions|test-accounts)(?:/|$)~', $path)) {
            return '/admin';
        }

        return $best;
    }
}
