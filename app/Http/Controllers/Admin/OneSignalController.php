<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ActivePortals;
use App\Support\OneSignalCredentials;
use App\Support\OneSignalIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Throwable;

final class OneSignalController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless($request->isSecure() && $request->getHost() === 'canadamb.ca'
            && ! config('network.staging') && ! config('onesignal.private_pilot')
            && (! config('network.prelaunch') || (! config('network.public_registration_enabled') && ! config('network.public_indexing_enabled')))
            && $request->user()?->role === 'super_admin', 404);
    }

    public function index(Request $request)
    {
        $this->guard($request);

        return response()->view('admin.onesignal', [
            'state' => OneSignalCredentials::status(),
            'apps' => OneSignalIdentity::apps(),
            'portals' => ActivePortals::sites(),
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request)
    {
        $this->guard($request);
        $body = $request->isJson() ? $request->json() : $request->request;
        $secrets = [];
        foreach (['onesignal_identity_key', 'onesignal_api_key', 'current_password'] as $field) {
            $secrets[$field] = $body->all()[$field] ?? null;
            $body->remove($field);
            $request->query->remove($field);
        }
        $data = $request->validate([
            'host' => ['required', Rule::in(array_keys(OneSignalIdentity::apps()))],
            'action' => 'required|in:replace,remove',
            'version' => 'required|string|size:64',
            'confirm_change' => 'accepted',
        ]);
        $password = $secrets['current_password'];
        if (! is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
            || ! Hash::check($password, $request->user()->password)) {
            return redirect('/admin/onesignal')->withErrors(['current_password' => 'Current password was not confirmed.']);
        }
        $identity = $secrets['onesignal_identity_key'];
        $api = $secrets['onesignal_api_key'];
        $identity = is_string($identity) ? trim($identity) : null;
        $api = is_string($api) ? trim($api) : null;
        try {
            OneSignalCredentials::change($data['host'], $data['action'], $data['version'], $identity, $api);
        } catch (Throwable) {
            return redirect('/admin/onesignal')->withErrors(['credentials' => 'Credential change not confirmed. Check both keys, reload the page and try again.']);
        }

        return redirect('/admin/onesignal')->with('status', 'Credential configuration saved. Member delivery requires explicit device opt-in.');
    }
}
