<?php

namespace App\Support;

use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LocalModeration
{
    public static function enabled(): bool
    {
        return (bool) config('network.local_moderation') && Schema::hasTable('local_moderators');
    }

    public static function allowed(User $user): bool
    {
        if (! $user->hasVerifiedEmail() || AccountRestrictions::blocked($user->id)) {
            return false;
        }
        if ($user->can('manage-network')) {
            return true;
        }

        return self::enabled() && $user->role === 'member' && self::assigned($user->id) !== null;
    }

    private static function assigned(int $member, bool $lock = false): ?int
    {
        $query = DB::table('local_moderators')->where('user_id', $member);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        $id = $row?->location_id;

        return $id && Location::selectable()->whereKey($id)->exists() ? (int) $id : null;
    }

    public static function scope(User $user): ?int
    {
        if ($user->can('manage-network')) {
            return null;
        }
        abort_unless(self::enabled() && $user->role === 'member', 403);
        $scope = self::assigned($user->id);
        abort_unless($scope !== null, 403);

        return $scope;
    }

    public static function authorize(int $reviewer, ?int $location, ?int $author, string $kind, int $reference): void
    {
        $actor = User::lockForUpdate()->findOrFail($reviewer);
        abort_unless($actor->hasVerifiedEmail() && ! AccountRestrictions::blocked($reviewer, lock: true), 403);
        ModerationAccess::authorizeSubmissionReview($reviewer, $reviewer === $author, $kind, $reference);
        if ($actor->can('manage-network')) {
            return;
        }
        abort_unless(self::enabled() && $actor->role === 'member' && $location !== null && self::assigned($reviewer, lock: true) === $location, 403);
    }

    public static function version(int $member, ?object $row): string
    {
        $revision = DB::table('audit_logs')->where('action', 'user.local-moderator-changed')->where('context->member', $member)->max('id');

        $session = User::whereKey($member)->value('session_version');

        return hash('sha256', json_encode([$member, $row?->location_id, $revision, $session], JSON_THROW_ON_ERROR));
    }
}
