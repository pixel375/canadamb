<?php

use App\Models\CommunityThread;
use App\Models\Location;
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

User::factory()->withLaunchTerms()->create([
    'email' => 'turnstile-layout@example.test',
    'password' => 'browser-turnstile-layout-only',
]);
$thread = CommunityThread::create([
    'author_id' => $owner->id,
    'location_id' => Location::where('slug', 'brandon')->sole()->id,
    'title' => 'Turnstile reply layout fixture',
    'category' => 'help',
    'body' => 'An approved discussion for checking the reply composer on both portals.',
]);
$thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
file_put_contents(base_path('test-results/turnstile-layout-thread.json'), json_encode($thread->id, JSON_THROW_ON_ERROR));
