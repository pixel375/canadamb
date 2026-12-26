<?php

namespace App\Support;

use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;
use Throwable;

final class OneSignalActivity
{
    public const PREFIX = 'os1:';

    public static function enabled(): bool
    {
        return self::memberEnabled() || (config('onesignal.owner_activity') && config('network.prelaunch') && ! config('network.staging')
            && ! config('network.public_registration_enabled') && ! config('network.public_indexing_enabled')
            && PushDevices::enabled() && Schema::hasTable('push_delivery_states'));
    }

    public static function memberEnabled(): bool
    {
        return config('onesignal.member_delivery') && ! config('network.staging')
            && (! config('network.prelaunch') || (! config('network.public_registration_enabled') && ! config('network.public_indexing_enabled')))
            && PushDevices::enabled() && Schema::hasTable('push_delivery_states');
    }

    public static function memberAvailable(Site $site): bool
    {
        return self::memberEnabled() && self::available($site)
            && (OneSignalCredentials::status()['configured'][$site->domain?->host ?? ''] ?? false);
    }

    public static function eligible(Site $site, ?User $user): bool
    {
        return $user !== null && $user->hasVerifiedEmail() && self::memberAvailable($site)
            && ! AccountRestrictions::blocked($user->id);
    }

    public static function registered(User $user, Site $site, string $subscription): bool
    {
        $app = OneSignalIdentity::appId($site->domain?->host ?? '');
        if (! $app || ! OneSignalPilot::uuid($subscription) || ! Schema::hasTable('push_devices')) {
            return false;
        }
        $row = DB::table('push_devices')->where('user_id', $user->id)->where('site_id', $site->id)
            ->where('endpoint_hash', self::hash($app, $subscription))->first();
        if (! $row) {
            return false;
        }
        try {
            $data = json_decode(Crypt::decryptString($row->subscription), true, flags: JSON_THROW_ON_ERROR);

            return ($data['provider'] ?? null) === 'onesignal-v1' && ($data['app'] ?? null) === $app
                && ($data['id'] ?? null) === $subscription && ($data['session_version'] ?? null) === (int) $user->session_version;
        } catch (Throwable) {
            return false;
        }
    }

    // Read-only aggregate setup and delivery state, never credentials, aliases,
    // subscription identifiers, account identities or provider response bodies.
    public static function readiness(): array
    {
        $credentials = OneSignalCredentials::status();
        $schema = Schema::hasColumns('push_devices', ['id', 'site_id', 'endpoint_hash'])
            && Schema::hasColumns('push_delivery_states', ['device_id', 'last_result', 'accepted_count', 'next_check_at']);
        $observedAt = now();
        $portals = [];
        $sites = Site::with('domain')->get();
        foreach (PrivateOperationalMonitor::HOSTS as $host) {
            $site = $sites->first(fn (Site $candidate) => $candidate->domain?->host === $host);
            $configured = ($credentials['configured'][$host] ?? false) === true;
            $counts = ['devices' => null, 'accepted' => null, 'failed' => null, 'oldest_due_seconds' => null];
            if ($schema && $site) {
                $row = DB::table('push_devices as device')->leftJoin('push_delivery_states as state', 'state.device_id', '=', 'device.id')
                    ->where('device.site_id', $site->id)->where('device.endpoint_hash', 'like', self::PREFIX.'%')
                    ->selectRaw('COUNT(*) as devices, SUM(state.accepted_count) as accepted')
                    ->selectRaw('COUNT(CASE WHEN state.last_result IN (?, ?) THEN 1 END) as failed', ['failed', 'retry'])
                    ->selectRaw('MIN(CASE WHEN state.next_check_at <= ? THEN state.next_check_at END) as oldest_due_at', [$observedAt])
                    ->first();
                $counts = [
                    'devices' => (int) $row->devices,
                    'accepted' => (int) $row->accepted,
                    'failed' => (int) $row->failed,
                    'oldest_due_seconds' => $row->oldest_due_at === null ? null
                        : $observedAt->timestamp - Carbon::parse($row->oldest_due_at, $observedAt->timezone)->timestamp,
                ];
            }
            $portals[$host] = [
                'credentials_configured' => $configured,
                'owner_activity_available' => $configured && $schema && $site !== null && self::available($site),
            ] + $counts;
        }

        return [
            'credential_storage_available' => $credentials['available'],
            'owner_activity_enabled' => self::enabled(),
            'general_member_delivery_enabled' => self::memberEnabled(),
            'physical_device_delivery_verified' => false,
            'portals' => $portals,
        ];
    }

    public static function hash(string $app, string $subscription): string
    {
        return self::PREFIX.substr(hash('sha256', $app.'|'.$subscription), 0, 60);
    }

