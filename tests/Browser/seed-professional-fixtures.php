<?php

use App\Models\Business;
use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use App\Support\PropertyPublishing;
use App\Support\PublicProperties;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('CANADAMB_SYNTHETIC_PROFESSIONAL_BROWSER') !== '1'
    || ! app()->environment('local') || ! config('network.development_hosts')
    || config('database.default') !== 'sqlite' || realpath(config('database.connections.sqlite.database')) !== realpath(database_path('database.sqlite'))
    || ! config('network.prelaunch') || config('network.public_registration_enabled') || config('network.public_indexing_enabled')) {
    throw new RuntimeException('Refusing professional fixtures outside disposable private CI.');
}

// Seed an ordinary owner advertisement using the real publication writer at
// a controlled historical clock. Keep the verified owner and authority
// timestamps consistent, without changing a stored expiry or app runtime.
$place = Location::where('slug', 'brandon')->sole();
$city = Site::where('location_id', $place->id)->sole();
$network = Site::where('code', 'network')->sole();
Carbon::setTestNow(now()->subDays(61));
try {
    $member = User::factory()->withLaunchTerms()->create([
        'name' => 'Professional Browser Member', 'email' => 'professional-browser@example.test',
        'password' => 'professional-browser-fixture-only', 'email_verified_at' => now(),
    ]);
    $expired = PropertyListing::create(['owner_id' => $member->id, 'location_id' => $place->id,
        'title' => 'Professional Browser Expiry House', 'description' => 'Synthetic owner house with a garden and bright rooms.',
        'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner',
        'price_cents' => 21000000, 'private_address' => 'PRIVATE-FIXTURE-ADDRESS']);
    if (! PropertyPublishing::submit($city, $member, $expired->id, ['version' => $expired->fresh()->contentVersion(),
        'authorization_capacity' => 'owner', 'advertising_consent' => 1, 'public_copy_confirmed' => 1, 'advertiser_eligibility' => 1])) {
        throw new RuntimeException('Historical synthetic owner publication was not approved.');
    }
    foreach ([$network, $city] as $portal) {
        if (! PublicProperties::visible($portal)->whereKey($expired->id)->exists()) {
            throw new RuntimeException('Synthetic advertisement not visible at historical clock.');
        }
    }
} finally {
    Carbon::setTestNow();
}
foreach ([$network, $city] as $portal) {
    if (PublicProperties::visible($portal)->whereKey($expired->id)->exists()) {
        throw new RuntimeException('Synthetic advertisement visible after expiry.');
    }
}
$reader = User::factory()->withLaunchTerms()->create([
    'name' => 'Professional Browser Reader', 'email' => 'professional-reader@example.test',
    'password' => 'professional-browser-fixture-only', 'email_verified_at' => now(),
]);
$business = Business::create(['slug' => 'professional-browser-business', 'name' => 'Professional Browser Business',
    'category' => 'services', 'status' => 'active']);
$business->members()->attach($member->id, ['role' => 'owner']);
$business->locations()->create(['location_id' => $place->id, 'address' => '1 Fixture Avenue']);
$properties = [];
foreach (['Professional Browser Active House', 'Professional Browser Sold House', 'Professional Browser Manual House', 'Professional Browser WebP House'] as $title) {
    $properties[] = PropertyListing::create(['owner_id' => $member->id, 'location_id' => $place->id,
        'title' => $title, 'description' => 'Synthetic house with a garden and bright rooms.',
        'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'agent',
        'price_cents' => 21000000, 'private_address' => 'PRIVATE-FIXTURE-ADDRESS'])->id;
}
$image = imagecreatetruecolor(160, 160);
imagefill($image, 0, 0, imagecolorallocate($image, 45, 110, 150));
imagepng($image, database_path('professional-browser-avatar.png'));
foreach (['landscape' => [640, 360, 100, 140, 90], 'portrait' => [360, 640, 150, 100, 65]] as $name => [$width, $height, $red, $green, $blue]) {
    $photo = imagecreatetruecolor($width, $height);
    imagefill($photo, 0, 0, imagecolorallocate($photo, $red, $green, $blue));
    imagepng($photo, database_path('professional-browser-'.$name.'.png'));
}
// An ordinary small JPEG for the existing property upload UI, independent
// of the PNG cover/reorder and empty-gallery fixtures above.
$jpeg = imagecreatetruecolor(320, 240);
imagefill($jpeg, 0, 0, imagecolorallocate($jpeg, 120, 95, 160));
if (! imagejpeg($jpeg, database_path('professional-browser-property.jpg'), 85)) {
    throw new RuntimeException('Unable to generate disposable JPEG fixture.');
}
// A separate ordinary WebP input, not a generated public thumbnail.
$webp = imagecreatetruecolor(400, 300);
imagefill($webp, 0, 0, imagecolorallocate($webp, 80, 140, 120));
if (! imagewebp($webp, database_path('professional-browser-property.webp'), 85)) {
    throw new RuntimeException('Unable to generate disposable WebP fixture.');
}
file_put_contents(database_path('professional-browser-fixtures.json'), json_encode([
    'member' => $member->id, 'reader' => $reader->id, 'business' => $business->id,
    'active' => $properties[0], 'sold' => $properties[1], 'manual' => $properties[2], 'webp' => $properties[3], 'expired' => $expired->id, 'expiry' => now()->addYear()->toDateString(),
], JSON_THROW_ON_ERROR));
echo "Disposable professional browser fixtures seeded.\n";
