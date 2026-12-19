<?php

namespace App\Http\Responses;

use App\Support\AccountReturn;
use App\Support\Identity;
use App\Support\NetworkUrl;
use App\Support\SignupLocations;
use Laravel\Fortify\Http\Responses\RegisterResponse;

class RegistrationResponse extends RegisterResponse
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return parent::toResponse($request);
        }

        $site = $request->attributes->get('site');
        $session = $request->session();
        $target = AccountReturn::target($request, $request->input('return'));
        if (! $site->isNetwork()) {
            if ($target !== null) {
                $session->put('url.intended', NetworkUrl::to($site, $target));
            }

            return redirect('/account/verify-email')->header('Cache-Control', 'private, no-store');
        }

        $central = NetworkUrl::main();
        if ($destination = Identity::takeCentralAuthorization($request)) {
            $session->put('url.intended', $destination);
        } elseif ($target !== null) {
            $session->put('url.intended', NetworkUrl::to($site, $target));
        }
        $intended = NetworkUrl::pathOn($central, $session->get('url.intended'));
        $community = SignupLocations::enabled() ? null : Identity::registrationCommunity($request->input('community'));
        if ($intended === null) {
            $session->forget('url.intended');
        }
        if ($community && ! str_starts_with($intended ?? '', '/oauth/authorize?')) {
            $session->put('url.intended', NetworkUrl::to($community, '/auth/start'));
        }

        // Send new members straight to the verification screen, including
        // when SMTP was temporarily unavailable after the account was created.
        return redirect('/email/verify')->header('Cache-Control', 'private, no-store');
    }
}
