<?php

namespace App\Console\Commands;

use App\Http\Middleware\RestrictPrelaunch;
use App\Support\PublicOpeningReadiness;
use App\Support\PublicOpeningTransition;
use Illuminate\Console\Command;

final class PublicOpeningState extends Command
{
    protected $signature = 'network:public-opening-state {--target= : Require a permitted cumulative phase transition}';

    protected $description = 'Print only the consistent production opening phase and independent scopes';

    public function handle(): int
    {
        $state = PublicOpeningReadiness::current();
        $phase = PublicOpeningTransition::source($state, config('mail.default'));
        if ($phase === null || ! app()->isProduction() || config('app.url') !== 'https://canadamb.ca'
            || config('network.staging') || config('app.debug') || ! RestrictPrelaunch::validHash(config('network.prelaunch_password_hash'))) {
            $this->error('Inconsistent production opening state.');

            return self::FAILURE;
        }
        $target = $this->option('target');
        if ($target !== null && (! is_string($target) || ! PublicOpeningTransition::permits($phase, $target))) {
            $this->error('Opening phases must advance in order; use reclosure to return to private.');

            return self::FAILURE;
        }
        $this->line(implode(':', [$phase, $state['network.real_estate_public_listings'] ? 'true' : 'false', $state['network.public_activity_mail'] ? 'true' : 'false']));

        return self::SUCCESS;
    }
}
