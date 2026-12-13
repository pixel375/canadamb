<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\OneSignalActivity;
use App\Support\OneSignalCredentials;
use App\Support\OneSignalIdentity;
use App\Support\OneSignalPilot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OneSignalSubscriptionController extends Controller
{
    private const GRANT = 'onesignal_member_consent';

    private function identity(Request $request, User $user): array
    {
        $site = $request->attributes->get('site');
        abort_unless($request->isSecure() && OneSignalActivity::eligible($site, $user)
            && $site->domain?->host === $request->getHost(), 404);
        $identity = OneSignalIdentity::memberToken($request->getHost(), $user);
        abort_unless($identity, 503);

        return $identity;
    }

    public function start(Request $request)
    {
        $request->validate(['consent' => 'accepted']);
        $identity = $this->identity($request, $request->user());
        $request->session()->put(self::GRANT, [
            'host' => $request->getHost(), 'member' => $request->user()->id,
            'session_version' => (int) $request->user()->session_version,
            'credentials' => OneSignalCredentials::status()['version'],
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return response()->json($identity)->header('Cache-Control', 'private, no-store');
    }

    public function enroll(Request $request, OneSignalActivity $activity, OneSignalPilot $transport)
    {
        $data = $request->validate(['subscription' => 'required|string|uuid', 'consent' => 'accepted']);
        DB::transaction(function () use ($request, $activity, $transport, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $identity = $this->identity($request, $user);
            $grant = $request->session()->get(self::GRANT, []);
            abort_unless(($grant['host'] ?? null) === $request->getHost()
                && ($grant['member'] ?? null) === $user->id
                && ($grant['session_version'] ?? null) === (int) $user->session_version
                && ($grant['expires'] ?? 0) >= now()->timestamp
                && ($grant['credentials'] ?? null) === OneSignalCredentials::status()['version'], 409);
            abort_unless($transport->subscription($identity, $data['subscription']) === true, 409, 'Device subscription not confirmed.');
            abort_unless($grant['credentials'] === OneSignalCredentials::status()['version'], 409);
            $activity->enroll($user, $request->attributes->get('site'), $identity, $data['subscription'], ['messages' => true, 'activity' => true]);
        });
        $request->session()->forget(self::GRANT);

        return response()->json(['subscribed' => true])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, OneSignalPilot $transport)
    {
        $data = $request->validate(['subscription' => 'required|string|uuid']);
        $identity = $this->identity($request, $request->user());
        $registered = OneSignalActivity::registered($request->user(), $request->attributes->get('site'), $data['subscription']);
        $subscribed = $registered ? $transport->subscription($identity, $data['subscription']) : false;
        if ($registered && $subscribed === false) {
            app(OneSignalActivity::class)->revoke($request->user(), $request->attributes->get('site'), $data['subscription']);
        }

        return response()->json(['subscribed' => $subscribed])->header('Cache-Control', 'private, no-store');
    }

    public function revoke(Request $request, OneSignalActivity $activity)
    {
        $data = $request->validate(['subscription' => 'required|string|uuid']);
        abort_unless($request->isSecure(), 404);
        $activity->revoke($request->user(), $request->attributes->get('site'), $data['subscription']);
        $request->session()->forget(self::GRANT);

        return response()->json(['subscribed' => false])->header('Cache-Control', 'private, no-store');
    }
}
