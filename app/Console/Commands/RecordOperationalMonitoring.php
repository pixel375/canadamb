<?php

namespace App\Console\Commands;

use App\Support\PrivateOperationalMonitor;
use App\Support\PublicOpeningReadiness;
use App\Support\PublicOpeningTransition;
use Illuminate\Console\Command;
use Throwable;

final class RecordOperationalMonitoring extends Command
{
    protected $signature = 'network:record-monitoring {mode : gates, daily or freshness} {--release-active}';

    protected $description = 'Store bounded operational observations privately; no external notification';

    public function handle(PrivateOperationalMonitor $monitor): int
    {
        if (! app()->isProduction() || config('network.staging') || config('app.debug') || config('app.url') !== 'https://canadamb.ca') {
            return self::FAILURE;
        }
        try {
            $path = dirname(base_path(), 2).'/opening-boundary.json';
            $boundary = PublicOpeningTransition::readBoundary($path);
            $state = PublicOpeningReadiness::current();
            $phase = PublicOpeningTransition::source($state, config('mail.default'));
            if ($phase === null || ($boundary === null && $phase !== 'private')) {
                return self::FAILURE;
            }
            if ($boundary !== null && ($boundary['stage'] !== 'stable' || ! PublicOpeningTransition::allowsTraffic($boundary, $state, config('mail.default'), 'GET', time()))) {
                return self::FAILURE;
            }
            if ($this->argument('mode') === 'gates') {
                $input = stream_get_contents(STDIN, 16385);
                if (strlen($input) > 16384) {
                    return self::FAILURE;
                }
                $signals = json_decode($input, true, 8, JSON_THROW_ON_ERROR);
                if (array_keys($signals) === ['started', 'phases']) {
                    $started = $signals['started'];
                    if (! is_int($started) || $started > time() || $started < time() - 600
                        || array_keys($signals['phases']) !== PublicOpeningTransition::PHASES) {
                        return self::FAILURE;
                    }
                    // A boundary transition after sampling began makes both samples
                    // ambiguous. Do not record a false incident from another phase.
                    if ($boundary !== null && filemtime($path) >= $started) {
                        return self::SUCCESS;
                    }
                    $signals = $signals['phases'][$phase];
                } elseif ($phase !== 'private') {
                    return self::FAILURE;
                }
                $monitor->recordGates($signals, (bool) $this->option('release-active'));
            } elseif ($this->argument('mode') === 'daily') {
                if ($this->option('release-active') || app()->isDownForMaintenance()) {
                    return self::FAILURE;
                }
                $monitor->collectDaily();
            } elseif ($this->argument('mode') === 'freshness') {
                if (! app()->isDownForMaintenance()) {
                    $monitor->checkFreshness();
                }

                return self::SUCCESS;
            } else {
                return self::FAILURE;
            }
        } catch (Throwable) {
            return self::FAILURE;
        }

        // Public Actions output never includes a signal, count or private record.
        $this->info('Private monitoring receipt recorded.');

        return self::SUCCESS;
    }
}
