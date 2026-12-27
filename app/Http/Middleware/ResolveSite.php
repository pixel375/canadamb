<?php

namespace App\Http\Middleware;

use App\Models\Domain;
use App\Support\SignupLocations;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveSite
{
    public function handle(Request $request, Closure $next): Response
    {
        $domain = Domain::with('site.location')->where('host', $request->getHost())->first();
        abort_unless($domain, 404);
        $site = $domain->site;
        abort_if($site->status === 'maintenance', 503, 'This community is temporarily offline.');
        abort_unless($site->status === 'active', 404);

        $localOwnerTurnstileTest = $request->is('admin/settings/turnstile/test')
            && in_array($request->method(), ['GET', 'HEAD', 'POST'], true);
        if (! $localOwnerTurnstileTest && ($request->is('admin', 'admin/*', 'oauth/*', 'forgot-password', 'reset-password', 'reset-password/*', 'email/verify', 'email/verify/*', 'email/verification-notification', 'user/*', 'two-factor-challenge') || ($request->is('login') && $request->isMethod('POST')))) {
            abort_unless($site->isNetwork(), 404);
        }

        if ($request->is('register')) {
            abort_if(config('network.signup_locations') && ! SignupLocations::enabled(), 503);
            abort_unless($site->isNetwork() || SignupLocations::enabled(), 404);
        }

        $site->setRelation('domain', $domain);
        $request->attributes->set('site', $site);

        return $next($request);
    }
}
