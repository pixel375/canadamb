<?php

namespace App\Http\Middleware;

use App\Support\AccountReturn;
use App\Support\LaunchTerms;
use App\Support\PropertyPublishing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireLaunchTerms
{
    public function handle(Request $request, Closure $next, ?string $surface = null): Response
    {
        if ($surface === 'property-publishing' || $surface === 'property-renewal') {
            $site = $request->attributes->get('site');
            abort_unless($surface === 'property-renewal'
                ? PropertyPublishing::revisionEnabled($site) : PropertyPublishing::enabled($site), 404);
        }

        if ($request->user() && LaunchTerms::accepted($request->user()->id)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Agree to the current Terms of Service before posting.', 'agreement' => '/account/terms'], 403);
        }

        $previous = AccountReturn::fromUrl($request, $request->session()->previousUrl());

        return redirect(AccountReturn::terms($request, $previous), 303)->with('status', 'Your submission was not saved. Agree to the terms before trying again.');
    }
}
