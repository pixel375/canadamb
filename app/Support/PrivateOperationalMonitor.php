<?php

namespace App\Support;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

final class PrivateOperationalMonitor
{
    public const HOSTS = ['canadamb.ca', 'brandonmb.ca'];

    public const STATES = ['healthy', 'security_review', 'availability_review', 'gate_review', 'inconclusive', 'defer_availability'];

    public static function hosts(): array
    {
        return array_values(array_unique(array_merge(self::HOSTS, ActivePortals::sites()->map(fn ($site) => $site->domain->host)->all())));
    }

    public static function gateFreshness(array $gate): string
    {
        $observedAt = $gate['observed_at'] ?? null;
        $observation = is_string($observedAt) ? DateTimeImmutable::createFromFormat(DATE_ATOM, $observedAt) : false;
        if (! $observation || $observation->getTimestamp() > now()->timestamp) {
            return 'missing';
        }

        return $observation->getTimestamp() < now()->subMinutes(45)->timestamp ? 'stale' : 'fresh';
    }

    private static function observationGaps(array $state): array
    {
        $gaps = [];
        foreach (self::hosts() as $host) {
            $freshness = self::gateFreshness($state['gates'][$host] ?? []);
            if ($freshness !== 'fresh') {
                $gaps[$host] = $freshness;
            }
        }

        return $gaps;
    }

    public function checkFreshness(): void
    {
        $current = $this->read();
        if (self::observationGaps($current) === ($current['observation_gaps'] ?? [])) {
            return;
        }
        $new = [];
        $this->update(function (array $state) use (&$new): array {
            $gaps = self::observationGaps($state);
            $new = array_diff_key($gaps, $state['observation_gaps'] ?? []);
            $state['observation_gaps'] = $gaps;

            return $state;
        });
        if ($new !== []) {
            Log::warning('External gate monitoring needs review.', ['observations' => $new]);
        }
    }

    private function path(): string
    {
        return storage_path('app/private/operations-monitor-v1.json');
    }

    public function read(): array
    {
        $path = $this->path();
        clearstatcache(true, $path);
        if (is_link(dirname($path)) || is_link($path) || ! is_file($path) || (fileperms($path) & 0777) !== 0600 || filesize($path) > 16384) {
            return [];
        }

        $state = json_decode((string) file_get_contents($path), true);

        return is_array($state) && ($state['schema'] ?? null) === 1 ? $state : [];
    }

