<?php

namespace App\Http\Middleware;

use App\Support\CommunitySuggestions;
use App\Support\CustomCommunities;
use App\Support\LocationScope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ApplyPreferredCommunity
{
    public function handle(Request $request, Closure $next): Response
    {
        $site = $request->attributes->get('site');
        if ($request->isMethod('GET') && ! $request->expectsJson()
            && $request->is('/', 'marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'events/calendar', 'news')) {
            $page = $request->query('page');
            if ($page !== null && $page !== '' && (! is_string($page) || ! preg_match('/^[1-9][0-9]{0,6}$/D', $page))) {
                throw ValidationException::withMessages(['page' => 'Choose a valid results page.']);
            }
        }
        // Dedicated portals have a fixed geographic scope. Ignore foreign,
        // stale or malformed public location filters before validation.
        if ($site && ! $site->isNetwork() && $request->isMethod('GET')
            && $request->is('/', 'marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'events/calendar', 'news')) {
            if ($request->query->has('location')) {
                $request->attributes->set('ignored_public_location_filter', true);
                $request->query->remove('location');
                $request->query->remove('custom_community');
            }

            return $next($request);
        }

        if ($site?->isNetwork() && $request->isMethod('GET')) {
            $field = $request->is('admin/members') ? 'signup_location' : 'location';
            if ($request->is('admin/*', 'account/listings', 'account/events', 'account/properties')
                && $request->query($field) === 'other-rural') {
                abort_unless(CommunitySuggestions::enabled(), 404);
                abort_unless($request->user() && (! $request->is('admin/*') || in_array($request->user()->role, ['network_admin', 'super_admin'], true)), 403);
                $place = CustomCommunities::lookup($request->query('custom_community'));
                if (! $place) {
                    throw ValidationException::withMessages(['custom_community' => 'No matching community. Enter the full name or choose a listed community.']);
                }
                $query = $request->query->all();
                unset($query['custom_community']);
                $query[$field] = $place->id;

                return redirect('/'.ltrim($request->path(), '/').'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986))
                    ->header('Cache-Control', 'private, no-store');
            }
        }

        if ($site?->isNetwork() && $request->isMethod('GET')
            && $request->is('/', 'marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'events/calendar', 'news')
            && $request->query('location') === 'other-rural') {
            abort_unless(CommunitySuggestions::enabled(), 404);
            $place = CustomCommunities::lookup($request->query('custom_community'));
            if (! $place) {
                throw ValidationException::withMessages(['custom_community' => 'No matching community. Enter the full name or choose a listed community.']);
            }
            $query = $request->query->all();
            unset($query['custom_community']);
            $query['location'] = $request->is('jobs') ? LocationScope::jobValue($place) : $place->slug;

            return redirect('/'.ltrim($request->path(), '/').'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986))
                ->header('Cache-Control', 'private, no-store');
        }

        if ($site?->isNetwork() && $request->isMethod('GET')
            && $request->is('/', 'marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'news')
            && ! $request->query->has('location')
            && ($place = LocationScope::preferred($site, $request->cookie(LocationScope::PREFERENCE_COOKIE)))) {
            $query = $request->query->all();
            $query['location'] = $request->is('jobs') ? LocationScope::jobValue($place) : $place->slug;

            return redirect('/'.ltrim($request->path(), '/').'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986))
                ->header('Cache-Control', 'private, no-store');
        }

        return $next($request);
    }
}
