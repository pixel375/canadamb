<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\RedirectResponse;

final class SearchRecovery
{
    private const PUBLIC_FILTERS = ['/', 'marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'events/calendar', 'news'];

    public static function render(ValidationException $error, Request $request): ?RedirectResponse
    {
        if ($request->isMethod('POST') && ! $request->expectsJson() && $request->hasSession()
            && preg_match('~^account/messages/[1-9][0-9]*$~D', $request->path())) {
            $old = array_filter($request->only('body', 'submission'), fn ($value) => is_string($value) && strlen($value) <= 8000);

            return redirect(LocationScope::detailUrl('/'.$request->path()))->withErrors($error->errors())->withInput($old)
                ->header('Cache-Control', 'private, no-store');
        }
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->query->count() === 0 || ! $request->hasSession()) {
            return null;
        }
        $public = $request->is(...self::PUBLIC_FILTERS);
        $management = $request->is('account/listings', 'account/events', 'account/properties', 'account/messages',
            'account/notifications', 'account/community-notifications', 'account/businesses', 'account/discussions', 'account/replies',
            'account/followed-discussions', 'account/saved', 'account/saved-jobs', 'account/saved-properties', 'account/content-reports',
            'account/listing-reports', 'account/business-disputes', 'account/business-access', 'account/blocked-members', 'account/properties/history', 'account/privacy-requests',
            'account/businesses/*/jobs', 'account/businesses/*/updates', 'account/businesses/*/changes',
            'admin/members', 'admin/moderation', 'admin/community', 'admin/jobs', 'admin/properties', 'admin/content-reports',
            'admin/business-review', 'admin/business-ownership', 'admin/business-media', 'admin/business-changes',
            'admin/business-disputes', 'admin/business-transfers', 'admin/audit', 'admin/news', 'admin/notifications',
            'admin/advertising', 'admin/entitlements', 'admin/privacy-requests', 'admin/test-accounts',
            'admin/news/feed-health', 'admin/communities', 'admin/community-suggestions', 'admin', 'admin/agent-profiles',
            'admin/business-verifications', 'admin/media-inventory')
            || (bool) preg_match('~^account/businesses/[1-9][0-9]*/(?:media|advertising)$~D', $request->path());
        // Detail recovery handles only known read-side filters after the
        // controller's normal record/participant checks. Never recover an
        // authorization, missing-record, or malformed evidence/cursor error.
        $fields = array_keys($error->errors());
        $profile = ($request->is('account/profile') || (bool) preg_match('~^users/[1-9][0-9]*$~D', $request->path()))
            && ! array_diff($fields, ['q', 'category', 'condition', 'min_price', 'max_price', 'sort', 'inventory_location',
                'listing_page', 'discussion_page', 'business_page', 'active_property_page', 'sold_property_page']);
        $inbox = (bool) preg_match('~^account/messages/[1-9][0-9]*$~D', $request->path())
            && ! array_diff($fields, ['q', 'view', 'kind', 'role', 'sort', 'page', 'history']);
        // Drop only an invalid optional return context on known owned GET
        // editors/history pages; ordinary edit validation is not redirected.
        $returnContext = (bool) preg_match('~^(?:marketplace/new|account/listings/[1-9][0-9]*/(?:edit|duplicate|history)|account/properties/(?:new|[1-9][0-9]*(?:/(?:edit|duplicate))?)|account/businesses/[1-9][0-9]*/jobs/[1-9][0-9]*/(?:edit|duplicate)|account/businesses/[1-9][0-9]*/advertising/[1-9][0-9]*/edit|account/(?:discussions|replies|events)/[1-9][0-9]*/edit)$~D', $request->path())
            && ! array_filter($fields, fn ($field) => $field !== 'return_filters' && ! str_starts_with($field, 'return_filters.'));
        // Other detail recovery is limited to the page parameter on known paginated views.
        $detailPage = isset($error->errors()['page'])
            && (bool) preg_match('~^(?:community/[1-9][0-9]*|businesses/[^/]+|account/listings/[1-9][0-9]*/history|admin/news/[1-9][0-9]*/history|account/job-searches/[1-9][0-9]*|account/businesses/[1-9][0-9]*/(?:media|advertising))$~D', $request->path());
        if (! $public && ! $management && ! $detailPage && ! $profile && ! $inbox && ! $returnContext) {
            return null;
        }
        $path = $request->is('events/calendar') ? '/events' : '/'.ltrim($request->path(), '/');
        $field = $request->is('admin/members') ? 'signup_location' : 'location';
        $custom = $request->query($field) === 'other-rural' && isset($error->errors()['custom_community']);
        $query = [];
        $old = [];
        $messages = $error->errors();
        if ($custom) {
            $query = array_filter($request->query->all(), fn ($value) => is_string($value) && strlen($value) <= 600);
            unset($query[$field], $query['custom_community'], $query['page']);
            foreach (array_keys($error->errors()) as $invalid) {
                unset($query[$invalid]);
            }
            $typed = $request->query('custom_community');
            $old = [$field => 'other-rural', 'custom_community' => is_string($typed) && mb_check_encoding($typed, 'UTF-8') ? mb_substr($typed, 0, 150) : ''];
        }
        // A second invalid filter after a failed custom lookup must not erase
        // the typed location during the final recovery redirect.
        if (! $custom && $request->session()->getOldInput($field) === 'other-rural'
            && $request->session()->has('errors')) {
            $previous = $request->session()->get('errors')->getBag('default')->get('custom_community');
            $typed = $request->session()->getOldInput('custom_community');
            if ($previous && is_string($typed)) {
                $old = [$field => 'other-rural', 'custom_community' => mb_substr($typed, 0, 150)];
                $messages['custom_community'] = $previous;
            }
        }
        $site = $request->attributes->get('site');
        if ($public && $site?->isNetwork()) {
            $query['location'] = '';
        } elseif ($site?->isNetwork() && $request->query->has('browse')) {
            // Carry a real temporary browsing choice (including explicitly
            // all Manitoba), never a raw invalid location or an arbitrary URL.
            unset($query['browse']);
            $browse = $request->query('browse');
            if ($browse === null || $browse === '' || (is_string($browse) && LocationScope::forBrowsing($site, $browse))) {
                $query += LocationScope::detailParams();
            }
        }
        if ($returnContext && $site?->isNetwork() && $request->is('account/properties/new') && $request->query->has('location')) {
            $location = $request->query('location');
            if ($location === null || $location === '' || (is_string($location) && LocationScope::forBrowsing($site, $location))) {
                unset($query['browse']);
                $query += LocationScope::detailParams();
            }
        }
        if ($request->is('marketplace')) {
            $query['view'] = 'all';
        }
        $destination = $path.($query === [] ? '' : '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        if ($destination === $request->getRequestUri()) {
            return null;
        }

        return redirect($destination)->withErrors($messages)->withInput($old)
            ->header('Cache-Control', 'private, no-store');
    }
}
