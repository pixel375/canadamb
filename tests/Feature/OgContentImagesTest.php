<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CommunityThread;
use App\Models\Listing;
use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use App\Support\ListingPhotos;
use App\Support\OgContentImages;
use App\Support\OgImageRenderer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OgContentImagesTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATIONS = [
        'database/proposed-migrations/2026_11_29_000026_create_account_restrictions.php',
        'database/proposed-migrations/2026_11_30_000028_create_property_publication_snapshots.php',
        'database/proposed-migrations/2026_11_30_000030_create_business_profile_media.php',
    ];

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => self::MIGRATIONS])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            foreach (['business_profile_media', 'property_publication_photos', 'property_publications', 'account_restrictions'] as $table) {
                DB::table($table)->delete();
            }
            $this->artisan('migrate:rollback', ['--path' => self::MIGRATIONS])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'network.media_disk' => 'local', 'network.account_restrictions' => false,
            'network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true,
        ]);
    }

    public function test_marketplace_cover_requires_a_current_public_listing_and_eligible_seller(): void
    {
        $seller = User::factory()->create();
        $listing = Listing::create([
            'user_id' => $seller->id, 'location_id' => $this->location('brandon'), 'category' => 'cars',
            'title' => 'Local vehicle', 'description' => 'Vehicle listing fixture.',
            'price_cents' => 120000, 'condition' => 'used', 'status' => 'active',
        ]);
        $listing->forceFill(['published_at' => now()->subDay(), 'expires_at' => now()->addWeek()])->save();

        $this->assertSameSourceOnBothPortals(null, 'marketplace', $listing->id);

        $cover = $this->photo('listings', 240, 480);
        $listing->media()->create(array_replace($this->photo('listings', 640, 360), ['position' => 1]));
        $photo = $listing->media()->create($cover);
        $this->assertSameSourceOnBothPortals($cover['image_path'], 'marketplace', $listing->id);

        $listing->update(['location_id' => $this->location('elkhorn')]);
        $this->assertNull($this->source('brandon', 'marketplace', $listing->id));
        $this->assertSame(Storage::disk('local')->path($cover['image_path']), $this->source('network', 'marketplace', $listing->id));
        $listing->update(['location_id' => $this->location('brandon')]);

        $privatePath = 'attachments/'.basename($cover['image_path']);
        Storage::disk('local')->copy($cover['image_path'], $privatePath);
        $photo->update(['image_path' => $privatePath]);
        $this->assertSameSourceOnBothPortals(null, 'marketplace', $listing->id);
        $photo->update(['image_path' => $cover['image_path']]);
        config(['network.media_disk' => 's3']);
        $this->assertSameSourceOnBothPortals(null, 'marketplace', $listing->id);
        config(['network.media_disk' => 'local']);

        $listing->forceFill(['published_at' => now()->addDay()])->save();
        $this->assertSameSourceOnBothPortals(null, 'marketplace', $listing->id);
        $listing->forceFill(['published_at' => now()->subDay(), 'expires_at' => now()->subSecond()])->save();
        $this->assertSameSourceOnBothPortals(null, 'marketplace', $listing->id);

        $listing->forceFill(['expires_at' => now()->addDay(), 'status' => 'removed'])->save();
        $this->assertSameSourceOnBothPortals(null, 'marketplace', $listing->id);
        $listing->update(['status' => 'active']);
        $this->restrict($seller);
        $this->assertSameSourceOnBothPortals(null, 'marketplace', $listing->id);
    }

    public function test_discussion_uses_the_first_eligible_original_and_rechecks_approval_and_author(): void
    {
        $author = User::factory()->create();
        $thread = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => $this->location('brandon'),
            'category' => 'general', 'title' => 'Three attached photos', 'body' => 'Discussion fixture.',
        ]);

        $portrait = $thread->photos()->create($this->photo('discussion-photos', 240, 480));
        $square = $thread->photos()->create(array_replace($this->photo('discussion-photos', 480, 480), ['position' => 1]));
        $landscape = $thread->photos()->create(array_replace($this->photo('discussion-photos', 640, 360), ['position' => 2]));
        $this->assertSameSourceOnBothPortals(null, 'discussions', $thread->id);

        $thread->forceFill(['status' => 'approved'])->save();
        $this->assertSameSourceOnBothPortals($portrait->image_path, 'discussions', $thread->id);
        $portraitUrls = $this->assertSharedImage('/community/'.$thread->id, 'discussions', $thread->id, $portrait->image_path);
        Storage::disk('local')->delete($portrait->image_path);
        foreach ($portraitUrls as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->assertSameSourceOnBothPortals($square->image_path, 'discussions', $thread->id);
        $this->assertSharedImage('/community/'.$thread->id, 'discussions', $thread->id, $square->image_path);
        Storage::disk('local')->put($square->image_path, 'invalid image');
        $this->assertSameSourceOnBothPortals($landscape->image_path, 'discussions', $thread->id);
        $landscapeUrls = $this->assertSharedImage('/community/'.$thread->id, 'discussions', $thread->id, $landscape->image_path);

        $thread->forceFill(['status' => 'withdrawn'])->save();
        foreach ($landscapeUrls as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->assertSameSourceOnBothPortals(null, 'discussions', $thread->id);
        $thread->forceFill(['status' => 'approved'])->save();
        $this->restrict($author);
        $this->assertSameSourceOnBothPortals(null, 'discussions', $thread->id);
        $thread->forceFill(['author_id' => null])->save();
        $this->assertSameSourceOnBothPortals(null, 'discussions', $thread->id);
    }

    public function test_property_requires_a_public_reviewed_snapshot_with_matching_photo_bytes(): void
    {
        $owner = User::factory()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $property = PropertyListing::create([
            'owner_id' => $owner->id, 'location_id' => $this->location('brandon'),
            'title' => 'Local property', 'description' => 'Property cover fixture.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 35000000,
        ]);
        $property->forceFill(['status' => 'published'])->save();
        $draftPhoto = $property->photos()->create($this->photo('property-drafts', 640, 360));
        $cover = $property->photos()->create(array_replace($this->photo('property-drafts', 480, 480), ['position' => 1]));
        DB::table('property_publications')->insert($property->only([
            'location_id', 'title', 'description', 'transaction', 'property_type', 'seller_type', 'price_cents',
        ]) + [
            'property_listing_id' => $property->id, 'reviewer_id' => $reviewer->id,
            'authority_reference' => 'fixture-approval', 'approved_at' => now(), 'expires_at' => now()->addWeek(),
        ]);
        DB::table('property_publication_photos')->insert([
            'property_listing_id' => $property->id, 'property_photo_id' => $cover->id,
            'image_path' => $cover->image_path, 'thumbnail_path' => $cover->thumbnail_path,
            'image_sha256' => $this->hash($cover->image_path), 'thumbnail_sha256' => $this->hash($cover->thumbnail_path),
        ]);

        config(['network.real_estate_public_listings' => false]);
        $this->assertSameSourceOnBothPortals(null, 'real-estate', $property->id);
        config(['network.real_estate_public_listings' => true]);
        $this->assertSameSourceOnBothPortals($cover->image_path, 'real-estate', $property->id);
        $urls = $this->assertSharedImage('/real-estate/'.$property->id, 'real-estate', $property->id, $cover->image_path);

        $path = $cover->image_path;
        $original = Storage::disk('local')->get($path);
        Storage::disk('local')->put($path, Storage::disk('local')->get($draftPhoto->image_path));
        $this->assertSameSourceOnBothPortals(null, 'real-estate', $property->id);
        Storage::disk('local')->put($path, $original);
        $this->assertSameSourceOnBothPortals($path, 'real-estate', $property->id);

        DB::table('property_publications')->where('property_listing_id', $property->id)->update(['expires_at' => now()]);
        $this->assertSameSourceOnBothPortals(null, 'real-estate', $property->id);
        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }
        DB::table('property_publications')->where('property_listing_id', $property->id)->update(['expires_at' => now()->addWeek()]);
        $property->forceFill(['status' => 'reviewed'])->save();
        $this->assertSameSourceOnBothPortals(null, 'real-estate', $property->id);
        $property->forceFill(['status' => 'published'])->save();
        $this->restrict($owner);
        $this->assertSameSourceOnBothPortals(null, 'real-estate', $property->id);
    }

    public function test_business_prefers_approved_cover_then_logo_then_gallery_on_visible_branches(): void
    {
        config(['network.business_profile_media' => true]);
        $author = User::factory()->create();
        $coverAuthor = User::factory()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $business = Business::create([
            'slug' => 'share-image-business', 'name' => 'Share image business',
            'category' => 'retail', 'status' => 'active',
        ]);
        $business->members()->attach($coverAuthor->id, ['role' => 'owner']);
        $business->members()->attach($author->id, ['role' => 'manager']);
        $branch = $business->locations()->create(['location_id' => $this->location('brandon'), 'address' => '1 Fixture Road']);

        $gallery = $this->businessPhoto($business, $author, $reviewer, 'gallery', 'approved');
        $logo = $this->businessPhoto($business, $author, $reviewer, 'logo', 'approved');
        $cover = $this->businessPhoto($business, $coverAuthor, $reviewer, 'cover', 'pending');
        $this->assertSameSourceOnBothPortals($logo->image_path, 'businesses', $business->id);
        $logos = $this->assertSharedImage('/businesses/'.$business->slug, 'businesses', $business->id, $logo->image_path);

        DB::table('business_profile_media')->where('id', $cover->id)->update(['status' => 'approved']);
        $this->assertSameSourceOnBothPortals($cover->image_path, 'businesses', $business->id);
        $this->assertSharedImage('/businesses/'.$business->slug, 'businesses', $business->id, $cover->image_path);
        foreach ($logos as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->restrict($coverAuthor);
        $this->assertSameSourceOnBothPortals($logo->image_path, 'businesses', $business->id);
        Storage::disk('local')->put($logo->image_path, Storage::disk('local')->get($gallery->image_path));
        $this->assertSameSourceOnBothPortals($gallery->image_path, 'businesses', $business->id);

        $branch->update(['location_id' => $this->location('elkhorn')]);
        $this->assertNull($this->source('brandon', 'businesses', $business->id));
        $this->assertSame(Storage::disk('local')->path($gallery->image_path), $this->source('network', 'businesses', $business->id));
        $branch->update(['location_status' => 'closed']);
        $this->assertSameSourceOnBothPortals(null, 'businesses', $business->id);
    }

    public function test_sections_without_approved_photo_sources_leave_image_selection_to_fallbacks(): void
    {
        foreach (['news', 'communities', 'events', 'messages'] as $kind) {
            $this->assertSameSourceOnBothPortals(null, $kind, 1);
        }
    }

    private function assertSharedImage(string $path, string $kind, int $id, string $source): array
    {
        $version = app(OgImageRenderer::class)->version(Storage::disk('local')->path($source));
        $this->assertNotNull($version);
        $urls = [];
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $url = $host.'/share-images/content/'.$kind.'/'.$id.'/'.$version.'.jpg';
            $this->get($host.$path)->assertOk()
                ->assertSee('<meta property="og:image" content="'.$url.'">', false)
                ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
            $image = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->baseResponse;
            $this->assertSame([1200, 630], array_slice(getimagesize($image->getFile()->getPathname()), 0, 2));
            $urls[] = $url;
        }

        return $urls;
    }

    private function photo(string $directory, int $width, int $height): array
    {
        return app(ListingPhotos::class)->store([UploadedFile::fake()->image('fixture.jpg', $width, $height)], $directory, 'local')[0];
    }

    private function businessPhoto(Business $business, User $author, User $reviewer, string $kind, string $status): object
    {
        $width = $kind === 'logo' ? 480 : 640;
        $photo = $this->photo('business-media', $width, 480);
        $id = DB::table('business_profile_media')->insertGetId([
            'business_id' => $business->id, 'author_id' => $author->id, 'reviewer_id' => $reviewer->id,
            'kind' => $kind, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
            'image_path' => $photo['image_path'], 'thumbnail_path' => $photo['thumbnail_path'],
            'image_sha256' => $this->hash($photo['image_path']), 'thumbnail_sha256' => $this->hash($photo['thumbnail_path']),
        ]);

        return DB::table('business_profile_media')->where('id', $id)->first();
    }

    private function location(string $slug): int
    {
        return Location::where('slug', $slug)->sole()->id;
    }

    private function restrict(User $user): void
    {
        DB::table('account_restrictions')->insert([
            'user_id' => $user->id, 'status' => 'suspended', 'reason' => 'spam', 'updated_at' => now(),
        ]);
    }

    private function hash(string $path): string
    {
        return hash_file('sha256', Storage::disk('local')->path($path));
    }

    private function source(string $portal, string $kind, int $id): ?string
    {
        return app(OgContentImages::class)->source(Site::where('code', $portal)->sole(), $kind, $id);
    }

    private function assertSameSourceOnBothPortals(?string $path, string $kind, int $id): void
    {
        $expected = $path === null ? null : Storage::disk('local')->path($path);
        foreach (['network', 'brandon'] as $portal) {
            $this->assertSame($expected, $this->source($portal, $kind, $id), $portal);
        }
    }
}
