<?php

namespace App\Console\Commands;

use App\Support\PublicOpeningReadiness;
use Illuminate\Console\Command;

final class PublicOpeningCheck extends Command
{
    protected $signature = 'network:public-opening-check
        {--phase= : Explicit target: browse, signup or indexing}
        {--include-property : Include independently approved real estate and bookmarks}
        {--include-activity-email : Include independently approved ordinary activity email}
        {--active : Verify that the actual configuration matches the selected phase}';

    protected $description = 'Assess or verify an explicitly selected public opening phase without activating anything';

    public function handle(PublicOpeningReadiness $opening): int
    {
        $phase = $this->option('phase');
        if (! is_string($phase) || ! array_key_exists($phase, PublicOpeningReadiness::PHASES)) {
            $this->error('Select an explicit opening phase: browse, signup or indexing.');

            return self::FAILURE;
        }

        $report = $opening->inspect($phase, (bool) $this->option('include-property'), (bool) $this->option('include-activity-email'), (bool) $this->option('active'));
        $this->line(json_encode($report, JSON_THROW_ON_ERROR));

        return $report['technical_checks_passed'] ? self::SUCCESS : self::FAILURE;
    }
}
