<?php

namespace App\Http\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;

class PasswordResetFailed implements FailedPasswordResetResponse
{
    public function toResponse($request)
    {
        $message = 'The reset link is invalid or has expired. Request a new link.';
        if (! $request->wantsJson()) {
            return redirect('/forgot-password')->withErrors(['email' => $message]);
        }

        throw ValidationException::withMessages(['email' => $message]);
    }
}
