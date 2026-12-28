<?php

use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use App\Support\DiscussionPhotos;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->isLocal() || ! config('network.development_hosts') || config('database.default') !== 'sqlite') {
    fwrite(STDERR, "Discussion photo fixtures require disposable local SQLite.\n");
    exit(1);
}

$author = User::factory()->withLaunchTerms()->create([
    'name' => 'Browser discussion photo author',
    'email' => 'discussion-photos@example.test',
    'password' => Hash::make('browser-discussion-photos-only'),
]);
$thread = CommunityThread::create([
    'author_id' => $author->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
    'title' => 'Discussion photo browser fixture', 'category' => 'help',
    'body' => 'The thumbnails follow this original post.',
]);
$portrait = UploadedFile::fake()->image('portrait.png', 96, 192);
$landscape = UploadedFile::fake()->image('landscape.png', 192, 96);
$thread->photos()->createMany(app(DiscussionPhotos::class)->store([$portrait, $landscape]));
$thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();

$fixtures = base_path('test-results');
if (! is_dir($fixtures)) {
    mkdir($fixtures, 0755, true);
}
copy($portrait->getRealPath(), $fixtures.'/discussion-portrait.png');
copy($landscape->getRealPath(), $fixtures.'/discussion-landscape.png');
file_put_contents($fixtures.'/discussion-photos.json', json_encode(['thread' => $thread->id], JSON_THROW_ON_ERROR));
