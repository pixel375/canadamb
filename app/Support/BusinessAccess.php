<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BusinessAccess
{
    // The legacy direct grant remains a disposable compatibility fixture.
    // A missing production flag or schema must never bypass recipient consent.
    public static function legacyGrantAllowed(): bool
    {
        return ! app()->isProduction() && ! config('network.business_access_requests');
    }

    public static function pendingReceived(int $user): int
    {
        if (! self::enabled()) {
            return 0;
        }

        return DB::table('business_access_requests')
            ->where('recipient_id', $user)->where('status', 'pending')
            ->where('expires_at', '>', now())->count();
    }

    public static function enabled(): bool
    {
        return (bool) config('network.business_access_requests') && Schema::hasTable('business_access_requests');
    }
}
