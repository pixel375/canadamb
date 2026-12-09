<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MemberEmailPreferences
{
    public static function available(): bool
    {
        return Schema::hasTable('member_email_preferences');
    }

    public static function forMember(int $member): array
    {
        $row = self::available() ? DB::table('member_email_preferences')->where('user_id', $member)->first() : null;

        return ['messages' => (bool) ($row->messages ?? true), 'notifications' => (bool) ($row->notifications ?? true)];
    }

    public static function version(array $preferences): string
    {
        return hash('sha256', json_encode($preferences, JSON_THROW_ON_ERROR));
    }
}
