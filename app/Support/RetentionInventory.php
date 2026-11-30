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

        return $counts;
    }
}
