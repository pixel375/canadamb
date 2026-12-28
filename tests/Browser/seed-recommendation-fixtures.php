<?php

use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\ListingPhotos;
use App\Support\Marketplace;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('local') || ! config('network.development_hosts') || config('database.default') !== 'sqlite') {
    fwrite(STDERR, "Refusing to seed recommendations outside disposable SQLite QA.\n");
    exit(1);
}

// Use distinct categories and remove all prior listings from the public
// selection in these categories only on this disposable database.
$categories = ['gaming', 'collectibles', 'pets'];
if (Listing::whereIn('category', $categories)->exists()) {
    fwrite(STDERR, "Recommendation fixture categories must be unused.\n");
    exit(1);
}
$owner = User::factory()->withLaunchTerms()->create();
$brandon = Location::where('slug', 'brandon')->sole();
$make = function (string $title, string $category, bool $photo = false, array $attributes = [], string $condition = 'good') use ($owner, $brandon): Listing {
    $item = Listing::create([
        'user_id' => $owner->id, 'location_id' => $brandon->id,
        'title' => $title, 'description' => 'Disposable recommendation layout fixture.',
        'category' => $category, 'condition' => $condition, 'price_cents' => 1000, 'status' => 'pending',
        'attributes' => $attributes,
    ]);
    if ($photo) {
        $item->media()->createMany(app(ListingPhotos::class)->store([
            UploadedFile::fake()->image('recommendation.jpg', 320, 200),
            UploadedFile::fake()->image('recommendation-second.jpg', 200, 320),
        ]));
    }
    app(Marketplace::class)->changeStatus($item, 'active', null);

    return $item;
};
$single = $make('QA sparse recommendation anchor', 'gaming', true, ['brand' => 'QA console maker', 'platform' => 'QA portable platform']);
$make('QA sparse recommendation no photo', 'gaming', false, ['brand' => 'QA hidden card brand']);
$multiple = $make('QA populated recommendation anchor', 'collectibles');
for ($i = 1; $i <= 4; $i++) {
    $title = 'QA populated recommendation '.$i;
    $make($i === 2 ? $title.' '.str_repeat('W', 80) : $title, 'collectibles', $i === 1);
}
$nearby = $make('QA nearby recommendation anchor', 'pets', condition: '');
file_put_contents(base_path('test-results/recommendation-fixtures.json'), json_encode([
    'single' => $single->id, 'multiple' => $multiple->id, 'nearby' => $nearby->id,
], JSON_THROW_ON_ERROR));
