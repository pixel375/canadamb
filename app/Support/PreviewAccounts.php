<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class PreviewAccounts
{
    public static function legacy(): Builder
    {
        return User::where('role', 'member')->whereExists(fn ($audit) => $audit->selectRaw('1')->from('audit_logs')
            ->where('action', 'identity.prelaunch.registered')->whereColumn('actor_id', 'users.id'));
    }

    // Only the legacy manual verification action is evidence here. Genuine
    // private signup, unknown provenance and ordinary members are not flagged.
    public static function manualVerificationOutstanding(): Builder
    {
        return self::legacy()->whereNotNull('email_verified_at')
            ->whereExists(fn ($manual) => $manual->selectRaw('1')->from('audit_logs as manual')
                ->where('manual.action', 'identity.prelaunch.verified')
                ->whereColumn('manual.context->user_id', 'users.id')
                ->whereNotExists(fn ($reset) => $reset->selectRaw('1')->from('audit_logs as reset')
                    ->where('reset.action', 'identity.preview.reverification-required')
                    ->whereColumn('reset.context->user_id', 'users.id')
                    ->whereColumn('reset.id', '>', 'manual.id')));
    }

    public static function version(User $user): string
    {
        return hash('sha256', json_encode([$user->testVerificationVersion(), $user->getRawOriginal('email_verified_at'),
            (int) $user->session_version], JSON_THROW_ON_ERROR));
    }
}
