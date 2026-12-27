<?php

use App\Http\Middleware\ApplyPreferredCommunity;
use App\Http\Middleware\DocumentSession;
use App\Http\Middleware\EnforceSessionVersion;
use App\Http\Middleware\ProtectIdentityRequests;
use App\Http\Middleware\RequireVerifiedEmail;
use App\Http\Middleware\ResolveSite;
use App\Http\Middleware\RestrictPrelaunch;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Identity;
use App\Support\SearchRecovery;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([RestrictPrelaunch::class, ResolveSite::class, SecurityHeaders::class]);
        $middleware->web(append: [EnforceSessionVersion::class, ProtectIdentityRequests::class, ApplyPreferredCommunity::class], replace: [StartSession::class => DocumentSession::class]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnforceSessionVersion::class);
        $middleware->alias(['verified' => RequireVerifiedEmail::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->attributes->get('site')?->isNetwork() ? '/login' : '/auth/start');
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('login') && $request->attributes->get('site')?->isNetwork()
            ? Identity::takeCentralAuthorization($request) ?? '/'
            : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Recovery and preview credentials must never be copied into old form input.
        $exceptions->dontFlash(['weather_api_key', 'contact_confirmation', 'token', 'preview_password',
            'access_token', 'refresh_token', 'client_secret', 'code_verifier', 'endpoint', 'keys', 'onesignal_identity_key', 'onesignal_api_key', 'current_password', 'subscription', 'cf-turnstile-response']);
        $exceptions->render(function (AuthenticationException $error, Request $request) {
            if ($request->routeIs('passport.authorizations.authorize') && ! $request->expectsJson()
                && ($ticket = Identity::rememberCentralAuthorization($request))) {
                return redirect('/login?continuation='.$ticket);
            }
        });
        $exceptions->render(fn (ValidationException $error, Request $request) => SearchRecovery::render($error, $request));
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
