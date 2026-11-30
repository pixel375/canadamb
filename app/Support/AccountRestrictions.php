<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AccountRestrictions
{
    public static function enabled(): bool
    {
        return (bool) config('network.account_restrictions') && Schema::hasTable('account_restrictions');
    }

    public static function blocked(int $member, bool $lock = false): bool
    {
        // Turning off new moderation actions must never silently restore restricted accounts.
        if (! Schema::hasTable('account_restrictions')) {
            abort_if(config('network.account_restrictions'), 503);

            return false;
        }

        $query = DB::table('account_restrictions')->where('user_id', $member)->whereIn('status', ['suspended', 'banned']);

        return $lock ? $query->lockForUpdate()->first() !== null : $query->exists();
    }

    public static function warningVersion(int $member): string
    {
        $last = DB::table('audit_logs')->where('action', 'user.warning-issued')->where('context->member', $member)->max('id');

        $session = User::whereKey($member)->value('session_version');

        return hash('sha256', json_encode([$member, $last, $session], JSON_THROW_ON_ERROR));
    }

    public static function version(?object $record, int $sessionVersion): string
    {
        return hash('sha256', json_encode([$sessionVersion, $record ? [$record->user_id, $record->status, $record->reason, $record->updated_by, $record->updated_at] : []], JSON_THROW_ON_ERROR));
    }
}
