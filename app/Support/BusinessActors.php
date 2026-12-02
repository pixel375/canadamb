<?php

namespace App\Support;

use App\Models\Business;
use App\Models\User;

final class BusinessActors
{
    public static function eligible(int $id): bool
    {
        $user = User::lockForUpdate()->find($id);

        return $user && $user->hasVerifiedEmail() && ! AccountRestrictions::blocked($id, lock: true);
    }

    // Call inside the transaction holding the business row lock.
    public static function currentMember(Business $business, ?int $id, array $roles): bool
    {
        return $id !== null && self::eligible($id)
            && $business->members()->whereKey($id)->wherePivotIn('role', $roles)->exists();
    }

    public static function reviewer(int $id): void
    {
        abort_unless(self::eligible($id) && User::findOrFail($id)->can('manage-network'), 403);
    }
}
