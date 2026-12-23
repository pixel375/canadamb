<?php

namespace App\Support;

use App\Models\User;

final class ModerationAccess
{
    // The network owner can exercise normal public-content moderation during
    // password-gated testing. Independent identity and private evidence reviews
    // must still use their own authorization checks.
    public static function previewOwner(User $user): bool
    {
        return (bool) config('network.prelaunch') && $user->role === 'super_admin'
            && $user->hasVerifiedEmail() && ! AccountRestrictions::blocked($user->id);
    }

    public static function authorizeConflict(int $reviewer, bool $conflict, string $kind, int $reference): bool
    {
        if (! $conflict) {
            return false;
        }
        $actor = User::lockForUpdate()->findOrFail($reviewer);
        abort_unless(self::previewOwner($actor) && ! AccountRestrictions::blocked($reviewer, lock: true), 403);
        Audit::record('moderation.preview-owner-review', $reviewer, context: ['kind' => $kind, 'reference' => $reference]);

        return true;
    }
}
