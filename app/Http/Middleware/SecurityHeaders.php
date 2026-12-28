<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($request->is('admin', 'admin/*', 'api', 'api/*', 'auth', 'auth/*', 'oauth', 'oauth/*', 'login', 'logout', 'register', 'forgot-password', 'reset-password', 'reset-password/*', 'email/*', 'account', 'account/*', 'policies')) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }
        if (! app()->isLocal() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        // Dynamic HTML is always network-only, including logged-out pages.
        // This also prevents a previously viewed page being replayed by HTTP cache
        // when the installed app is offline. Immutable Vite assets remain cacheable.
        if (str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        // Personal profiles remain browsable but are not search-engine landing pages.
        // Filtered discovery variants receive an HTTP directive as well as HTML metadata.
        $filteredDiscovery = $request->is('/', 'marketplace', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'news', 'real-estate', 'communities', 'faq', 'about', 'contact', 'safety', 'privacy-overview', 'photo-credits')
            && ($request->query->count() > 0 || $request->attributes->get('ignored_public_location_filter', false));
        if ($filteredDiscovery || $request->is('users/*', 'move-to-manitoba/discussions')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
        if (config('network.staging') || ! config('network.public_indexing_enabled') || $request->is('admin', 'admin/*', 'api', 'api/*', 'auth', 'auth/*', 'oauth', 'oauth/*', 'account', 'account/*', 'policies', 'login', 'logout', 'register', 'forgot-password', 'reset-password', 'reset-password/*', 'email/*') || $request->user()) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
