<?php

namespace App\Http\Controllers;

use App\Support\AccountReturn;
use App\Support\PrivateMail;
use Illuminate\Http\Request;

class AccountVerificationController extends Controller
{
    public function show(Request $request)
    {
        if ($request->attributes->get('site')->isNetwork()) {
            return redirect('/email/verify');
        }
        if ($request->user()->hasVerifiedEmail()) {
            return redirect(AccountReturn::fromUrl($request, $request->session()->pull('url.intended')) ?? '/account/listings');
        }

        return response()->view('auth.form', [
            'mode' => 'verify',
            'verificationAction' => '/account/verify-email/resend',
            'verificationCheck' => '/account/verify-email',
            'localVerification' => true,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function resend(Request $request)
    {
        abort_if($request->attributes->get('site')->isNetwork(), 404);
        $member = $request->user();
        if ($member->hasVerifiedEmail()) {
            return redirect('/account/verify-email', 303);
        }

        if (! config('network.prelaunch') || PrivateMail::identity($member)) {
            $member->sendEmailVerificationNotification();
        }

        return redirect('/account/verify-email', 303)->with('status', 'If verification email is available for your account, a new link has been sent.');
    }
}
