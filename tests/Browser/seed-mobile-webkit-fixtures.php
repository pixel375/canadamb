<?php

/**
 * Disposable WebKit QA fixtures. Never seed these into a live site.
 */

use App\Models\Business;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\Marketplace;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->isLocal() || ! config('network.development_hosts') || ! config('network.prelaunch') || config('database.default') !== 'sqlite') {
    fwrite(STDERR, "Refusing to seed WebKit fixtures outside isolated local SQLite private QA.\n");
    exit(1);
}

$member = User::factory()->withLaunchTerms()->create([
    'name' => 'WebKit QA Member',
    'email' => 'webkit-member@example.test',
    'password' => 'webkit-qa-password-only',
    'email_verified_at' => now(),
]);
$seller = User::factory()->withLaunchTerms()->create(['name' => 'WebKit QA Seller']);
$listing = Listing::create([
    'user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
    'title' => 'WebKit QA bookshelf', 'description' => 'Disposable private browser fixture.',
    'category' => 'furniture', 'condition' => 'good', 'price_cents' => 4500, 'status' => 'pending',
]);
app(Marketplace::class)->changeStatus($listing, 'active', null);
$thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $member->id, 'seller_id' => $seller->id]);
$thread->messages()->create(['sender_id' => $seller->id, 'body' => 'WebKit private inbox fixture.']);

foreach (['unclaimed', 'claimed'] as $status) {
    $profile = Business::create([
        'slug' => 'webkit-'.$status, 'name' => ucfirst($status).' WebKit workshop',
        'category' => 'services', 'status' => 'active', 'description' => 'A disposable directory fixture.',
        'hours' => 'Mon–Fri 9 a.m.–noon, 1–5 p.m.; Sat: closed; Sun: unavailable',
    ]);
    $profile->locations()->create(['location_id' => $listing->location_id, 'address' => '10 Fixture Lane']);
    if ($status === 'claimed') {
        $profile->members()->attach($member->id, ['role' => 'owner']);
    }
}

$multi = Business::create([
    'slug' => 'webkit-location-contacts', 'name' => 'Location contacts WebKit workshop',
    'category' => 'services', 'status' => 'active', 'description' => 'A disposable directory fixture.',
    'hours' => 'Monday 9 am–5 pm', 'phone' => '204-555-0100',
]);
$multi->locations()->create(['location_id' => $listing->location_id, 'address' => '20 Fixture Lane']);
$multi->locations()->create(['location_id' => $listing->location_id, 'address' => '30 Fixture Lane',
    'hours' => 'Monday closed', 'phone' => '204-555-0101']);

$source = DB::table('business_sources')->insertGetId([
    'name' => 'WebKit profile fixture source', 'license' => 'Disposable test fixture', 'url' => 'https://example.test/source',
]);
$additional = Business::create(['name' => 'Separate Westman workshop', 'slug' => 'webkit-separate-workshop', 'category' => 'services', 'status' => 'active']);
$additional->locations()->create(['location_id' => $listing->location_id, 'address' => '80 Fixture Lane',
    'source_id' => $source, 'external_key' => 'webkit-separate-location', 'location_status' => 'imported_address']);
