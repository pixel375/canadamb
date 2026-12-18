<?php

namespace App\Http\Controllers;

use App\Support\AccountReturn;
use App\Support\LaunchTerms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LaunchTermsController extends Controller
{
    public function show(Request $request): View
    {
        return view('account.terms', [
            'accepted' => LaunchTerms::accepted($request->user()->id),
            'returnTo' => AccountReturn::target($request, $request->query->all()['continue'] ?? null),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'terms_accepted' => ['accepted'],
            'terms_version' => ['required', 'string', Rule::in([LaunchTerms::VERSION])],
        ], [
            'terms_accepted.accepted' => 'Confirm you are 18 or older and agree to the Terms of Service.',
            'terms_version.in' => 'The terms have changed. Review the current terms and try again.',
        ]);

        LaunchTerms::acceptExisting($request->user()->id, $request->attributes->get('site')?->id);

        $target = AccountReturn::target($request, $request->input('continue'));

        return redirect($target ?? '/account/settings', 303)->with('status', 'Terms of Service accepted. You can now post.');
    }
}
