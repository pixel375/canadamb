<?php

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\Marketplace;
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
// Separate fixture: the preceding authentication suite rotates its member password
// and the staged suite modifies conversation archive/read state.
$buyer = User::factory()->withLaunchTerms()->create(['name' => 'Offline QA Member', 'email' => 'offline-qa@example.test',
    'password' => 'offline-qa-password-only', 'email_verified_at' => now()]);
$seller = User::factory()->withLaunchTerms()->create(['name' => 'Offline QA Seller', 'email_verified_at' => now()]);
$listing = Listing::create(['user_id' => $seller->id, 'location_id' => $place->id,
    'title' => 'Offline QA private conversation', 'description' => 'Disposable PWA recovery fixture.',
    'category' => 'furniture', 'condition' => 'good', 'price_cents' => 1500, 'status' => 'pending']);
app(Marketplace::class)->changeStatus($listing, 'active', null);
$conversation = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
$conversation->messages()->create(['sender_id' => $seller->id, 'body' => 'Disposable offline private message.']);
$settings = app(NetworkSettings::class);
$settings->saveDraft($admin->id, fn (array $current) => array_replace($current, [
    'local_clock_enabled' => true, 'clock_format' => '24',
    'weather_enabled' => true, 'weather_key_encrypted' => Crypt::encryptString('fixture-only-not-a-provider-key'),
]));
$settings->publish($admin->id);