    public static function available(Site $site): bool
    {
        return self::enabled() && $site->status === 'active' && OneSignalIdentity::appId($site->domain?->host ?? '') !== null
            && (app(NetworkSettings::class)->forSite($site)['pwa_install_enabled'] ?? true);
    }

    public function enroll(User $user, Site $site, array $identity, string $subscription, array $preferences): void
    {
        abort_unless(self::available($site) && (self::memberEnabled() || $user->role === 'super_admin')
            && OneSignalPilot::uuid($subscription) && $identity['app_id'] === OneSignalIdentity::appId($site->domain->host), 409);
        $hash = self::hash($identity['app_id'], $subscription);
        $existing = DB::table('push_devices')->where('endpoint_hash', $hash)->lockForUpdate()->first();
        abort_if($existing && ((int) $existing->user_id !== $user->id || (int) $existing->site_id !== $site->id), 409);
        abort_if(! $existing && DB::table('push_devices')->where('user_id', $user->id)->count() >= 10, 422);
        $data = ['provider' => 'onesignal-v1', 'app' => $identity['app_id'], 'id' => $subscription,
            'session_version' => (int) $user->session_version, 'preferences' => $preferences];
        $values = ['subscription' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)), 'updated_at' => now()];
        if ($existing) {
            DB::table('push_devices')->where('id', $existing->id)->update($values);
            $id = $existing->id;
        } else {
            abort_unless(DB::table('push_devices')->insertOrIgnore($values + ['endpoint_hash' => $hash,
                'user_id' => $user->id, 'site_id' => $site->id, 'created_at' => now()]) === 1, 409);
            $id = DB::table('push_devices')->where('endpoint_hash', $hash)->value('id');
        }
        // No silent fallback to an old direct registration after opt-out.
        DB::table('push_devices')->where('user_id', $user->id)->where('site_id', $site->id)
            ->where('endpoint_hash', 'not like', self::PREFIX.'%')->delete();
        // Preserve a current enrollment's pending work and monotonic cursors.
        // Fresh consent or changed preferences start from a safe high-water mark.
        $state = DB::table('push_delivery_states')->where('device_id', $id)->lockForUpdate()->first();
        if ($existing && $state) {
            try {
                $previous = json_decode(Crypt::decryptString($existing->subscription), true, flags: JSON_THROW_ON_ERROR);
                if (($previous['session_version'] ?? null) === (int) $user->session_version
                    && ($previous['preferences'] ?? null) === $preferences) {
                    return;
                }
            } catch (Throwable) {
                // Invalid prior data is replaced, but cursors never regress.
            }
        }
        $current = app(PushDelivery::class)->current($user, $site);
        if ($state) {
            foreach ($current as $column => $cursor) {
                $current[$column] = max($cursor, (int) $state->$column);
            }
        }
        $this->save($id, $current + [
            'next_check_at' => now()->addMinute(), 'last_result' => 'idle', 'attempts' => 0,
        ]);
    }

    public function revoke(User $user, Site $site, string $subscription): void
    {
        $app = OneSignalIdentity::appId($site->domain?->host ?? '');
        if ($app && OneSignalPilot::uuid($subscription) && Schema::hasTable('push_devices')) {
            DB::transaction(function () use ($user, $site, $app, $subscription) {
                User::lockForUpdate()->findOrFail($user->id);
                DB::table('push_devices')->where('user_id', $user->id)->where('site_id', $site->id)
                    ->where('endpoint_hash', self::hash($app, $subscription))->delete();
            });
        }
    }

    public function run(OneSignalPilot $transport): array
    {
        $counts = ['examined' => 0, 'accepted' => 0, 'idle' => 0, 'removed' => 0, 'failed' => 0];
        if (! self::enabled()) {
            return $counts;
        }
        $candidates = DB::table('push_devices as device')->leftJoin('push_delivery_states as state', 'state.device_id', '=', 'device.id')
            ->where('device.endpoint_hash', 'like', self::PREFIX.'%')
            ->where(fn (Builder $query) => $query->whereNull('state.device_id')->orWhere('state.next_check_at', '<=', now()))
            ->orderBy('state.next_check_at')->orderBy('device.id')->limit(self::memberEnabled() ? 25 : 2)->get(['device.id', 'device.user_id']);
        // Bound shared-host execution while allowing more inexpensive idle checks.
        $deadline = hrtime(true) + 30_000_000_000;
        foreach ($candidates as $candidate) {
            if (hrtime(true) >= $deadline) {
                break;
            }
            $counts['examined']++;
            $result = DB::transaction(function () use ($candidate, $transport) {
                $user = User::lockForUpdate()->find($candidate->user_id);
                $row = DB::table('push_devices')->where('id', $candidate->id)->lockForUpdate()->first();
                if (! $user || ! $row) {
                    return 'idle';
                }
                $site = Site::find($row->site_id);
                $state = DB::table('push_delivery_states')->where('device_id', $row->id)->lockForUpdate()->first();
                if ($state && $state->next_check_at > now()->format('Y-m-d H:i:s')) {
                    return 'idle';
                }
                if (! $user->hasVerifiedEmail() || (! self::memberEnabled() && $user->role !== 'super_admin') || AccountRestrictions::blocked($user->id)) {
                    DB::table('push_devices')->where('id', $row->id)->delete();

                    return 'removed';
                }
                $host = $site?->domain?->host ?? '';
                $identity = $site && self::available($site)
                    ? (self::memberEnabled() ? OneSignalIdentity::memberToken($host, $user) : OneSignalIdentity::ownerToken($host, $user, manualTest: true)) : null;
                if (! $identity) {
                    $this->save($row->id, ['last_result' => 'paused', 'next_check_at' => now()->addMinutes(30)]);

                    return 'idle';
                }
                try {
                    $data = json_decode(Crypt::decryptString($row->subscription), true, flags: JSON_THROW_ON_ERROR);
                    if (($data['provider'] ?? null) !== 'onesignal-v1' || ($data['app'] ?? null) !== $identity['app_id']
                        || ! OneSignalPilot::uuid($data['id'] ?? null) || ! hash_equals($row->endpoint_hash, self::hash($data['app'], $data['id']))
                        || ($data['session_version'] ?? null) !== (int) $user->session_version
                        || ! is_bool($data['preferences']['messages'] ?? null) || ! is_bool($data['preferences']['activity'] ?? null)) {
                        throw new \UnexpectedValueException('Invalid device.');
                    }
                } catch (Throwable) {
                    DB::table('push_devices')->where('id', $row->id)->delete();

                    return 'removed';
                }
                $current = app(PushDelivery::class)->current($user, $site);
                if (! $state || in_array($state->last_result, ['paused', 'baseline'], true)) {
                    if ($state) {
                        foreach ($current as $column => $cursor) {
                            $current[$column] = max($cursor, (int) $state->$column);
                        }
                    }
                    $this->save($row->id, $current + ['last_result' => 'idle', 'next_check_at' => now()->addMinute()]);

                    return 'idle';
                }
                $next = [];
                $notify = false;
                $newMessages = false;
                $newActivity = false;
                foreach ($current as $column => $cursor) {
                    $next[$column] = max($cursor, (int) $state->$column);
                    $allowed = $data['preferences'][$column === 'message_cursor' ? 'messages' : 'activity'];
                    $new = $allowed && $next[$column] > (int) $state->$column;
                    $notify = $notify || $new;
                    if ($column === 'message_cursor') {
                        $newMessages = $new;
                    } else {
                        $newActivity = $newActivity || $new;
                    }
                }
                if (! $notify) {
                    $this->save($row->id, $next + ['next_check_at' => now()->addMinute(), 'last_result' => 'idle']);

                    return 'idle';
                }
                $confirmed = $transport->subscription($identity, $data['id']);
                if ($confirmed === false) {
                    DB::table('push_devices')->where('id', $row->id)->delete();

                    return 'removed';
                }
                if ($confirmed === null) {
                    // No send attempted. Retry the read-only ownership check,
                    // not a potentially accepted notification.
                    $this->save($row->id, ['next_check_at' => now()->addMinutes(5), 'last_result' => 'retry']);

                    return 'failed';
                }
                // Stable per previous cursor state: even an interrupted commit cannot
                // generate a second logical notification for the same batch.
                $attempt = (string) Uuid::uuid5(Uuid::NAMESPACE_URL,
                    'canadamb-onesignal-v1|'.$row->id.'|'.$state->message_cursor.'|'.$state->discussion_cursor.'|'.$state->owner_cursor);
                $accepted = $transport->send($host, $identity, $data['id'], $attempt, activity: true, messagesOnly: $newMessages && ! $newActivity);
                // Uncertain requests are consumed, never automatically replayed.
                $this->save($row->id, $next + ['next_check_at' => now()->addMinutes($accepted ? 1 : 15),
                    'last_result' => $accepted ? 'accepted' : 'failed',
                    'accepted_count' => (int) $state->accepted_count + ($accepted ? 1 : 0)]
                    + ($accepted ? ['last_accepted_at' => now()] : []));

                return $accepted ? 'accepted' : 'failed';
            });
            $counts[$result]++;
        }

        return $counts;
    }

    private function save(int $id, array $values): void
    {
        DB::table('push_delivery_states')->updateOrInsert(['device_id' => $id], $values + ['updated_at' => now()]);
    }
}
