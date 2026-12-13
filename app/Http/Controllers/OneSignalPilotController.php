<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\OneSignalActivity;
use App\Support\OneSignalCredentials;
use App\Support\OneSignalIdentity;
use App\Support\OneSignalPilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OneSignalPilotController extends Controller
{
    private const GRANT = 'onesignal_owner_test';

    private function identity(Request $request, ?User $user = null): array
    {
        abort_unless($request->isSecure() && $request->user(), 404);
        $identity = OneSignalIdentity::ownerToken($request->getHost(), $user ?? $request->user(), manualTest: true);
        abort_unless($identity, 404);

        return $identity;
    }

    public function index(Request $request)
    {
        $this->identity($request);

        return response()->view('account.onesignal-test')->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $request)
    {
        $identity = $this->identity($request);
        $request->validate(['consent' => 'accepted', 'verification_enabled' => 'accepted']);
        $state = OneSignalCredentials::status();
        abort_unless($state['available'] && ($state['configured'][$request->getHost()] ?? false), 409);
        $request->session()->put(self::GRANT, [
            'host' => $request->getHost(), 'member' => $request->user()->id,
            'session_version' => (int) $request->user()->session_version,
            'version' => $state['version'], 'attempt' => (string) Str::uuid(),
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return response()->json($identity)->header('Cache-Control', 'private, no-store');
    }

    private function grant(Request $request, User $user): array
    {
        $grant = $request->session()->get(self::GRANT);
        $state = OneSignalCredentials::status();
        abort_unless(is_array($grant) && $grant['host'] === $request->getHost()
            && $grant['member'] === $user->id && $grant['session_version'] === (int) $user->session_version
            && $grant['expires'] >= now()->timestamp && $state['available']
            && $grant['version'] === $state['version'], 409, 'Start a fresh private test.');

        return $grant;
    }

    public function send(Request $request, OneSignalPilot $pilot)
    {
        $this->identity($request);
        $data = $request->validate(['subscription' => 'required|string|uuid', 'confirm_send' => 'accepted']);
        $accepted = DB::transaction(function () use ($request, $pilot, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $identity = $this->identity($request, $user);
            $grant = $this->grant($request, $user);
            abort_unless($pilot->subscription($identity, $data['subscription']) === true, 409, 'Subscription not verified. Check permission and identity verification.');
            // One send attempt per explicit grant, even after a lost response.
            abort_unless(Cache::add('onesignal-owner-test:'.$grant['attempt'], true, now()->addMinutes(15)), 409, 'This test was already attempted.');
            abort_unless($this->grant($request, $user) === $grant, 409);

            return $pilot->send($request->getHost(), $identity, $data['subscription'], $grant['attempt']);
        });

        return response()->json(['accepted' => $accepted])->header('Cache-Control', 'private, no-store');
    }

    public function enroll(Request $request, OneSignalPilot $pilot, OneSignalActivity $activity)
    {
        $this->identity($request);
        $site = $request->attributes->get('site');
        abort_unless(! OneSignalActivity::memberEnabled() && OneSignalActivity::available($site), 404);
        $data = $request->validate(['subscription' => 'required|string|uuid', 'confirm_activity' => 'accepted',
            'messages' => 'required|boolean', 'activity' => 'required|boolean']);
        abort_unless($data['messages'] || $data['activity'], 422);
        DB::transaction(function () use ($request, $site, $pilot, $activity, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $identity = $this->identity($request, $user);
            $this->grant($request, $user);
            abort_unless($pilot->subscription($identity, $data['subscription']) === true, 409);
            $this->grant($request, $user);
            $activity->enroll($user, $site, $identity, $data['subscription'],
                ['messages' => (bool) $data['messages'], 'activity' => (bool) $data['activity']]);
        });

        return response()->json(['registered' => true])->header('Cache-Control', 'private, no-store');
    }

    public function revoke(Request $request, OneSignalActivity $activity)
    {
        $data = $request->validate(['subscription' => 'required|string|uuid']);
        $activity->revoke($request->user(), $request->attributes->get('site'), $data['subscription']);

        return response()->json(['removed' => true])->header('Cache-Control', 'private, no-store');
    }

    public function stop(Request $request, OneSignalPilot $pilot)
    {
        $identity = $this->identity($request);
        $data = $request->validate(['subscription' => 'nullable|string|uuid']);
        $this->grant($request, $request->user());
        if (isset($data['subscription'])) {
            app(OneSignalActivity::class)->revoke($request->user(), $request->attributes->get('site'), $data['subscription']);
        }
        $request->session()->forget(self::GRANT);
        $disabled = isset($data['subscription']) && $pilot->subscription($identity, $data['subscription']) === false;

        return response()->json(['disabled' => $disabled])->header('Cache-Control', 'private, no-store');
    }
}
