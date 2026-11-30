<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RetentionInventory
{
    public static function inspect(int $days): array
    {
        $cutoff = now()->subDays($days);
        $counts = [];
        foreach ([
            'Resolved listing reports' => ['listing_reports', 'resolved_at', null, []],
            'Resolved content reports' => ['content_reports', 'resolved_at', 'status', ['resolved']],
            'Closed privacy requests' => ['account_privacy_requests', 'updated_at', 'status', ['withdrawn', 'responded']],
            'Read owner notifications' => ['owner_notifications', 'read_at', null, []],
            'Audit entries' => ['audit_logs', 'created_at', null, []],
        ] as $label => [$table, $date, $status, $states]) {
            $counts[$label] = Schema::hasColumns($table, array_filter([$date, $status]))
                ? DB::table($table)->whereNotNull($date)->where($date, '<', $cutoff)
                    ->when($status, fn ($query) => $query->whereIn($status, $states))->count()
                : null;
        }

        // Missing evidence remains a preservation/reconciliation concern, not a deletion candidate.
        $counts['Pending private reports with missing participant evidence (all ages)'] = Schema::hasColumns('content_reports', ['target_type', 'target_id', 'reporter_id', 'status'])
            ? DB::table('content_reports')->where('status', 'pending')->whereIn('target_type', ['message', 'message-photo', 'message-document'])
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                    ->whereColumn('messages.id', 'content_reports.target_id')->whereColumn('messages.sender_id', '!=', 'content_reports.reporter_id')
                    ->where(fn ($participants) => $participants->whereColumn('conversations.buyer_id', 'content_reports.reporter_id')->orWhereColumn('conversations.seller_id', 'content_reports.reporter_id')))->count()
            : null;

        return $counts;
    }
}
