<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

final class OneSignalPilot
{
    private const API = 'https://api.onesignal.com';

    public static function uuid(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $id) === 1;
    }

    // Never return provider responses, identifiers other than the requested
    // subscription, or credentials to the browser or logs.
    public function subscription(array $identity, string $subscription): ?bool
    {
        $host = null;
        foreach (array_keys(config('onesignal.apps', [])) as $candidate) {
            if (OneSignalIdentity::appId($candidate) === ($identity['app_id'] ?? null)) {
                $host = $candidate;
                break;
            }
        }
        $key = $host === null ? null : OneSignalCredentials::api($host);
        if (! $key || ! self::uuid($subscription) || ! is_string($identity['external_id'] ?? null)
            || ! preg_match('/^cmb-[a-f0-9]{64}$/D', $identity['external_id'])) {
            return null;
        }
        try {
            $response = Http::withHeaders(['Authorization' => 'Key '.$key])->acceptJson()->withoutRedirecting()
                ->connectTimeout(3)->timeout(8)->get(self::API.'/apps/'.$identity['app_id'].'/users/by/external_id/'.$identity['external_id']);
            if (! $response->ok() || strlen($response->body()) > 262144
                || $response->json('identity.external_id') !== $identity['external_id']) {
                return null;
            }
            $subscriptions = $response->json('subscriptions');
            if (! is_array($subscriptions)) {
                return null;
            }
            foreach ($subscriptions as $candidate) {
                if (! is_array($candidate) || ! self::uuid($candidate['id'] ?? null)) {
                    return null;
                }
                if ($candidate['id'] === $subscription) {
                    return ($candidate['app_id'] ?? null) === $identity['app_id']
                        && in_array($candidate['type'] ?? null, ['ChromePush', 'FirefoxPush', 'SafariPush', 'SafariLegacyPush'], true)
                        && is_bool($candidate['enabled'] ?? null) ? $candidate['enabled'] : null;
                }
            }

            // A well-formed authenticated response no longer owns this device.
            return false;
        } catch (Throwable) {
            // No transport exception or response body may escape.
        }

        return null;
    }

    public function send(string $host, array $identity, string $subscription, string $attempt, bool $activity = false, bool $messagesOnly = false): bool
    {
        $key = OneSignalCredentials::api($host);
        if (! $key || $identity['app_id'] !== OneSignalIdentity::appId($host)
            || ! self::uuid($subscription) || ! self::uuid($attempt)) {
            return false;
        }
        try {
            $response = Http::withHeaders(['Authorization' => 'Key '.$key])->acceptJson()->withoutRedirecting()
                ->connectTimeout(3)->timeout(8)->post(self::API.'/notifications?c=push', [
                    'app_id' => $identity['app_id'],
                    'include_subscription_ids' => [$subscription],
                    'headings' => ['en' => ActivePortals::sites()->first(fn ($site) => $site->domain->host === $host)?->name ?? 'CanadaMB'],
                    'contents' => ['en' => $activity ? 'You have new activity. Open the app to view it.' : 'Private OneSignal test notification.'],
                    'url' => 'https://'.$host.($activity ? ($messagesOnly ? '/account/messages' : '/account/notifications') : '/account/notifications/onesignal'),
                    'ttl' => 300,
                    'idempotency_key' => $attempt,
                ]);

            return $response->ok() && strlen($response->body()) <= 65536
                && self::uuid($response->json('id')) && empty($response->json('errors'));
        } catch (Throwable) {
            return false;
        }
    }
}
