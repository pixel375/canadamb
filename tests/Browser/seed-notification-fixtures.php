<?php

/**
 * Disposable Chromium QA data. This script runs only in the isolated GitHub
 * Actions SQLite application; no fixture user or authentication shortcut is
 * published with the website.
 */

use App\Models\Business;
use App\Models\CommunityEvent;
use App\Models\CommunityThread;
use App\Models\Conversation;
use App\Models\JobPosting;
use App\Models\Listing;
use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\User;
use App\Support\CommunitySuggestions;
use App\Support\CustomCommunities;
use App\Support\EventDiscussions;
use App\Support\EventSeriesIdentity;
use App\Support\ListingPhotos;
use App\Support\Marketplace;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (app()->environment('local') === false || (bool) config('network.development_hosts') === false || config('database.default') !== 'sqlite') {
    fwrite(STDERR, "Refusing to seed browser fixtures outside isolated local SQLite QA.\n");
    exit(1);
}

$member = User::factory()->withLaunchTerms()->create([
    'name' => 'Browser QA Member',
    'email' => 'browser-notifications@example.test',
    'password' => 'browser-qa-password-only',
    'email_verified_at' => now(),
]);
$author = User::factory()->withLaunchTerms()->create(['name' => 'Community QA Volunteer']);
$brandon = Location::where('slug', 'brandon')->sole();

$thread = CommunityThread::create([
    'author_id' => $author->id,
    'location_id' => $brandon->id,
    'title' => 'Community garden neighbours',
    'category' => 'general',
    'body' => 'Planning a community garden and neighbour volunteer meetup.',
]);
$thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();

DB::table('community_thread_follows')->insert([
    'thread_id' => $thread->id, 'user_id' => $member->id, 'created_at' => now(),
]);

foreach ([
    ['Welcome to the new community garden project.', null],
    ['Bring your favourite gardening ideas to the local event.', now()->subDay()],
] as [$body, $readAt]) {
    $reply = $thread->replies()->create(['author_id' => $author->id, 'body' => $body]);
    $reply->forceFill(['status' => 'approved'])->save();
    DB::table('community_notifications')->insert([
        'user_id' => $member->id,
        'reply_id' => $reply->id,
        'read_at' => $readAt,
        'created_at' => now(),
    ]);
}

// Pending replies must remain invisible even if a notification record exists.
$pending = $thread->replies()->create([
    'author_id' => $author->id,
    'body' => 'Private unpublished reply that browser QA must never show.',
]);
DB::table('community_notifications')->insert([
    'user_id' => $member->id,
    'reply_id' => $pending->id,
    'created_at' => now(),
]);

User::factory()->withLaunchTerms()->create([
    'name' => 'Browser QA Administrator',
    'email' => 'browser-admin@example.test',
    'password' => 'browser-qa-admin-password-only',
    'email_verified_at' => now(),
    'role' => 'super_admin',
]);

CommunityThread::create([
    'author_id' => $member->id,
    'location_id' => $brandon->id,
    'title' => 'Pending local garden discussion for moderation',
    'category' => 'general',
    'body' => 'A pending discussion visible only to its author and moderators.',
]);

$listing = Listing::create([
    'user_id' => $author->id, 'location_id' => $brandon->id,
    'title' => 'Browser QA oak bookshelf', 'description' => 'A solid oak bookshelf for testing saved listings and messaging.',
    'category' => 'furniture', 'condition' => 'good', 'price_cents' => 4500, 'status' => 'pending',
]);
app(Marketplace::class)->changeStatus($listing, 'active', null);
DB::table('listing_favourites')->insert(['user_id' => $member->id, 'listing_id' => $listing->id]);
$conversation = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $member->id, 'seller_id' => $author->id]);
// Older outgoing history does not change the fixture's incoming unread count.
for ($index = 1; $index <= 34; $index++) {
    $conversation->messages()->create(['sender_id' => $member->id, 'body' => sprintf('History fixture %03d', $index)]);
}
$conversation->messages()->create(['sender_id' => $author->id, 'body' => 'The oak bookshelf is still available.']);

// Independent ordinary seller and unused active listing for the integrated buyer journey.
$journeySeller = User::factory()->withLaunchTerms()->create([
    'name' => 'Browser QA Marketplace Seller',
    'email' => 'browser-marketplace-seller@example.test',
    'password' => 'browser-qa-seller-password-only',
    'email_verified_at' => now(),
]);
$journeyListing = Listing::create([
    'user_id' => $journeySeller->id, 'location_id' => $brandon->id,
    'title' => 'Browser QA buyer journey cabinet', 'description' => 'Disposable active cabinet for ordinary inquiry and sale acceptance.',
    'category' => 'furniture', 'condition' => 'good', 'price_cents' => 6500, 'status' => 'pending',
]);
app(Marketplace::class)->changeStatus($journeyListing, 'active', null);