    private function update(callable $change): void
    {
        $path = $this->path();
        $directory = dirname($path);
        if (! is_dir($directory) || is_link($directory) || is_link($path) || is_link($path.'.lock')) {
            throw new RuntimeException('Monitoring storage unavailable.');
        }
        $lock = fopen($path.'.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Monitoring lock unavailable.');
        }
        try {
            if (! chmod($path.'.lock', 0600) || ! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Monitoring lock unavailable.');
            }
            $state = $this->read();
            if (file_exists($path) && $state === []) {
                throw new RuntimeException('Existing monitoring record requires review.');
            }
            $state = $change($state ?: ['schema' => 1]);
            $bytes = json_encode($state, JSON_THROW_ON_ERROR);
            if (strlen($bytes) > 16384) {
                throw new RuntimeException('Monitoring record exceeds bound.');
            }
            $temporary = tempnam($directory, '.operations-');
            if ($temporary === false) {
                throw new RuntimeException('Monitoring staging unavailable.');
            }
            try {
                if (! chmod($temporary, 0600) || file_put_contents($temporary, $bytes) !== strlen($bytes) || ! rename($temporary, $path)) {
                    throw new RuntimeException('Monitoring write unconfirmed.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        } finally {
            fclose($lock);
        }
    }

    public function recordGates(array $signals, bool $releaseActive): void
    {
        $hosts = array_keys($signals);
        if (array_slice($hosts, 0, count(self::HOSTS)) !== self::HOSTS
            || count($hosts) > count(self::HOSTS) + 12 || array_diff($hosts, self::hosts())) {
            throw new RuntimeException('Invalid monitoring hosts.');
        }
        foreach ($signals as $signal) {
            if (! in_array($signal, self::STATES, true)) {
                throw new RuntimeException('Invalid monitoring signal.');
            }
        }
        $this->update(function (array $state) use ($signals, $releaseActive): array {
            foreach ($signals as $host => $signal) {
                if ($signal === 'availability_review' && $releaseActive) {
                    $signal = 'defer_availability';
                }
                $previous = $state['gates'][$host] ?? [];
                $open = $previous['open'] ?? null;
                $record = $previous;
                $record['observed_at'] = now()->utc()->toIso8601String();
                $record['last'] = $signal;
                if ($open === 'security_review') {
                    // Security incidents require separate human review, never auto-close.
                } elseif (in_array($signal, ['security_review', 'availability_review', 'gate_review'], true) && $signal !== $open) {
                    $record['open'] = $signal;
                    $record['opened_at'] = $record['observed_at'];
                } elseif ($signal === 'healthy' && $open !== null) {
                    $record['open'] = null;
                    $record['recovered_at'] = $record['observed_at'];
                }
                $state['gates'][$host] = $record;
            }

            return $state;
        });
    }

    public function mailOutcome(string $outcome): void
    {
        if (! app()->isProduction() || ! in_array($outcome, ['transport_returned', 'uncertain', 'dispatch_uncertain'], true)) {
            return;
        }
        try {
            $this->update(function (array $state) use ($outcome): array {
                $day = now()->utc()->format('Y-m-d');
                $mail = $state['mail'] ?? [];
                $mail[$day][$outcome] = min(1000000, ($mail[$day][$outcome] ?? 0) + 1);
                ksort($mail);
                $state['mail'] = array_slice($mail, -7, null, true);

                return $state;
            });
        } catch (Throwable) {
            // Monitoring must never retry, interrupt or expose a delivery attempt.
        }
    }

    public function collectDaily(): void
    {
        $queue = app(QueueInventory::class)->inspect();
        $operations = app(OperationalObservations::class)->inspect($queue);
        $push = Schema::hasColumns('push_delivery_states', ['last_result', 'updated_at'])
            ? DB::table('push_delivery_states')->where('updated_at', '>=', now()->subDay())->whereIn('last_result', ['failed', 'retry'])->count()
            : null;
        $news = Schema::hasColumns('news_sources', ['enabled', 'poll_failures'])
            ? DB::table('news_sources')->where('enabled', true)->where('poll_failures', '>', 0)->count()
            : null;
        $feed = Schema::hasColumns('news_feed_checks', ['status', 'created_at', 'source_id'])
            && Schema::hasColumns('news_sources', ['enabled'])
            ? DB::table('news_feed_checks')->join('news_sources', 'news_sources.id', '=', 'news_feed_checks.source_id')
                ->where('news_sources.enabled', true)->where('news_feed_checks.status', 'failed')
                ->where('news_feed_checks.created_at', '>=', now()->subDay())->count()
            : null;
        $managed = OneSignalActivity::readiness();
        $daily = [
            'observed_at' => now()->utc()->toIso8601String(),
            'failed_jobs' => $queue['failed'],
            'retryable_jobs' => $queue['retryable_reservations'],
            'oldest_ready_seconds' => $queue['oldest_ready_seconds'],
            'scheduler_age_seconds' => $operations['scheduler']['age_seconds'],
            'push_retry_or_failed_states' => $push,
            'onesignal_owner_activity_enabled' => $managed['owner_activity_enabled'],
            'onesignal_portals' => $managed['portals'],
            'news_sources_with_failures' => $news,
            'news_failed_checks' => $feed,
            'news_polling_active' => (bool) config('network.news_polling') && ! config('network.prelaunch'),
        ];
        $this->update(function (array $state) use ($daily): array {
            $state['daily'] = $daily;

            return $state;
        });
    }
}
