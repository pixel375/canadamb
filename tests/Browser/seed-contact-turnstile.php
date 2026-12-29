<?php

use App\Models\Site;
use App\Models\User;
use App\Support\NetworkSettings;
use App\Support\Turnstile;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->isLocal() || ! config('network.development_hosts') || config('database.default') !== 'sqlite'
    || config('turnstile.secret_key') !== '1x0000000000000000000000000000000AA') {
    fwrite(STDERR, "Contact browser fixtures require local SQLite and the Cloudflare test secret.\n");
    exit(1);
}

$key = '1x00000000000000000000AA';
$profile = app(Turnstile::class)->credentialProfile($key);
Site::where('code', 'network')->update(['contact_email' => 'browser-support@example.test']);
$owner = User::factory()->create(['role' => 'super_admin']);
app(NetworkSettings::class)->savePublished($owner->id, fn (array $current) => array_replace($current, [
    'turnstile' => ['site_key' => $key, 'enabled' => true, 'groups' => ['contact' => true, 'community' => true, 'reports' => true], 'profile' => $profile],
]));
