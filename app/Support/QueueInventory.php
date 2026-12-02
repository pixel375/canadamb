<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class QueueInventory
{
    public function inspect(): array
    {
        $result = ['database_queue' => false, 'ready' => null, 'delayed' => null, 'reserved' => null,
            'retryable_reservations' => null, 'oldest_ready_seconds' => null, 'failed' => null];
        if (config('queue.default') !== 'database') {
            return $result;
        }
        $connection = config('queue.connections.database.connection');
        $table = config('queue.connections.database.table');
        if (Schema::connection($connection)->hasTable($table)) {
            $now = now()->timestamp;
            $retry = max(1, (int) config('queue.connections.database.retry_after'));
            // One aggregate statement keeps the mutually exclusive job states
            // consistent even while a worker reserves or completes jobs.
            $snapshot = DB::connection($connection)->table($table)
                ->selectRaw('COUNT(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 END) AS jobs_ready', [$now])
                ->selectRaw('COUNT(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 END) AS jobs_delayed', [$now])
                ->selectRaw('COUNT(CASE WHEN reserved_at IS NOT NULL THEN 1 END) AS jobs_reserved')
                ->selectRaw('COUNT(CASE WHEN reserved_at <= ? THEN 1 END) AS jobs_retryable_reservations', [$now - $retry])
                ->selectRaw('MIN(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN available_at END) AS oldest_ready', [$now])
                ->first();
            $result['database_queue'] = true;
            foreach (['ready', 'delayed', 'reserved', 'retryable_reservations'] as $key) {
                $result[$key] = (int) $snapshot->{'jobs_'.$key};
            }
            $result['oldest_ready_seconds'] = $snapshot->oldest_ready === null ? null : max(0, $now - (int) $snapshot->oldest_ready);
        }
        if (in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            $failedConnection = config('queue.failed.database');
            $failedTable = config('queue.failed.table');
            if (Schema::connection($failedConnection)->hasTable($failedTable)) {
                $result['failed'] = DB::connection($failedConnection)->table($failedTable)->count();
            }
        }

        return $result;
    }
}
