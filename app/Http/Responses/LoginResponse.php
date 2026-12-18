<?php

namespace App\Http\Responses;

use App\Support\AccountReturn;
use App\Support\Identity;
use Laravel\Fortify\Http\Responses\LoginResponse as FortifyLoginResponse;

class LoginResponse extends FortifyLoginResponse
{
    public function toResponse($request)
    {
        if (! $request->wantsJson() && ($destination = Identity::takeCentralAuthorization($request))) {
            return redirect()->away($destination);
        }

        if (! $request->wantsJson() && ($target = AccountReturn::target($request, $request->input('return')))) {
            $request->session()->forget('url.intended');

            return redirect($target);
        }

        return parent::toResponse($request);
    }
}