$ownedListing = Listing::create([
    'user_id' => $member->id, 'location_id' => $brandon->id,
    'title' => 'Browser QA private photo editor', 'description' => 'A private listing with two existing photos.',
    'category' => 'furniture', 'condition' => 'good', 'price_cents' => 3500, 'status' => 'pending',
]);
$ownedListing->media()->createMany(app(ListingPhotos::class)->store([
    UploadedFile::fake()->image('first.jpg', 200, 200),
    UploadedFile::fake()->image('second.jpg', 200, 200),
]));

Listing::create([
    'user_id' => $member->id, 'location_id' => $brandon->id,
    'title' => 'Browser QA expired selection fixture', 'description' => 'Private expired listing for bulk selection controls.',
    'category' => 'furniture', 'condition' => 'good', 'price_cents' => 3000, 'status' => 'expired',
]);

$property = PropertyListing::create([
    'owner_id' => $member->id, 'location_id' => $brandon->id,
    'title' => 'Browser QA private property gallery', 'description' => 'A disposable private property with two photos.',
    'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000,
]);
$property->photos()->createMany(app(ListingPhotos::class)->store([
    UploadedFile::fake()->image('property-first.jpg', 320, 200),
    UploadedFile::fake()->image('property-second.jpg', 200, 320),
], 'property-drafts', 'local'));

foreach (['One', 'Two'] as $suffix) {
    Listing::create([
        'user_id' => $author->id, 'location_id' => $brandon->id,
        'title' => 'Selected browser moderation '.$suffix, 'description' => 'A disposable private moderation fixture.',
        'category' => 'furniture', 'condition' => 'good', 'price_cents' => 1200, 'status' => 'pending',
    ]);
}

$unclaimed = Business::create(['slug' => 'browser-qa-unclaimed-ownership', 'name' => 'Browser QA unclaimed ownership fixture', 'category' => 'services', 'status' => 'active']);
$unclaimed->locations()->create(['location_id' => $brandon->id, 'address' => '2 QA Street']);
$business = Business::create(['slug' => 'browser-qa-team', 'name' => 'Browser QA Team', 'category' => 'services', 'status' => 'active']);
$business->members()->attach($member->id, ['role' => 'owner']);
$branch = $business->locations()->create(['location_id' => $brandon->id, 'address' => '1 QA Street']);
JobPosting::create([
    'business_location_id' => $branch->id, 'author_id' => $member->id,
    'title' => 'Browser QA technician', 'description' => 'A sample technician role for the browser suite.',
    'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/careers',
    'closing_on' => today()->addWeek()->toDateString(),
]);
User::factory()->withLaunchTerms()->create(['name' => 'Browser QA Teammate', 'email' => 'team-qa@example.test']);

// These fixtures are only used by the integrated-feature browser suite.
// Baseline QA deliberately has no reviewed community or event tables.
if (CommunitySuggestions::enabled() && EventDiscussions::enabled() && EventSeriesIdentity::enabled()) {
    // Ordinary discovery fixtures use Manitoba calendar dates and the existing
    // date-only semantics. No real event, external source or delivery.
    $today = now('America/Winnipeg')->startOfDay();
    $saturday = $today->isSunday() ? $today->copy()->subDay() : $today->copy()->addDays(6 - $today->dayOfWeekIso);
    $rural = CustomCommunities::useName(null, 'Discovery Rural Fixture');
    foreach ([$brandon, Location::where('slug', 'winnipeg')->sole(), $rural] as $town) {
        $event = CommunityEvent::create([
            'author_id' => $author->id, 'location_id' => $town->id,
            'title' => 'Browser discovery weekend '.$town->name,
            'body' => 'An ordinary disposable community event for discovery acceptance.',
            'category' => 'community', 'organizer' => 'Fixture organizers', 'venue' => 'Community hall',
            'starts_at' => $saturday->copy()->utc()->format('Y-m-d H:i:s'),
            'ends_at' => $saturday->copy()->addDays(2)->utc()->format('Y-m-d H:i:s'), 'date_only' => true,
        ]);
        $event->forceFill(['status' => 'approved'])->save();
        EventDiscussions::create($event);
        EventDiscussions::linkedThread($event)->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
    }

    // Existing approved recurring series for the organizer lifecycle, independent of creation QA.
    $seriesKey = EventSeriesIdentity::newKey(3);
    foreach ([1 => -7, 2 => 21, 3 => 28] as $position => $offset) {
        $date = $today->copy()->addDays($offset)->setTime(10, 0);
        $occurrence = CommunityEvent::create([
            'author_id' => $member->id, 'location_id' => $brandon->id,
            'title' => 'Browser QA recurring organizer workshop',
            'body' => 'Disposable recurring workshop for single-occurrence editing acceptance.',
            'category' => 'community', 'organizer' => 'Fixture organizers', 'venue' => 'Fixture workshop hall',
            'starts_at' => $date->copy()->utc()->format('Y-m-d H:i:s'),
            'ends_at' => $date->copy()->addHour()->utc()->format('Y-m-d H:i:s'), 'date_only' => false,
        ]);
        $occurrence->forceFill(['status' => 'approved'])->save();
        EventSeriesIdentity::record($occurrence->id, $seriesKey, $position, 3, 'weekly');
    }
}

echo "Disposable authenticated notification, marketplace, messaging and administrator fixtures seeded.\n";
