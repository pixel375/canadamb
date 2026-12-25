<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class MemberIps
{
    private static function normalize(?string $address): ?string
    {
        if (! $address || ! filter_var($address, FILTER_VALIDATE_IP)) {
            return null;
        }

        $packed = inet_pton($address);
        if ($packed === false) {
            return null;
        }

        // Treat IPv4-mapped IPv6 and ordinary IPv4 as the same address.
        if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff") {
            $packed = substr($packed, 12);
        }

        return inet_ntop($packed) ?: null;
    }

    public static function registered(int $member, ?string $address): void
    {
        if ($ip = self::normalize($address)) {
            DB::table('member_ip_records')->insertOrIgnore(['user_id' => $member, 'registered_ip' => $ip, 'last_ip' => $ip]);
        }
    }

    public static function used(int $member, ?string $address): void
    {
        if (! ($ip = self::normalize($address))) {
            return;
        }

        $record = DB::table('member_ip_records')->where('user_id', $member)->first(['last_ip']);
        if (! $record) {
            DB::table('member_ip_records')->insertOrIgnore(['user_id' => $member, 'last_ip' => $ip]);
        }
        if (! $record || $record->last_ip !== $ip) {
            DB::table('member_ip_records')->where('user_id', $member)->where(fn ($query) => $query->whereNull('last_ip')->orWhere('last_ip', '!=', $ip))->update(['last_ip' => $ip]);
        }
    }

    public static function forMembers(array $members): array
    {
        $records = DB::table('member_ip_records')->whereIn('user_id', $members)->get()->keyBy('user_id');
        $addresses = $records->pluck('registered_ip')->merge($records->pluck('last_ip'))->filter()->unique()->values();
        if ($addresses->isEmpty()) {
            return [$records, collect()];
        }

        // The UNION counts each account once per address, even if both fields match.
        $registered = DB::table('member_ip_records')->whereIn('registered_ip', $addresses)->selectRaw('user_id, registered_ip AS address');
        $last = DB::table('member_ip_records')->whereIn('last_ip', $addresses)->selectRaw('user_id, last_ip AS address');
        $shared = DB::query()->fromSub($registered->union($last), 'member_addresses')
            ->select('address')->groupBy('address')->havingRaw('COUNT(*) > 1')->pluck('address');

        return [$records, $shared];
    }
}
