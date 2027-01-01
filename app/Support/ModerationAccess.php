<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;

final class ModerationAccess
{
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
