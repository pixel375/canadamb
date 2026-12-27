<?php

namespace App\Http\Middleware;

use App\Http\Responses\PasswordResetRequested;
use App\Support\IdentityMail;
use App\Support\NetworkSettings;
use App\Support\PrivateMail;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

class ProtectIdentityRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('register') && ! app(NetworkSettings::class)->registrationAllowed()) {
            abort_if(IdentityMail::publicRegistrationPaused(), 503, 'Account creation is temporarily unavailable.');
            abort(404);
        }

        $email = $request->is('email/*') ? $request->user()?->email : $request->input('email');
        $privateIdentity = is_string($email) && PrivateMail::allowed('identity', $email);
        if (config('network.prelaunch') && ! $privateIdentity && $request->is('reset-password', 'reset-password/*', 'email/verification-notification')) {
            return redirect($request->is('email/*') ? '/email/verify' : '/forgot-password');
        }

        if ($request->isMethod('POST') && $request->is('email/verification-notification', 'account/verify-email/resend')) {
            $response = $next($request);
            if (IdentityMail::verificationUnavailable($request)) {
                if ($request->wantsJson()) {
                    return response()->json(['message' => IdentityMail::VERIFICATION_UNAVAILABLE], 503);
                }
                $request->session()->flash('status', IdentityMail::VERIFICATION_UNAVAILABLE);
            }

            return $response;
        }

        if (! $request->isMethod('POST') || ! $request->is('register', 'login', 'forgot-password', 'reset-password')) {
            return $next($request);
        }

        return app(ThrottleRequests::class)->handle($request, function (Request $request) use ($next, $privateIdentity) {
            if (config('network.prelaunch') && $request->is('forgot-password') && ! $privateIdentity) {
                return PrivateMail::ready('identity')
                    ? app(PasswordResetRequested::class)->toResponse($request)
                    : redirect('/forgot-password');
            }
            if (! config('network.prelaunch') && $request->is('forgot-password') && ! IdentityMail::publicUsable()) {
                return $request->wantsJson()
                    ? response()->json(['message' => IdentityMail::RECOVERY_UNAVAILABLE], 503)
                    : redirect('/forgot-password')->with('status', IdentityMail::RECOVERY_UNAVAILABLE);
            }
            // Fortify normalizes the email before the registration action validates it.
            $request->validate(['email' => 'sometimes|required|string|max:254']);
            if ($request->is('login')) {
                $request->mergeIfMissing(['remember' => true]);
                $request->validate([
                    'remember' => 'boolean',
                    'password' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                        if (is_string($value) && (strlen($value) > 72 || str_contains($value, "\0"))) {
                            $fail('Enter a valid password.');
                        }
                    }],
                ]);
            }
            if ($request->is('reset-password')) {
                $request->validate(['token' => 'required|string|max:255']);
            }

            $response = $request->is('reset-password')
                ? $next($request)
                : app(VerifyTurnstile::class)->handle($request, $next, $request->path());
            if ($request->is('register') && IdentityMail::verificationUnavailable($request) && ! $request->wantsJson()) {
                $request->session()->flash('status', IdentityMail::VERIFICATION_UNAVAILABLE);
            }

            return $response;
        }, 'identity-requests');
    }
}
