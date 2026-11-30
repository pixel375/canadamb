<?php

namespace App\Support;

use App\Models\User;

final class BusinessActors
{
    public static function eligible(int $id): bool
    {
        $user = User::lockForUpdate()->find($id);

        return $user && $user->hasVerifiedEmail() && ! AccountRestrictions::blocked($id, lock: true);
    }

    public static function reviewer(int $id): void
    {
        abort_unless(self::eligible($id) && User::findOrFail($id)->can('manage-network'), 403);
    }
}
