<?php

namespace App\Console\Commands;

use App\Support\PrivateOperationalMonitor;
use Illuminate\Console\Command;
use Throwable;

final class RecordOperationalMonitoring extends Command
{
    protected $signature = 'network:record-monitoring {mode : gates or daily} {--release-active}';

    protected $description = 'Store bounded operational observations privately; no external notification';

    public function handle(PrivateOperationalMonitor $monitor): int
    {
        if (! app()->isProduction() || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')) {
            return self::FAILURE;
        }
        try {
            if ($this->argument('mode') === 'gates') {
                $input = stream_get_contents(STDIN, 1025);
                if (strlen($input) > 1024) {
                    return self::FAILURE;
                }
                $signals = json_decode($input, true, 8, JSON_THROW_ON_ERROR);
                $monitor->recordGates($signals, (bool) $this->option('release-active'));
            } elseif ($this->argument('mode') === 'daily') {
                if ($this->option('release-active') || app()->isDownForMaintenance()) {
                    return self::FAILURE;
                }
                $monitor->collectDaily();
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
