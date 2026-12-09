<?php

namespace App\Http\Middleware;

use App\Support\LaunchTerms;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireLaunchTerms
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && LaunchTerms::accepted($request->user()->id)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Agree to the current Terms of Service before posting.', 'agreement' => '/account/terms'], 403);
        }

        return redirect('/account/terms', 303);
    }
}
