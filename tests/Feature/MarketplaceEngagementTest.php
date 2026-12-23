<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\Marketplace;
use App\Support\MessageSubmission;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplaceEngagementTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_listing_detail_skips_unused_buyer_queries_without_bypassing_blocks(): void
    {
        $buyer = User::factory()->withLaunchTerms()->create();
        $seller = User::factory()->withLaunchTerms()->create();
        $item = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Buyer actions fixture', 'description' => 'A private message fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'pending']);
        app(Marketplace::class)->changeStatus($item, 'active', null);
        $path = '/marketplace/'.$item->id;
        $hosts = ['https://canadamb.ca', 'https://brandonmb.ca'];
        $queriesFor = fn (string $table) => collect(DB::getQueryLog())->filter(function (array $query) use ($table) {
            $sql = strtolower(str_replace(['"', chr(96)], '', $query['query']));

            return str_contains($sql, 'from '.$table);
        });
        DB::enableQueryLog();
        try {
            foreach ($hosts as $host) {
                DB::flushQueryLog();
                $this->actingAs($seller)->get($host.$path)->assertOk()
                    ->assertSee('Edit listing')->assertDontSee('Message the seller')->assertDontSee('Report listing');
                foreach (['listing_favourites', 'listing_reports', 'user_blocks'] as $table) {
                    $this->assertCount(0, $queriesFor($table), 'Seller detail must skip unused buyer query: '.$table);
                }
            }
            DB::table('user_blocks')->insert(['user_id' => $seller->id, 'blocked_id' => $buyer->id]);
            foreach ($hosts as $host) {
                DB::flushQueryLog();
                $this->actingAs($buyer)->get($host.$path)->assertOk()
                    ->assertSee('New messages are unavailable between these accounts.')
                    ->assertDontSee('Message the seller')->assertSee('Save listing')->assertSee('Report listing');
                $this->assertCount(1, $queriesFor('user_blocks'));
            }
            $thread = Conversation::create(['listing_id' => $item->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
            $thread->messages()->create(['sender_id' => $buyer->id, 'body' => 'Existing conversation fixture.']);
            foreach ($hosts as $host) {
                DB::flushQueryLog();
                $this->get($host.$path)->assertOk()->assertSee('Continue conversation')
                    ->assertDontSee('Message the seller');
                $this->assertCount(0, $queriesFor('user_blocks'), 'Existing conversation link does not need a display-only block check.');
                $this->get($host.'/account/messages/'.$thread->id)->assertOk()->assertSee('New messages are blocked for this conversation.');
                $this->post($host.'/account/messages/'.$thread->id, ['body' => 'Blocked reply'])->assertForbidden();
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_marketplace_first_contact_submission_is_scoped_and_replay_safe(): void
    {
        $buyer = User::factory()->withLaunchTerms()->create();
        $seller = User::factory()->withLaunchTerms()->create();
        $item = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'First contact fixture', 'description' => 'A private message fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'pending']);
        app(Marketplace::class)->changeStatus($item, 'active', null);
        $path = '/marketplace/'.$item->id.'/message';
        $url = 'https://brandonmb.ca'.$path;
        $page = $this->actingAs($buyer)->get('https://brandonmb.ca/marketplace/'.$item->id)->assertOk();
        $this->assertSame(1, preg_match('/name="submission" value="([^"]+)"/', $page->getContent(), $match));
        $data = ['body' => 'Is it available?', 'submission' => $match[1]];
        $this->post($url, $data)->assertRedirect();
        $thread = Conversation::sole();
        $this->post($url, $data)->assertRedirect('/account/messages/'.$thread->id);
        $this->assertDatabaseCount('messages', 1);
        $this->postJson($url, array_replace($data, ['body' => 'Changed question']))->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->postJson('https://brandonmb.ca/account/messages/'.$thread->id, $data)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $fresh = MessageSubmission::issue($buyer->id, MessageSubmission::inquiryScope($path, $seller->id));
        $this->post($url, array_replace($data, ['submission' => $fresh]))->assertRedirect();
        $this->assertDatabaseCount('messages', 2);
        $this->actingAs(User::factory()->withLaunchTerms()->create())->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_chat_history_cursor_stays_stable_when_new_messages_arrive(): void
    {
        $buyer = User::factory()->withLaunchTerms()->create();
        $seller = User::factory()->withLaunchTerms()->create();
        $stranger = User::factory()->withLaunchTerms()->create();
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Cursor history fixture', 'description' => 'A private conversation fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addDay()])->save();
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        for ($index = 1; $index <= 35; $index++) {
            $thread->messages()->create(['sender_id' => $seller->id, 'body' => sprintf('History message %03d.', $index)]);
        }
        $url = 'https://brandonmb.ca/account/messages/'.$thread->id;
        $page = $this->actingAs($buyer)->get($url)->assertOk()->assertSee('History message 006.')->assertDontSee('History message 005.');
        $older = $page->viewData('messages')->nextPageUrl();
        $this->assertNotNull($older);
        $lastRead = $thread->fresh()->buyer_last_read_id;
        $thread->messages()->create(['sender_id' => $seller->id, 'body' => 'A newly arrived private message.']);
        $this->get($older)->assertOk()->assertSee('History message 001.')->assertSee('History message 005.')
            ->assertDontSee('History message 006.')->assertDontSee('A newly arrived private message.');
        $this->assertEquals($lastRead, $thread->fresh()->buyer_last_read_id);
        $this->get($url.'?history='.rtrim(strtr(base64_encode('{}'), '+/', '-_'), '='))->assertNotFound();
        $this->actingAs($stranger)->get($older)->assertNotFound();
        $this->actingAs($buyer)->get($url)->assertOk()->assertSee('A newly arrived private message.');
    }

    public function test_bulk_bookmark_cleanup_preserves_active_and_other_portal_items(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        foreach ([['brandon', 'sold'], ['brandon', 'active'], ['winnipeg', 'sold']] as [$place, $status]) {
            $item = Listing::create(['user_id' => $other->id, 'location_id' => Location::where('slug', $place)->sole()->id,
                'title' => 'Saved '.$place.' '.$status, 'description' => 'A saved listing fixture.', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 100, 'status' => $status]);
            $item->forceFill(['expires_at' => now()->addWeek(), 'published_at' => now()])->save();
            foreach ([$member, $other] as $user) {
                DB::table('listing_favourites')->insert(['user_id' => $user->id, 'listing_id' => $item->id]);
            }
        }
        $url = 'https://brandonmb.ca/account/saved/clear-unavailable';
        $this->actingAs($member)->post($url)->assertSessionHasErrors('confirm_remove');
        $this->post($url, ['confirm_remove' => '1', 'q' => '0', 'sort' => 'price-high'])->assertRedirect('/account/saved?q=0&sort=price-high');
        $removed = Listing::where('title', 'Saved brandon sold')->sole();
        $this->assertDatabaseMissing('listing_favourites', ['user_id' => $member->id, 'listing_id' => $removed->id]);
        $this->assertSame(2, DB::table('listing_favourites')->where('user_id', $member->id)->count());
        $this->assertSame(3, DB::table('listing_favourites')->where('user_id', $other->id)->count());
        $rural = Listing::where('title', 'Saved winnipeg sold')->sole();
        $active = Listing::where('title', 'Saved brandon active')->sole();
        $this->get('https://brandonmb.ca/account/saved?location%5B%5D=invalid')->assertOk()->assertSee($active->title);
        $this->delete('https://brandonmb.ca/marketplace/'.$rural->id.'/save')->assertRedirect('/account/saved');
        $this->assertDatabaseHas('listing_favourites', ['user_id' => $member->id, 'listing_id' => $rural->id]);
        $this->delete('https://canadamb.ca/marketplace/'.$rural->id.'/save', ['q' => '0', 'category' => 'furniture'])->assertRedirect('/account/saved?q=0&category=furniture');
        $this->assertDatabaseMissing('listing_favourites', ['user_id' => $member->id, 'listing_id' => $rural->id]);
        $this->assertDatabaseHas('listing_favourites', ['user_id' => $other->id, 'listing_id' => $rural->id]);
    }

    public function test_saved_items_preserve_temporary_browsing_scope_without_filtering_ownership(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $seller = User::factory()->withLaunchTerms()->create();
        $item = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'winnipeg')->sole()->id,
            'title' => 'Saved scope fixture', 'description' => 'A listing saved outside the temporary browsing community.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $item->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        $this->actingAs($member)->withCookie('canadamb_community', 'winnipeg');
        $this->post('https://canadamb.ca/marketplace/'.$item->id.'/save?browse=brandon')
            ->assertRedirect('/account/saved?browse=brandon');
        $this->get('https://canadamb.ca/account/saved?browse=brandon')->assertOk()
            ->assertSee('Saved scope fixture')
            ->assertSee('href="/marketplace?location=brandon"', false)
            ->assertSee('href="/account/saved-jobs?browse=brandon"', false)
            ->assertSee('name="browse" value="brandon"', false)
            ->assertSee('action="/marketplace/'.$item->id.'/save?browse=brandon"', false);
        $this->get('https://brandonmb.ca/account/saved?browse=winnipeg')->assertOk()->assertDontSee('Saved scope fixture');
        $this->delete('https://brandonmb.ca/marketplace/'.$item->id.'/save?browse=winnipeg')->assertRedirect('/account/saved');
        $this->assertDatabaseHas('listing_favourites', ['user_id' => $member->id, 'listing_id' => $item->id]);
        $this->delete('https://canadamb.ca/marketplace/'.$item->id.'/save?browse=', ['q' => '0'])
            ->assertRedirect('/account/saved?q=0&browse=');
        $this->get('https://canadamb.ca/account/saved-jobs?browse=')->assertOk()
            ->assertSee('href="/jobs?location="', false)
            ->assertSee('href="/account/saved?browse="', false);
        $this->get('https://canadamb.ca/marketplace')->assertRedirect('/marketplace?location=winnipeg');
    }

    public function test_listing_photo_access_follows_listing_visibility_and_does_not_leak_a_rural_photo(): void
    {
        Storage::fake('local');
        $seller = User::factory()->withLaunchTerms()->create();
        $rural = Location::where('slug', 'elkhorn')->sole();
        $this->actingAs($seller)->post('https://canadamb.ca/marketplace', [
            'title' => 'Rural patio set', 'description' => 'Comes with chairs.', 'category' => 'furniture',
            'condition' => 'good', 'price' => '25', 'location_id' => $rural->id,
            'photos' => [UploadedFile::fake()->image('private.jpg', 750, 450)],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $item = Listing::sole();
        $photo = $item->media()->sole();
        Storage::disk('local')->assertExists([$photo->image_path, $photo->thumbnail_path]);
        $path = "/marketplace/$item->id/photo/$photo->id";
        $this->actingAs(User::factory()->withLaunchTerms()->create())->get('https://canadamb.ca'.$path)->assertNotFound();
        $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'network_admin']))
            ->post("https://canadamb.ca/admin/moderation/$item->id", ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->actingAs(User::factory()->withLaunchTerms()->create())->get('https://canadamb.ca'.$path)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $absolute = Storage::disk('local')->path($photo->image_path);
        rename($absolute, $absolute.'.original');
        symlink($absolute.'.original', $absolute);
        try {
            $this->get('https://canadamb.ca'.$path)->assertNotFound();
        } finally {
            unlink($absolute);
            rename($absolute.'.original', $absolute);
        }
        $this->get("https://canadamb.ca/marketplace/$item->id")
            ->assertOk()
            ->assertSee('data-listing-gallery', false)
            ->assertSee('data-gallery-dialog', false)
            ->assertSee('src="'.$path.'"', false)
            ->assertSee('href="'.$path.'"', false);
        $this->get('https://canadamb.ca/marketplace?view=all')
            ->assertOk()
            ->assertSee('aria-label="View Rural patio set"', false)
            ->assertSee('href="/marketplace/'.$item->id.'?from_marketplace%5Bview%5D=all"', false);
        $this->get("https://canadamb.ca/marketplace/$item->id?from_marketplace%5Bview%5D=all")->assertOk()
            ->assertViewHas('browseReturn', '/marketplace?view=all')
            ->assertSee('src="'.$path.'"', false);
        $this->get('https://brandonmb.ca'.$path)->assertNotFound();
    }

    public function test_multiple_photos_keep_full_resolution_and_can_be_replaced_on_edit(): void
    {
        Storage::fake('local');
        $seller = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $brandon = Location::where('slug', 'brandon')->sole();

        $this->actingAs($seller)->post('https://brandonmb.ca/marketplace', [
            'title' => 'Two photos of a desk',
            'description' => 'A desk with two original pictures.',
            'category' => 'furniture',
            'condition' => 'good',
            'price' => '80',
            'photos' => [
                UploadedFile::fake()->image('portrait.jpg', 800, 1200),
                UploadedFile::fake()->image('landscape.jpg', 1200, 800),
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item = Listing::sole();
        $this->assertSame($brandon->id, $item->location_id);
        $images = $item->media()->get();
        $this->assertCount(2, $images);
        $this->assertSame([0, 1], $images->pluck('position')->all());
        foreach ($images as $photo) {
            Storage::disk('local')->assertExists([$photo->image_path, $photo->thumbnail_path]);
        }

        // Both full-size originals and small thumbnails are generated. The
        // portrait's full image must not be reduced to the 480px thumbnail.
        $full = getimagesizefromstring(Storage::disk('local')->get($images[0]->image_path));
        $thumbnail = getimagesizefromstring(Storage::disk('local')->get($images[0]->thumbnail_path));
        $this->assertSame([800, 1200], array_slice($full, 0, 2));
        $this->assertSame([320, 480], array_slice($thumbnail, 0, 2));

        $this->actingAs($admin)->post("https://canadamb.ca/admin/moderation/$item->id", ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->get("https://brandonmb.ca/marketplace/$item->id")
            ->assertOk()
            ->assertSee("src=\"/marketplace/$item->id/photo/{$images[0]->id}\"", false)
            ->assertSee("src=\"/marketplace/$item->id/thumbnail/{$images[1]->id}\"", false)
            ->assertSee('View photo 2 of 2 larger', false);

        $this->actingAs($seller)->put("https://brandonmb.ca/account/listings/$item->id", [
            'version' => $item->fresh()->reviewVersion(),
            'title' => 'Desk with updated photo',
            'description' => 'Updated photo shows the entire desk.',
            'category' => 'furniture',
            'condition' => 'good',
            'price' => '80',
            'photos' => [UploadedFile::fake()->image('replacement.jpg', 900, 600)],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $item->refresh();
        $replacement = $item->media()->sole();
        $this->assertNotEquals($images[0]->id, $replacement->id);
        Storage::disk('local')->assertExists([$replacement->image_path, $replacement->thumbnail_path]);
        foreach ($images as $old) {
            Storage::disk('local')->assertMissing([$old->image_path, $old->thumbnail_path]);
        }
        $this->assertSame('pending', $item->status);
    }

    public function test_jpeg_exif_orientation_is_applied_before_webp_resize(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('EXIF extension is unavailable.');
        }
        Storage::fake('local');
        $seller = User::factory()->withLaunchTerms()->create();
        $original = UploadedFile::fake()->image('camera.jpg', 1200, 800);
        $jpeg = file_get_contents($original->getRealPath());
        // Minimal little-endian TIFF IFD with Orientation=6 (90 degrees clockwise).
        $exif = "Exif\0\0II".pack('vVv', 42, 8, 1).pack('vvVvvV', 0x0112, 3, 1, 6, 0, 0);
        $jpeg = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $upload = UploadedFile::fake()->createWithContent('camera.jpg', $jpeg);
        $this->actingAs($seller)->post('https://brandonmb.ca/marketplace', [
            'title' => 'Camera orientation fixture', 'description' => 'A portrait photo from a camera.', 'category' => 'furniture',
            'condition' => 'good', 'price' => '80', 'photos' => [$upload],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $photo = Listing::sole()->media()->sole();
        $full = getimagesizefromstring(Storage::disk('local')->get($photo->image_path));
        $thumbnail = getimagesizefromstring(Storage::disk('local')->get($photo->thumbnail_path));
        $this->assertSame([800, 1200], array_slice($full, 0, 2));
        $this->assertSame([320, 480], array_slice($thumbnail, 0, 2));
    }

    public function test_existing_photo_edits_preserve_selected_files_and_reject_foreign_or_stale_ids(): void
    {
        Storage::fake('local');
        $seller = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $data = ['title' => 'Oak kitchen table', 'description' => 'Two original photos.', 'category' => 'furniture', 'condition' => 'good', 'price' => '80'];
        $this->actingAs($seller)->post('https://brandonmb.ca/marketplace', $data + ['photos' => [
            UploadedFile::fake()->image('one.jpg'), UploadedFile::fake()->image('two.jpg'),
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $item = Listing::sole();
        $original = $item->media()->get();
        $path = "https://brandonmb.ca/account/listings/$item->id";
        $version = $item->photoVersion();
        $this->actingAs($other)->put($path, $data + ['version' => $item->fresh()->reviewVersion(), 'manage_photos' => '1', 'photo_version' => $version])->assertNotFound();
        $this->actingAs($seller)->put($path, $data + ['version' => $item->fresh()->reviewVersion(), 'manage_photos' => '1', 'photo_version' => $version, 'keep_photos' => [999999]])->assertSessionHasErrors('photos');
        $this->put($path, $data + ['version' => $item->fresh()->reviewVersion(), 'manage_photos' => '1', 'photo_version' => $version, 'keep_photos' => [$original[1]->id, $original[0]->id]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([$original[1]->id, $original[0]->id], $item->media()->pluck('id')->all());
        $this->assertNotSame($version, $item->photoVersion());
        $this->from($path.'/edit')->put($path, array_replace($data, ['title' => '', 'version' => $item->fresh()->reviewVersion(), 'manage_photos' => '1', 'photo_version' => $item->photoVersion(), 'keep_photos' => [$original[0]->id]]))->assertSessionHasErrors('title');
        $this->get($path.'/edit')->assertOk()->assertSee('Previous photo choices restored')
            ->assertSee('value="'.$original[0]->id.'" checked', false)->assertDontSee('value="'.$original[1]->id.'" checked', false);
        $version = $item->photoVersion();
        $this->put($path, $data + ['version' => $item->fresh()->reviewVersion(), 'manage_photos' => '1', 'photo_version' => $version, 'keep_photos' => [$original[1]->id],
            'photos' => [UploadedFile::fake()->image('new.jpg')]])->assertRedirect()->assertSessionHasNoErrors();
        $remaining = $item->media()->get();
        $this->assertCount(2, $remaining);
        $this->assertSame($original[1]->id, $remaining[0]->id);
        $this->assertSame([0, 1], $remaining->pluck('position')->all());
        Storage::disk('local')->assertExists($original[1]->image_path);
        Storage::disk('local')->assertMissing($original[0]->image_path);
        $this->put($path, $data + ['version' => $item->fresh()->reviewVersion(), 'manage_photos' => '1', 'photo_version' => $version])->assertSessionHasErrors('photos');
        $this->assertCount(2, $item->media()->get());
        $this->put($path, $data + ['version' => $item->fresh()->reviewVersion(), 'manage_photos' => '1', 'photo_version' => $item->photoVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(0, $item->media()->get());
    }

    public function test_members_can_save_and_report_a_listing_and_only_participants_can_read_messages(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $buyer = User::factory()->withLaunchTerms()->create();
        $stranger = User::factory()->withLaunchTerms()->create();
        $item = Listing::create([
            'user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Patio set', 'description' => 'Comes with chairs.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 2500, 'status' => 'pending',
        ]);
        app(Marketplace::class)->changeStatus($item, 'active', null);
        $base = "https://brandonmb.ca/marketplace/$item->id";
        $this->actingAs($buyer)->get($base)->assertOk()->assertSee('Save listing')->assertSee('1 active listing');
        $this->post("$base/save", ['return_to' => 'listing'])->assertRedirect('/marketplace/'.$item->id);
        $this->get($base)->assertOk()->assertSee('Remove from saved listings')->assertSee('aria-pressed="true"', false);
        $this->delete("$base/save", ['return_to' => 'listing'])->assertRedirect('/marketplace/'.$item->id);
        $this->get($base)->assertOk()->assertSee('aria-pressed="false"', false);
        $this->post("$base/save")->assertRedirect('/account/saved');
        $this->get('https://canadamb.ca/account/saved')->assertSee('Patio set');
        $this->get('https://canadamb.ca/account/saved?q=CHAIRS&sort=price-low')->assertOk()->assertSee('Patio set');
        $this->get('https://canadamb.ca/account/saved?q=missing')->assertOk()->assertDontSee('Patio set');
        $this->get('https://canadamb.ca/account/saved?category=furniture')->assertOk()->assertSee('Patio set');
        $this->get('https://canadamb.ca/account/saved?category=electronics')->assertOk()->assertDontSee('Patio set');
        $this->get('https://canadamb.ca/account/saved?location='.Location::where('slug', 'winnipeg')->sole()->id)->assertOk()->assertDontSee('Patio set');
        $this->post("$base/report", ['reason' => 'The images seem to belong to another seller.'])->assertRedirect();
        $this->assertDatabaseHas('listing_reports', ['listing_id' => $item->id, 'reporter_id' => $buyer->id]);
        $this->get($base)->assertSee('You have already reported this listing.')->assertSee('href="/account/listing-reports"', false);
        $this->post("$base/report", ['reason' => 'Duplicate submitted report.'])->assertRedirect();
        $this->assertDatabaseCount('listing_reports', 1);
        $this->get('https://canadamb.ca/account/listing-reports')->assertOk()->assertSee('Patio set')->assertSee('Awaiting review');
        $this->get('https://canadamb.ca/account/listing-reports?status=pending')->assertOk()->assertSee('Patio set');
        $this->withCookie('canadamb_community', 'brandon')->get('https://canadamb.ca/account/listing-reports?status=pending&browse=winnipeg')->assertOk()
            ->assertSee('Patio set')->assertSee('name="browse" value="winnipeg"', false)
            ->assertSee('href="/marketplace/'.$item->id.'?browse=winnipeg"', false);
        $this->withCookie('canadamb_community', '');
        $this->get('https://canadamb.ca/account/listing-reports?status=resolved')->assertOk()->assertDontSee('Patio set')->assertSee('No listing reports match these filters.');
        $this->actingAs($stranger)->get('https://canadamb.ca/account/listing-reports')->assertOk()->assertDontSee('The images seem to belong to another seller.');
        $report = DB::table('listing_reports')->value('id');
        $this->actingAs($buyer)->get('https://canadamb.ca/account/listing-reports?reference='.($report + 1))
            ->assertOk()->assertSee('0 awaiting review')->assertSee('0 completed');
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $this->actingAs($reviewer)->post('https://canadamb.ca/admin/moderation/reports/'.$report, ['note' => 'Reviewed the submitted report.', 'return_filters' => ['report_status' => 'pending', 'reference' => $report, 'page' => '2', 'reports_page' => '3']])->assertRedirect('/admin/moderation?report_status=pending&reference='.$report.'&page=2#reports');
        $this->post('https://canadamb.ca/admin/moderation/reports/'.$report, ['note' => 'Repeated decision.'])->assertConflict();
        $this->get('https://canadamb.ca/admin/moderation?report_status=resolved&reference='.$report)->assertOk()->assertSee('Report #'.$report)
            ->assertSee('Review completed')->assertDontSee('action="/admin/moderation/reports/'.$report.'"', false);
        $this->actingAs($buyer)->get('https://canadamb.ca/account/listing-reports?status=resolved&reference='.$report)->assertOk()->assertSee('Patio set')->assertDontSee('Reviewed the submitted report.');
        $this->get('https://canadamb.ca/account/listing-reports?status=pending')->assertOk()->assertDontSee('Patio set');
        $this->actingAs($buyer);
        $this->actingAs($buyer);
        $this->post("$base/message", ['body' => 'Are the chairs included?'])->assertRedirect();
        $thread = Conversation::sole();
        $this->get($base)->assertOk()->assertSee('Continue conversation');
        $this->actingAs($stranger)->get($base)->assertOk()->assertDontSee('Continue conversation')->assertSee('Save listing');
        $inbox = 'https://brandonmb.ca/account/messages';
        $this->actingAs($stranger)->get($inbox.'?q=Patio')->assertOk()->assertDontSee('Are the chairs included?');
        $this->actingAs($seller)->get($inbox.'?view=unread')->assertOk()->assertSee('Are the chairs included?')->assertSee('1 unread');
        $this->get($inbox.'?q=Patio')->assertOk()->assertSee('Are the chairs included?');
        $this->get($inbox.'?q='.urlencode($buyer->name))->assertOk()->assertSee('Are the chairs included?');
        $this->get($inbox.'?q=%25')->assertOk()->assertDontSee('Are the chairs included?');
        $url = "https://brandonmb.ca/account/messages/$thread->id";
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->postJson($url.'/sync', ['after' => 0])->assertNotFound();
        $first = $thread->messages()->sole();
        $this->actingAs($seller)->postJson($url.'/sync', ['after' => 0])->assertOk()
            ->assertJsonPath('messages.0.body', 'Are the chairs included?')
            ->assertJsonPath('messages.0.own', false)
            ->assertJsonPath('counts.messages', 1);
        $this->postJson($url.'/sync', ['after' => $first->id, 'seen' => $first->id])->assertOk()
            ->assertJsonCount(0, 'messages')->assertJsonPath('counts.messages', 0);
        $this->postJson($url.'/sync', ['after' => -1])->assertUnprocessable();
        $this->actingAs($seller)->get($url)->assertOk()->assertSee('Are the chairs included?');
        $this->get($inbox.'?view=unread')->assertOk()->assertDontSee('Are the chairs included?');
        $this->post($url, ['body' => 'Yes, all four are included.'])->assertRedirect();
        $this->actingAs($buyer)->get($url)->assertSee('Yes, all four are included.');
        $this->post("$url/block")->assertRedirect();
        $this->actingAs($seller)->post($url, ['body' => 'Can you still see this message?'])->assertForbidden();
        $this->postJson($url.'/sync', ['after' => $first->id])->assertOk()->assertJsonPath('blocked', true);
        $this->assertDatabaseCount('messages', 2);
        $this->actingAs($buyer)->get('https://canadamb.ca/account/blocked-members')->assertOk()->assertSee($seller->name)->assertDontSee($seller->email);
        $this->get('https://canadamb.ca/account/blocked-members?q='.urlencode($seller->name))->assertOk()->assertSee($seller->name)->assertDontSee($seller->email);
        $this->get('https://canadamb.ca/account/blocked-members?q=zzmissing')->assertOk()->assertSee('No blocked members match your search.');
        $this->get('https://canadamb.ca/account/blocked-members?q=%25')->assertOk()->assertSee('No blocked members match your search.');
        $this->actingAs($stranger)->delete('https://canadamb.ca/account/blocked-members/'.$seller->id)->assertRedirect()->assertSessionHas('status', 'No block to remove.');
        $this->assertDatabaseHas('user_blocks', ['user_id' => $buyer->id, 'blocked_id' => $seller->id]);
        $this->actingAs($buyer)->withCookie('canadamb_community', 'winnipeg')->get('https://canadamb.ca/account/blocked-members?q=0&browse=brandon')->assertOk()
            ->assertSee('name="browse" value="brandon"', false)->assertSee('href="/account/messages?browse=brandon"', false);
        $this->get('https://canadamb.ca/account/blocked-members?browse=brandon')->assertOk()
            ->assertSee('action="/account/blocked-members/'.$seller->id.'?browse=brandon"', false);
        $this->delete('https://canadamb.ca/account/blocked-members/'.$seller->id.'?q=0&browse=brandon')
            ->assertRedirect('/account/blocked-members?q=0&browse=brandon')->assertSessionHas('status', 'Member unblocked.');
        $this->withCookie('canadamb_community', '');
        $this->assertDatabaseCount('user_blocks', 0);
        app(Marketplace::class)->changeStatus($item, 'sold', null);
        $this->get('https://canadamb.ca/account/saved')->assertOk()->assertDontSee('Patio set')->assertDontSee('Unavailable saved listings');
        $this->delete($base.'/save')->assertRedirect('/account/saved');
        $this->assertDatabaseMissing('listing_favourites', ['listing_id' => $item->id, 'user_id' => $buyer->id]);
    }
}
