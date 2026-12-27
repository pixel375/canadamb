<?php

namespace App\Http\Middleware;

use App\Support\NewsAutomationSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthorizeNewsAutomation
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->isSecure() && $request->attributes->get('site')?->isNetwork(), 404);
        $token = NewsAutomationSettings::token();
        abort_unless($token !== null
            && preg_match('/\ABearer ([A-Za-z0-9._~-]{32,256})\z/i', (string) $request->header('Authorization'), $matches)
            && hash_equals($token, $matches[1]), 401);

        if (! $request->isMethodSafe()) {
            abort_unless($request->isJson(), 415, 'Send a JSON request body.');
            abort_if(strlen($request->getContent()) > 32768, 413, 'The request body is too large.');
        }
        abort_if($request->query->count() > 0, 400, 'This endpoint accepts parameters in the JSON body.');

        return $next($request);
    }
}
