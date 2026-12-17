<?php

namespace App\Http\Controllers;

use App\Support\AccountRestrictions;
use App\Support\AgentProfiles;
use App\Support\LocationScope;
use Illuminate\Http\Request;

final class AgentProfileController extends Controller
{
    public function show(Request $request)
    {
        $this->guard($request);

        return response()->view('account.agent-profile', [
            'profile' => AgentProfiles::record($request->user()->id),
            'card' => AgentProfiles::approvedCard($request->user()->id),
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request)
    {
        $this->guard($request);
        $version = $request->validate(['version' => 'nullable|string|size:64'])['version'] ?? null;
        AgentProfiles::submit($request->user(), $request->all(), $version);

        return redirect(LocationScope::detailUrl('/account/agent-profile'))->with('status', 'Agent application submitted.');
    }

    public function withdraw(Request $request)
    {
        $this->guard($request);
        AgentProfiles::withdraw($request->user(), $request->validate(['version' => 'required|string|size:64'])['version']);

        return redirect(LocationScope::detailUrl('/account/agent-profile'))->with('status', 'Agent profile withdrawn.');
    }

    private function guard(Request $request): void
    {
        abort_unless(AgentProfiles::enabled() && config('network.property_drafts'), 404);
        abort_if(AccountRestrictions::blocked($request->user()->id), 403);
    }
}
