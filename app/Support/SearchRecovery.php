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
            && $request->is('login', 'register', 'forgot-password', 'reset-password')) {
            return self::identity($error, $request);
        }

        if ($request->isMethod('POST') && ! $request->expectsJson() && $request->hasSession()
            && preg_match('~^account/messages/[1-9][0-9]*$~D', $request->path())) {
            $old = array_filter($request->only('body', 'submission'), fn ($value) => is_string($value) && strlen($value) <= 8000);

            return redirect(LocationScope::detailUrl('/'.$request->path()))->withErrors($error->errors())->withInput($old)
                ->header('Cache-Control', 'private, no-store');
        }
        if (! $request->isMethodSafe() && ! $request->expectsJson() && $request->hasSession()
            && ($error->redirectTo === null || $error->redirectTo === url()->previous())) {
            self::keepEditor($error, $request);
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

    private static function keepEditor(ValidationException $error, Request $request): void
    {
        $path = '/'.$request->path();
        $destination = null;
        $alternate = null;
        $query = [];
        if ($request->isMethod('POST')) {
            $destination = match ($path) {
                '/marketplace' => '/marketplace/new',
                '/account/properties' => '/account/properties/new',
                '/account/businesses' => '/account/businesses/new',
                '/community' => '/community/new',
                '/events' => app(Community::class)->enabled($request->attributes->get('site'), 'community') ? '/community/new' : '/events/new',
                default => null,
            };
            $alternate = match ($path) {
                '/marketplace' => '~^/account/listings/[1-9][0-9]*/duplicate$~D',
                '/account/properties' => '~^/account/properties/[1-9][0-9]*/duplicate$~D',
                default => null,
            };
            if ($path === '/events' && $destination === '/community/new') {
                $query = ['type' => 'event'];
            }
            if (preg_match('~^(/account/businesses/[1-9][0-9]*)/jobs$~D', $path, $business)) {
                $destination = $path;
                $alternate = '~^'.$business[1].'/jobs/[1-9][0-9]*/duplicate$~D';
            } elseif (preg_match('~^(/businesses/[a-zA-Z0-9-]+)/claim$~D', $path, $business)) {
                $destination = $business[1];
            } elseif (preg_match('~^/businesses/[a-zA-Z0-9-]+/dispute$~D', $path)) {
                $destination = $path;
            }
        }
        if ($request->isMethod('PUT')) {
            if (preg_match('~^/account/(?:listings|properties|discussions|replies|events)/[1-9][0-9]*$|^/account/businesses/[1-9][0-9]*/jobs/[1-9][0-9]*$~D', $path)) {
                $destination = $path.'/edit';
            } elseif (preg_match('~^(/account/businesses/[1-9][0-9]*/updates)/[1-9][0-9]*$~D', $path, $business)) {
                $destination = $business[1];
            } elseif (preg_match('~^/account/businesses/[1-9][0-9]*$~D', $path)) {
                $destination = $path;
            }
        }
        if (preg_match('~^(/account/settings|/admin/(?:settings|theme|publication-policy))(?:/[a-z-]+){0,2}$~D', $path, $panel)) {
            $destination = $panel[1];
        } elseif (preg_match('~^(/account/businesses/[1-9][0-9]*/updates)$~D', $path)) {
            $destination = $path;
        } elseif ($request->boolean('return_to_inbox') && $request->user()?->can('manage-network') && $request->is('admin/*')) {
            $destination = '/admin';
        }
        if ($destination === null) {
            return;
        }

        // A previous page can keep its filters only if it is an editor for
        // this operation on the current portal. Headers and session history
        // can be absent or refer to another open tab.
        $site = $request->attributes->get('site');
        foreach ([$request->headers->get('referer'), $request->session()->previousUrl()] as $url) {
            $previous = NetworkUrl::pathOn($site, $url);
            $previousPath = $previous === null ? null : parse_url($previous, PHP_URL_PATH);
            if ($previousPath && ($previousPath === $destination || ($alternate && preg_match($alternate, $previousPath)))) {
                if ($query !== [] && $previousPath === '/community/new') {
                    parse_str((string) parse_url($previous, PHP_URL_QUERY), $previousQuery);
                    $previous = LocationScope::detailUrl($previousPath, $query + $previousQuery);
                }
                $error->redirectTo($previous);

                return;
            }
        }

        $error->redirectTo(LocationScope::detailUrl($destination, $query));
    }

    private static function identity(ValidationException $error, Request $request): RedirectResponse
    {
        $path = '/'.$request->path();
        $email = $request->input('email');
        $old = is_string($email) && strlen($email) <= 254 ? ['email' => $email] : [];
        $query = [];
        if ($request->is('login', 'register')) {
            $query = array_filter([
                'continuation' => Identity::centralAuthorizationTicket($request),
                'return' => AccountReturn::target($request, $request->input('return')),
            ]);
        }
        if ($request->is('login')) {
            $old['remember'] = $request->boolean('remember', true) ? '1' : '0';
        } elseif ($request->is('register')) {
            foreach ($request->only('name', 'location_id', 'custom_community', 'location_public') as $field => $value) {
                if (is_scalar($value) && strlen((string) $value) <= 254) {
                    $old[$field] = $value;
                }
            }
            if ($community = Identity::registrationCommunity($request->input('community'))) {
                $query['community'] = $community->id;
            }
        } elseif ($request->is('reset-password')) {
            $token = $request->input('token');
            $path = '/forgot-password';
            if (is_string($token) && preg_match('/^[a-zA-Z0-9_-]{1,255}$/D', $token)) {
                $path = '/reset-password/'.$token;
                $query = $old;
            }
        }
        $destination = $path.($query === [] ? '' : '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));

        return redirect($destination)->withErrors($error->errors(), $error->errorBag)->withInput($old)
            ->header('Cache-Control', 'private, no-store');
    }
}
