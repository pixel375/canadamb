<?php

namespace App\Console\Commands;

use App\Http\Middleware\RestrictPrelaunch;
use App\Support\PushDelivery;
use App\Support\PushDevices;
use App\Support\PushSigningProfile;
use App\Support\VapidPush;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class ProvisionPushSigning extends Command
{
    protected $signature = 'network:provision-push-signing {sha} {--verify : Read-only verification}';

    protected $description = 'Provision one persistent private VAPID profile without sending notifications';

    public function handle(): int
    {
        $sha = (string) $this->argument('sha');
        if (! app()->isProduction() || ! preg_match('/^[a-f0-9]{40}$/D', $sha)
            || basename(base_path()) !== $sha || realpath(dirname(base_path(), 2).'/current') !== base_path()
            || ! config('network.prelaunch') || config('network.staging')
            || ! RestrictPrelaunch::validHash(config('network.prelaunch_password_hash'))
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || ! PushDevices::enabled() || ! config('network.push_delivery')
            || ! Schema::hasTable('push_delivery_states') || PushDelivery::enabled()
            || file_exists(dirname(base_path(), 2).'/update.pause') || app()->isDownForMaintenance()) {
            $this->error('Private signing configuration preconditions failed.');

            return self::FAILURE;
        }

        $phase = 'verification';
        try {
            if ($this->option('verify')) {
                if (! VapidPush::signingKey() || ! config('network.private_push_test') || PushDelivery::enabled()) {
                    throw new \RuntimeException('Signing verification failed.');
                }
                $this->info('Matched signing configuration verified; owner test enabled, ordinary prelaunch sender disabled.');

                return self::SUCCESS;
            }
            $phase = 'profile-inspection';
            $path = PushSigningProfile::path();
            if (file_exists($path) || is_link($path)) {
                if (! PushSigningProfile::read($path)) {
                    throw new \RuntimeException('Existing profile requires review.');
                }
                // An interrupted cache rebuild can be retried without generating keys.
                $this->info('Existing signing profile preserved.');

                return self::SUCCESS;
            }
            $present = count(array_filter(['push_public_key', 'push_private_key', 'push_subject'], fn ($key) => filled(config('network.'.$key))));
            if ($present !== 0) {
                if ($present !== 3 || ! VapidPush::signingKey()) {
                    throw new \RuntimeException('Existing signing settings require review.');
                }
                $profile = ['schema' => 1, 'mode' => 'external'];
            } else {
                if (DB::table('push_devices')->exists()) {
                    throw new \RuntimeException('Existing subscriptions require review before creating a key.');
                }
                $phase = 'key-generation';
                $profile = PushSigningProfile::generate('mailto:support@canadamb.ca');
            }
            $phase = 'profile-persistence';
            PushSigningProfile::create($path, $profile);
            $this->info('Private signing profile created without sending notifications.');

            return self::SUCCESS;
        } catch (Throwable) {
            // Do not print exceptions that might include private configuration.
            $this->error('Signing profile operation not confirmed ('.$phase.'); review before changing keys.');

            return self::FAILURE;
        }
    }
}
