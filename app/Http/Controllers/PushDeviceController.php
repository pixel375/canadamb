<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\Audit;
use App\Support\OneSignalActivity;
use App\Support\PushDelivery;
use App\Support\PushDevices;
use App\Support\VapidPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PushDeviceController extends Controller
{
    public function store(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless(PushDevices::available($site) && ! config('onesignal.member_delivery'), 404);
        abort_unless($request->isJson() && $request->expectsJson(), 415);
        $data = $request->validate([
            'endpoint' => 'required|string|max:2048',
            'keys' => 'required|array:p256dh,auth',
            'keys.p256dh' => 'required|string|size:87',
            'keys.auth' => 'required|string|size:22',
        ]);
        if (! PushDevices::endpointValid($data['endpoint']) || ! PushDevices::keyValid($data['keys']['p256dh'], 65, true)
            || ! PushDevices::keyValid($data['keys']['auth'], 16)) {
            throw ValidationException::withMessages(['subscription' => 'This browser subscription is not supported.']);
        }
        $hash = hash('sha256', $data['endpoint']);
        $member = $request->user()->id;
        $sessionVersion = (int) $request->user()->session_version;
        DB::transaction(function () use ($site, $data, $hash, $member, $sessionVersion) {
            $user = User::lockForUpdate()->findOrFail($member);
            abort_unless((int) $user->session_version === $sessionVersion && $user->hasVerifiedEmail() && ! AccountRestrictions::blocked($member), 409, 'Your session changed. Sign in again.');
            $existing = DB::table('push_devices')->where('endpoint_hash', $hash)->lockForUpdate()->first();
            if ($existing && ((int) $existing->user_id !== $member || (int) $existing->site_id !== $site->id)) {
                abort(409, 'Remove the existing browser subscription before registering another account.');
            }
            if (! $existing && DB::table('push_devices')->where('user_id', $member)->count() >= 10) {
                abort(422, 'Remove an existing device before registering another.');
            }
            $values = ['subscription' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)), 'updated_at' => now()];
            if ($existing) {
                DB::table('push_devices')->where('id', $existing->id)->update($values);
            } else {
                $inserted = DB::table('push_devices')->insertOrIgnore($values + ['user_id' => $member, 'site_id' => $site->id, 'endpoint_hash' => $hash, 'created_at' => now()]);
                abort_unless($inserted === 1, 409, 'Device registration changed. Reload and try again.');
                Audit::record('push.device-registered', $member, $site->id);
            }
        }, attempts: 3);

        return response()->json(['registered' => true])->header('Cache-Control', 'private, no-store');
    }

    public function testDelivery(Request $request, int $device, VapidPush $transport)
    {
        $site = $request->attributes->get('site');
        abort_unless($request->user()->role === 'super_admin' && PushDelivery::privateTestAvailable($site), 404);
        $key = VapidPush::signingKey();
        abort_unless($key, 503);
        $member = $request->user()->id;
        $sessionVersion = (int) $request->user()->session_version;
        $accepted = DB::transaction(function () use ($member, $sessionVersion, $device, $site, $transport, $key) {
            $user = User::lockForUpdate()->findOrFail($member);
            abort_unless($user->role === 'super_admin' && $user->hasVerifiedEmail()
                && (int) $user->session_version === $sessionVersion && ! AccountRestrictions::blocked($member), 403);
            $row = DB::table('push_devices')->where('id', $device)->where('user_id', $member)
                ->where('site_id', $site->id)->where('endpoint_hash', 'not like', OneSignalActivity::PREFIX.'%')->lockForUpdate()->first();
            abort_unless($row, 404);
            try {
                $subscription = json_decode(Crypt::decryptString($row->subscription), true, flags: JSON_THROW_ON_ERROR);
                $endpoint = $subscription['endpoint'] ?? null;
            } catch (\Throwable) {
                abort(409, 'Register the device again.');
            }
            abort_unless(is_string($endpoint) && PushDevices::endpointValid($endpoint)
                && hash_equals($row->endpoint_hash, hash('sha256', $endpoint)), 409);
            $status = $transport->send($endpoint, $key);

            return $status >= 200 && $status < 300;
        });

        return redirect('/account/notifications')->with('status', $accepted
            ? 'Test accepted by the push provider. Confirm the notification on your device.'
            : 'Test delivery was not confirmed. Check the device before trying again.');
    }

    public function destroy(Request $request, int $device)
    {
        abort_unless(PushDevices::enabled(), 404);
        $member = $request->user()->id;
        $site = $request->attributes->get('site');
        DB::transaction(function () use ($device, $member, $site) {
            User::lockForUpdate()->findOrFail($member);
            $deleted = DB::table('push_devices')->where('id', $device)->where('user_id', $member)->delete();
            abort_unless($deleted, 404);
            Audit::record('push.device-removed', $member, $site->id);
        });

        return redirect('/account/notifications')->with('status', 'Device registration removed from your account.');
    }

    public function unsubscribe(Request $request)
    {
        abort_unless(PushDevices::enabled(), 404);
        abort_unless($request->isJson() && $request->expectsJson(), 415);
        $data = $request->validate(['endpoint' => 'required|string|max:2048']);
        $member = $request->user()->id;
        $site = $request->attributes->get('site');
        DB::transaction(function () use ($data, $member, $site) {
            $deleted = DB::table('push_devices')->where('user_id', $member)->where('site_id', $site->id)
                ->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();
            if ($deleted) {
                Audit::record('push.device-removed', $member, $site->id);
            }
        });

        return response()->json(['removed' => true])->header('Cache-Control', 'private, no-store');
    }
}
