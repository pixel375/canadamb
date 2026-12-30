<?php

namespace App\Support;

use App\Models\User;
use Firebase\JWT\JWT;
use Throwable;

final class OneSignalIdentity
{
    public const WORKER_PATH = '/push/onesignal/OneSignalSDKWorker.js';

    public const SCOPE = '/push/onesignal/';

    public static function apps(): array
    {
        $apps = config('onesignal.apps', []);
        $encoded = config('onesignal.additional_app_ids');
        $additional = is_string($encoded) && strlen($encoded) <= 8192 ? json_decode($encoded, true) : null;
        if (! is_array($additional) || count($additional) > 32) {
            return $apps;
        }

        $used = array_column($apps, 'id');
        foreach ($additional as $host => $id) {
            if (is_string($host) && strlen($host) <= 253 && preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/', $host)
                && ! isset($apps[$host]) && self::validAppId($id) && ! in_array($id, $used, true)) {
                $apps[$host] = ['id' => $id];
                $used[] = $id;
            }
        }

        return $apps;
    }

    public static function appId(string $host): ?string
    {
        $id = self::apps()[$host]['id'] ?? null;

        return self::validAppId($id) ? $id : null;
    }

    private static function validAppId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $id) === 1;
    }

    // The manual owner-only test capability is distinct from automatic delivery.
    // The controller requires a fresh, explicit consent grant before using it.
    public static function ownerToken(string $host, User $user, bool $manualTest = false): ?array
    {
        if (! config($manualTest ? 'onesignal.owner_test' : 'onesignal.private_pilot') || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || $user->role !== 'super_admin' || ! $user->hasVerifiedEmail() || AccountRestrictions::blocked($user->id)) {
            return null;
        }

        return self::sign($host, $user, $manualTest);
    }

    public static function memberToken(string $host, User $user): ?array
    {
        if (! OneSignalActivity::memberEnabled() || ! $user->hasVerifiedEmail() || AccountRestrictions::blocked($user->id)) {
            return null;
        }

        return self::sign($host, $user, true);
    }

    private static function sign(string $host, User $user, bool $storedRequired): ?array
    {
        $id = self::appId($host);
        $stored = OneSignalCredentials::identity($host);
        if ($storedRequired && ($stored === null || OneSignalCredentials::api($host) === null)) {
            return null;
        }
        $encoded = $stored !== null ? base64_encode($stored) : (self::apps()[$host]['identity_key'] ?? null);
        $aliasKey = config('app.key');
        if (! $id || ! is_string($encoded) || strlen($encoded) > 5500 || ! is_string($aliasKey) || strlen($aliasKey) < 32) {
            return null;
        }
        try {
            $pem = base64_decode($encoded, true);
            $key = $pem ? @openssl_pkey_get_private($pem) : false;
            if (! $key || (openssl_pkey_get_details($key)['ec']['curve_name'] ?? null) !== 'prime256v1') {
                return null;
            }
            // Portal-specific pseudonym; never send a raw member ID or email.
            $external = 'cmb-'.hash_hmac('sha256', 'onesignal-v1|'.$id.'|'.$user->id, $aliasKey);
            $expiry = now()->addMinutes(10)->timestamp;
            $token = JWT::encode(['iss' => $id, 'exp' => $expiry, 'identity' => ['external_id' => $external]], $key, 'ES256');

            return ['app_id' => $id, 'external_id' => $external, 'token' => $token, 'expires_at' => $expiry];
        } catch (Throwable) {
            return null;
        }
    }
}
