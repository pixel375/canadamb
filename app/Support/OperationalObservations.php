<?php

namespace App\Support;

final class OperationalObservations
{
    public function schedulerLog(string $path): array
    {
        clearstatcache(true, $path);
        $modified = is_file($path) && ! is_link($path) ? @filemtime($path) : false;
        $age = $modified === false ? null : now()->timestamp - $modified;

        return [
            'age_seconds' => $age,
            'state' => match (true) {
                $age === null => 'Unavailable',
                $age < 0 => 'Clock mismatch — review required',
                $age > 300 => 'Stale — review required',
                default => 'Recent log activity only',
            },
            'execution_verified' => false,
        ];
    }

    public function inspect(array $queue): array
    {
        $scheduler = $this->schedulerLog(storage_path('logs/scheduler.log'));
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        $observations = [];
        if (! ($queue['database_queue'] ?? false) || ($queue['failed'] ?? null) === null) {
            $observations[] = 'Database queue or failed-job counters unavailable.';
        }
        if (($queue['failed'] ?? 0) > 0) {
            $observations[] = 'Recorded failed jobs require private review.';
        }
        if (($queue['retryable_reservations'] ?? 0) > 0) {
            $observations[] = 'Reservations past retry window require private review.';
        }
        if (($queue['oldest_ready_seconds'] ?? 0) > 300) {
            $observations[] = 'Ready job age exceeds five minutes.';
        }
        if (($queue['ready'] ?? 0) > 0 && ! config('network.cron_queue_drain')) {
            $observations[] = 'Ready jobs exist but scheduled draining is disabled.';
        }
        $queueReview = $observations === [] ? 'No backlog warning observed' : 'Review required';
        if ($free === false || $total === false || $total <= 0) {
            $observations[] = 'Shared filesystem capacity unavailable.';
        } elseif ($free / $total < 0.1) {
            $observations[] = 'Shared filesystem free space below ten percent; verify hosting account quota separately.';
        }
        if ($scheduler['state'] !== 'Recent log activity only') {
            $observations[] = 'Scheduler timestamp requires review; verify execution independently.';
        }

        return [
            'scheduler' => $scheduler,
            'filesystem' => [
                'free_bytes' => $free === false ? null : (int) $free,
                'total_bytes' => $total === false ? null : (int) $total,
                'account_quota_verified' => false,
            ],
            'queue_review' => $queueReview,
            'observations' => $observations,
            'restore_verified' => false,
        ];
    }
}
