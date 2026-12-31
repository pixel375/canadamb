<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;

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

    public static function ownSubmissions(User $user): bool
    {
        return $user->can('manage-network') && $user->hasVerifiedEmail() && ! AccountRestrictions::blocked($user->id);
    }

    public static function authorizeSubmissionReview(int $reviewer, bool $own, string $kind, int $reference): void
    {
        if (! $own) {
            return;
        }

        BusinessActors::reviewer($reviewer);
        Audit::record('moderation.own-submission-reviewed', $reviewer, context: ['kind' => $kind, 'reference' => $reference]);
    }

    // An approval by the submitter must have an explicit administrative audit record.
    public static function recordedReviewer(Builder $query, string $reviewer, string $author, string $kind, string $reference): Builder
    {
        return $query->whereNotNull($reviewer)->where(fn (Builder $review) => $review->whereColumn($reviewer, '!=', $author)
            ->orWhereExists(fn (Builder $audit) => self::reviewAudit($audit, $reviewer, $kind, $reference)));
    }

    public static function reviewAudit(Builder $query, string $reviewer, string $kind, string $reference): Builder
    {
        return $query->selectRaw('1')->from('audit_logs as self_review')
            ->where('self_review.action', 'moderation.own-submission-reviewed')
            ->where('self_review.context->kind', $kind)->whereColumn('self_review.actor_id', $reviewer)
            ->whereColumn('self_review.context->reference', $reference);
    }
}
