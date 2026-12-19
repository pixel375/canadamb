<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PrivacyRequests
{
    public const INITIAL_RESPONSE = 'user.privacy-initial-response-recorded';

    private const RESPONSE_ACTIONS = [self::INITIAL_RESPONSE, 'user.privacy-response-recorded'];

    public static function reviewVersion(object $item): string
    {
        return hash('sha256', json_encode([$item->id, $item->status, $item->reviewer_id, $item->review_note,
            $item->reviewed_at, $item->updated_at], JSON_THROW_ON_ERROR));
    }

    public static function enabled(): bool
    {
        return (bool) config('network.privacy_requests') && Schema::hasTable('account_privacy_requests');
    }

    // An actual first response is distinct from merely starting an internal
    // review. A previously recorded final data-review response also qualifies.
    public static function withInitialResponse(Builder $query, bool $recorded): Builder
    {
        $receipt = fn ($audit) => $audit->selectRaw('1')->from('audit_logs as receipt')
            ->whereIn('receipt.action', self::RESPONSE_ACTIONS)
            ->whereColumn('receipt.context->request', 'account_privacy_requests.id');

        return $recorded ? $query->whereExists($receipt) : $query->whereNotExists($receipt);
    }

    /**
     * Only pass IDs from the already authorized page of requests. Return the
     * earliest attested response timestamp, never audit contexts or notes.
     */
    public static function initialResponses(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $responses = [];
        foreach (DB::table('audit_logs')->whereIn('action', self::RESPONSE_ACTIONS)
            ->whereIn('context->request', $ids)->orderBy('id')->get(['context', 'created_at']) as $receipt) {
            $context = json_decode($receipt->context, true);
            $id = $context['request'] ?? null;
            if (is_int($id) && in_array($id, $ids, true)) {
                $responses[$id] ??= $receipt->created_at;
            }
        }

        return $responses;
    }

    public static function responseTarget(string $submitted): CarbonImmutable
    {
        return CarbonImmutable::parse($submitted, config('app.timezone'))->timezone('America/Winnipeg')->addWeekdays(5);
    }
}
