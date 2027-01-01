<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use App\Support\BusinessMedia;
use App\Support\NetworkSettings;
use App\Support\PropertyMediaInventory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BusinessMediaTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations/2026_11_30_000030_create_business_profile_media.php'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('business_profile_media')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations/2026_11_30_000030_create_business_profile_media.php'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_automatic_business_media_remains_subject_to_validation_and_appears_publicly(): void
    {
        Storage::fake('local');
        config(['network.business_profile_media' => true]);
        $author = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $business = Business::create(['name' => 'Automatic profile photo', 'slug' => 'automatic-profile-photo', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($author->id, ['role' => 'owner']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Fixture Road']);
        app(NetworkSettings::class)->savePublished($admin->id, function (array $values) {
            $values['publication_policy']['business_media'] = 'verified';

            return $values;
        });
        $path = 'https://brandonmb.ca/account/businesses/'.$business->id.'/media';
        $this->actingAs($author)->post($path, ['kind' => 'logo', 'photo' => UploadedFile::fake()->image('logo.jpg')])->assertSessionHasErrors('rights');
        $this->post($path, ['kind' => 'logo', 'rights' => '1', 'photo' => UploadedFile::fake()->image('logo.jpg')])->assertSessionHas('status', 'Business photo published.');
        $row = DB::table('business_profile_media')->sole();
        $this->assertSame('approved', $row->status);
        $this->assertNull($row->reviewer_id);
        $this->assertNotNull(BusinessMedia::approvedPhoto($business->id, $row->id));
        $this->post($path, ['kind' => 'logo', 'rights' => '1', 'photo' => UploadedFile::fake()->image('logo-edit.jpg')])->assertSessionHas('status', 'Photo submitted for review.');
        $this->assertDatabaseHas('business_profile_media', ['business_id' => $business->id, 'status' => 'pending']);
    }

    public function test_media_requires_authorized_submission_recorded_review_and_exact_approved_bytes(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['role' => 'network_admin']);
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $stranger = User::factory()->create();
        $business = Business::create(['name' => 'Media fixture business', 'slug' => 'media-fixture-business', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Fixture Road']);
        $base = 'https://canadamb.ca/account/businesses/'.$business->id.'/media';
        $public = 'https://brandonmb.ca/businesses/'.$business->slug;
        $this->actingAs($owner)->get($base)->assertNotFound();
        $this->get('https://canadamb.ca/admin')->assertOk()->assertDontSee('href="/admin/business-media"', false);
        config(['network.business_profile_media' => true]);
        $this->actingAs($stranger)->get($base)->assertNotFound();
        $this->get($base.'?kind=bad')->assertNotFound();
        $mediaPath = '/account/businesses/'.$business->id.'/media';
        $this->actingAs($owner)->withCookie('canadamb_community', 'winnipeg')->get($base.'?kind=bad&browse=elkhorn')
            ->assertRedirect($mediaPath.'?browse=elkhorn')->assertSessionHasErrors('kind');
        $this->get($base.'?browse=elkhorn')->assertOk()->assertSee('Logo, cover and photos');
        $this->getJson($base.'?reference=0')->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->post($base, ['kind' => 'logo', 'rights' => '1', 'photo' => UploadedFile::fake()->image('logo.jpg', 300, 200)])->assertRedirect()->assertSessionHasNoErrors();
        $row = DB::table('business_profile_media')->sole();
        $overview = 'https://canadamb.ca/admin';
        $this->get($overview)->assertOk()->assertSee('href="/admin/business-media"', false)
            ->assertViewHas('queues', fn ($queues) => collect($queues)->firstWhere('url', '/admin/business-media')['count'] === 1);
        $this->get($overview.'?queue=bad')->assertRedirect('/admin')->assertSessionHasErrors('queue');
        $this->get($overview.'?queue=attention')->assertOk()
            ->assertViewHas('queues', function ($queues) {
                $media = collect($queues)->firstWhere('url', '/admin/business-media');

                return $media['count'] === 1 && $media['total'] === 1 && $media['restricted'] === 0;
            });
        $this->actingAs($reviewer)->get($overview.'?queue=attention')->assertOk()
            ->assertViewHas('queues', fn ($queues) => collect($queues)->firstWhere('url', '/admin/business-media')['count'] === 1);
        $business->members()->attach($reviewer->id, ['role' => 'editor']);
        $this->get($overview)->assertOk()
            ->assertViewHas('queues', fn ($queues) => collect($queues)->firstWhere('url', '/admin/business-media')['count'] === 1);
        $this->get('https://canadamb.ca/admin/business-media')->assertOk()->assertSee($business->name);
        $business->members()->detach($reviewer->id);
        $this->actingAs($owner);
        Storage::disk('local')->assertExists($row->image_path);
        $url = $public.'/media/'.$row->id;
        $admin = 'https://canadamb.ca/admin/business-media/'.$row->id;
        $this->get($url)->assertNotFound();
        $this->get($base.'/'.$row->id)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($admin)->assertOk();
        $input = ['decision' => 'approved', 'version' => BusinessMedia::version($row), 'note' => 'Reviewed image and permission.', 'confirm' => '1'];
        $this->actingAs($stranger)->get($base.'/'.$row->id)->assertNotFound();
        $this->post($admin, $input)->assertForbidden();
        $this->actingAs($owner)->get('https://canadamb.ca/admin/business-media')->assertOk()->assertSee($business->name);
        $this->get($admin.'?size=full')->assertOk();
        $this->post($admin, $input)->assertRedirect();
        $this->get($overview.'?review_type=business-media')->assertOk()
            ->assertViewHas('inbox', fn ($items) => $items->total() === 0);
        $this->get($public)->assertOk()->assertSee('/media/'.$row->id);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($row->id, BusinessMedia::approvedPhoto($business->id, $row->id)->id);
        $this->assertNull(BusinessMedia::approvedPhoto($business->id, $row->id + 1000));
        $this->assertNull(BusinessMedia::approvedPhoto($business->id + 1000, $row->id));
        config(['network.business_profile_media' => false]);
        $this->assertNull(BusinessMedia::approvedPhoto($business->id, $row->id));
        $this->get($url)->assertNotFound();
        config(['network.business_profile_media' => true]);
        Storage::disk('local')->put($row->thumbnail_path, 'changed bytes');
        $this->get($url)->assertNotFound();
        $this->get($url.'?size=full')->assertOk();
        $branch->update(['location_status' => 'closed']);
        $this->get($url.'?size=full')->assertNotFound();
        $branch->update(['location_status' => 'user_selected']);
        $row = DB::table('business_profile_media')->sole();
        $this->actingAs($owner)->get($base.'?kind=logo&reference='.$row->id)->assertOk()->assertSee('name="return_filters[kind]" value="logo"', false);
        $this->get($base.'?kind=gallery')->assertOk()->assertSee('No images match these filters.');
        $this->postJson($base.'/'.$row->id.'/withdraw', ['version' => BusinessMedia::version($row), 'return_filters' => ['kind' => 'invalid']])->assertUnprocessable();
        $this->post($base.'/'.$row->id.'/withdraw', ['version' => BusinessMedia::version($row), 'return_filters' => ['kind' => 'logo', 'reference' => $row->id, 'page' => '2']])->assertRedirect('/account/businesses/'.$business->id.'/media?kind=logo&reference='.$row->id.'#media-history');
        $this->get($url.'?size=full')->assertNotFound();
        Storage::disk('local')->assertExists($row->image_path);
        $this->post($base, ['kind' => 'cover', 'rights' => '1', 'photo' => UploadedFile::fake()->image('cover.jpg', 400, 200)])->assertRedirect()->assertSessionHasNoErrors();
        $cover = DB::table('business_profile_media')->where('kind', 'cover')->sole();
        $coverAdmin = 'https://canadamb.ca/admin/business-media/'.$cover->id;
        $this->actingAs($reviewer)->post($coverAdmin, array_replace($input, ['version' => BusinessMedia::version($cover)]))->assertRedirect();
        $cover = DB::table('business_profile_media')->where('id', $cover->id)->sole();
        $this->get('https://canadamb.ca/admin/business-media?status=approved')->assertOk()->assertSee('Remove from public view');
        $this->post($coverAdmin, array_replace($input, ['decision' => 'withdrawn', 'version' => BusinessMedia::version($cover), 'return_filters' => ['status' => 'approved']]))->assertRedirect('/admin/business-media?status=approved');
        $this->get($public.'/media/'.$cover->id.'?size=full')->assertNotFound();
        $this->post($coverAdmin, array_replace($input, ['decision' => 'withdrawn', 'version' => BusinessMedia::version($cover)]))->assertConflict();
        $inventory = app(PropertyMediaInventory::class)->inspect(50)['business_media'];
        $this->assertSame(2, $inventory['rows_examined']);
        $this->assertSame(4, $inventory['files_examined']);
        $this->assertSame(0, $inventory['missing_files']);
        Storage::disk('local')->assertExists($cover->image_path);
    }

    public function test_one_network_administrator_can_stage_and_approve_imported_logos_without_replacing_owner_media(): void
    {
        Storage::fake('local');
        config(['network.business_profile_media' => true]);
        $admin = User::factory()->create(['role' => 'network_admin']);
        $owner = User::factory()->create();
        $public = 'https://brandonmb.ca/businesses/';
        $queue = 'https://canadamb.ca/admin/business-media';
        $source = DB::table('business_sources')->insertGetId(['name' => 'Fixture directory', 'url' => 'https://fixture.example.test', 'license' => 'Fixture']);
        $location = Location::where('slug', 'brandon')->sole();
        $businesses = collect(['Gimli Garden', 'Prairie Repair', 'Stonewall Wood'])->map(function ($name) use ($source, $location) {
            $business = Business::create(['name' => $name, 'slug' => Str::slug($name), 'category' => 'retail', 'status' => 'active']);
            $business->locations()->create(['location_id' => $location->id, 'address' => 'Business District', 'source_id' => $source,
                'external_key' => (string) Str::uuid(), 'location_status' => 'imported_address']);

            return $business;
        });
        Storage::disk('local')->makeDirectory('logo-input');
        $directory = Storage::disk('local')->path('logo-input');
        $fixture = UploadedFile::fake()->image('logo.png', 80, 80);
        copy($fixture->getRealPath(), $directory.'/logo.png');
        $manifest = $directory.'/logos.csv';
        $file = fopen($manifest, 'wb');
        fputcsv($file, ['business_id', 'filename', 'provider', 'source_url', 'rights_reference'], escape: '');
        foreach ($businesses as $business) {
            fputcsv($file, [$business->id, 'logo.png', 'logo.dev', 'https://example.test/brand', 'Dated directory reuse permission'], escape: '');
        }
        fclose($file);
        $options = ['file' => $manifest, '--media-directory' => $directory, '--admin' => $admin->id];

        $this->artisan('businesses:stage-logos', $options + ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount('business_profile_media', 0);
        $this->artisan('businesses:stage-logos', $options)->assertSuccessful();
        $this->assertDatabaseCount('businesses', 3);
        $this->assertDatabaseCount('business_locations', 3);
        $this->assertDatabaseCount('business_profile_media', 3);
        $origin = BusinessMedia::logoProvenance()->orderBy('id')->firstOrFail();
        $batch = json_decode($origin->context, true)['batch'];
        $logos = BusinessMedia::reviewQueue()->get()->keyBy('business_id');

        $this->get($public.$businesses[0]->slug)->assertOk()->assertSee('>GG</span>', false)->assertDontSee('/media/'.$logos[$businesses[0]->id]->id);
        $this->actingAs($admin)->get($queue.'?logo_batch='.$batch)->assertOk()->assertSee('Approve selected logos')->assertSee('Dated directory reuse permission');

        $businesses[2]->members()->attach($owner->id, ['role' => 'owner']);
        $ownerPath = 'https://canadamb.ca/account/businesses/'.$businesses[2]->id.'/media';
        $this->actingAs($owner)->post($ownerPath, [
            'kind' => 'logo', 'rights' => '1', 'photo' => UploadedFile::fake()->image('owner.png'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $input = ['logos' => $logos->mapWithKeys(fn ($row) => [$row->id => BusinessMedia::version($row)])->all()];
        $this->post($queue.'/logo-batches/'.$batch.'/approve', $input)->assertForbidden();

        $this->actingAs($admin)->post($queue.'/logo-batches/'.$batch.'/approve', $input)->assertRedirect()
            ->assertSessionHas('status', 'Published 2 logos. Skipped 1 unavailable or changed selections.');
        $first = $logos[$businesses[0]->id];
        $this->assertSame($first->id, BusinessMedia::approvedPhoto($businesses[0]->id, $first->id)?->id);
        $this->assertDatabaseHas('business_profile_media', ['id' => $first->id, 'reviewer_id' => $admin->id, 'status' => 'approved']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'moderation.own-submission-reviewed']);
        $this->assertDatabaseHas('business_profile_media', ['business_id' => $businesses[2]->id, 'author_id' => $owner->id, 'status' => 'pending']);
        $this->assertNull(BusinessMedia::approvedPhoto($businesses[2]->id, $logos[$businesses[2]->id]->id));
        $this->get($public.$businesses[0]->slug)->assertOk()->assertSee('Logo provided by Logo.dev');

        $businesses[0]->members()->attach($owner->id, ['role' => 'owner']);
        $first = BusinessMedia::reviewQueue()->where('id', $first->id)->firstOrFail();
        $this->actingAs($owner)->post('https://canadamb.ca/account/businesses/'.$businesses[0]->id.'/media/'.$first->id.'/withdraw', [
            'version' => BusinessMedia::version($first),
        ])->assertRedirect();
        $this->get($public.$businesses[0]->slug.'/media/'.$first->id)->assertNotFound();
        $this->artisan('businesses:stage-logos', $options)->assertSuccessful();
        $this->assertDatabaseCount('business_profile_media', 4);
    }

    public function test_logo_domain_lookup_uses_exact_approved_provider_endpoint_and_retains_no_assets(): void
    {
        config(['network.business_profile_media' => true, 'services.logo_dev.secret' => 'fixture-key']);
        $admin = User::factory()->create(['role' => 'network_admin']);
        $source = DB::table('business_sources')->insertGetId(['name' => 'Fixture directory', 'url' => 'https://fixture.example.test', 'license' => 'Fixture']);
        $location = Location::where('slug', 'brandon')->sole();
        foreach (['https://www.stonewall-shop.ca/contact', 'https://facebook.com/example', 'https://www.stonewall-shop.ca/branches'] as $index => $website) {
            $business = Business::create(['name' => 'Directory shop '.$index, 'slug' => 'directory-shop-'.$index,
                'category' => 'retail', 'status' => 'active', 'website' => $website]);
            $business->locations()->create(['location_id' => $location->id, 'address' => 'Business District', 'source_id' => $source,
                'external_key' => (string) Str::uuid(), 'location_status' => 'imported_address']);
        }
        Http::fake([
            'https://api.logo.dev/v2/brands/logo?domain=stonewall-shop.ca' => Http::response([
                'data' => ['kind' => 'logo', 'status' => 'ready', 'url' => 'https://img.logo.dev/assets/fixture-signed-url'],
                'metadata' => ['resolution' => ['type' => 'domain', 'method' => 'direct', 'value' => 'stonewall-shop.ca']],
            ]),
        ]);
        Http::preventStrayRequests();
        $this->artisan('businesses:match-logos', ['--admin' => $admin->id, '--lookup' => true])
            ->expectsOutputToContain('logo_found_needs_rights_review')->doesntExpectOutputToContain('fixture-signed-url')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('business_profile_media', 0);
    }
}
