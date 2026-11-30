<?php

use App\Models\Location;
use App\Models\User;
use App\Support\NetworkSettings;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! config('network.development_hosts') || config('database.default') !== 'sqlite' || getenv('GITHUB_ACTIONS') !== 'true') {
    fwrite(STDERR, "Refusing to configure utilities outside isolated browser CI.\n");
    exit(1);
}
$place = Location::where('slug', 'brandon')->sole();
$place->update(['latitude' => 49.84, 'longitude' => -99.95]);
$admin = User::where('email', 'browser-admin@example.test')->sole();
$settings = app(NetworkSettings::class);
$settings->saveDraft($admin->id, fn (array $current) => array_replace($current, [
    'local_clock_enabled' => true, 'clock_format' => '24',
    'weather_enabled' => true, 'weather_key_encrypted' => Crypt::encryptString('fixture-only-not-a-provider-key'),
]));
$settings->publish($admin->id);
