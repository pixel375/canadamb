<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use App\Support\PropertySubmission;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PropertyDraftTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_property_creation_receipts_prevent_duplicate_drafts_and_photos(): void
    {
        config(['network.property_drafts' => true]);
        Storage::fake('local');
        $owner = User::factory()->create();
        $base = 'https://brandonmb.ca/account/properties';
        $page = $this->actingAs($owner)->get($base.'/new')->assertOk();
        $this->assertSame(1, preg_match('/name="submission" value="([^"]+)"/', $page->getContent(), $match));
        $data = ['title' => 'Replay acreage', 'description' => 'A private property draft fixture with photos.',
            'transaction' => 'sale', 'property_type' => 'acreage', 'seller_type' => 'owner', 'price' => '310000',
            'submission' => $match[1], 'photos' => [UploadedFile::fake()->image('acreage.jpg')]];
        $this->post($base, $data)->assertRedirect()->assertSessionHasNoErrors();
        $item = PropertyListing::sole();
        $this->post($base, $data)->assertRedirect('/account/properties/'.$item->id)->assertSessionHas('status', 'This draft was already saved.');
        $this->assertDatabaseCount('property_listings', 1);
        $this->assertCount(2, Storage::disk('local')->allFiles('property-drafts'));
        $this->postJson($base, array_replace($data, ['title' => 'Changed acreage']))->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->assertCount(2, Storage::disk('local')->allFiles('property-drafts'));
        $this->actingAs(User::factory()->create())->postJson($base, $data)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->actingAs($owner)->postJson('https://canadamb.ca/account/properties', $data)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->assertDatabaseCount('property_listings', 1);
        $site = Site::where('code', 'brandon')->sole();
        $fresh = PropertySubmission::issue($owner->id, $site->id);
        $this->post($base, array_replace($data, ['submission' => $fresh]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('property_listings', 2);
        $this->assertCount(4, Storage::disk('local')->allFiles('property-drafts'));
    }

    public function test_private_property_drafts_are_location_scoped_and_cannot_be_published_by_review(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['network.media_disk' => 'public']);
        $author = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $origin = 'https://brandonmb.ca';
        $input = [
            'title' => 'Acreage near Brandon', 'transaction' => 'sale', 'property_type' => 'acreage', 'seller_type' => 'owner',
            'description' => 'A private property draft with a large outbuilding.', 'price' => '310000.00', 'bedrooms' => 2,
            'bathrooms' => '1.5', 'floor_area' => 900, 'acreage' => '10.50', 'private_address' => 'Private address sample',
            'photos' => [UploadedFile::fake()->image('outbuilding.jpg')],
        ];
        $this->actingAs($author)->post("$origin/account/properties", $input)->assertNotFound();
        config(['network.property_drafts' => true]);

        $outside = Location::where('slug', 'winnipeg')->sole()->id;
        $this->post("$origin/account/properties", $input + ['location_id' => $outside])->assertSessionHasErrors('location_id');
        $this->post("$origin/account/properties", $input)->assertSessionHasNoErrors()->assertRedirect();
        $draft = PropertyListing::sole();
        $this->assertSame('brandon', $draft->location->slug);
        $this->assertSame(31_000_000, $draft->price_cents);
        $path = "$origin/account/properties/$draft->id";
        $media = $draft->photos()->sole();
        Storage::disk('local')->assertExists($media->thumbnail_path);
        Storage::disk('public')->assertMissing($media->thumbnail_path);
        $thumbnail = "$path/media/$media->id";

        $this->get($path)->assertOk()->assertSee('Private address sample')->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get('https://canadamb.ca/account/properties?status=draft&q=outbuilding')->assertOk()->assertSee($draft->title)->assertSee('1 draft found');
        $this->get('https://canadamb.ca/account/properties?status=reviewed')->assertOk()->assertDontSee($draft->title);
        $this->get('https://canadamb.ca/account/properties?location='.$draft->location_id.'&min_price=300000&max_price=320000')->assertOk()->assertSee($draft->title);
        $this->get('https://canadamb.ca/account/properties?location='.$outside)->assertOk()->assertDontSee($draft->title);
        $this->get($origin.'/account/properties?location='.$outside)->assertOk()->assertSee($draft->title);
        $this->get('https://canadamb.ca/account/properties?min_price=400000')->assertOk()->assertDontSee($draft->title);
        $this->get('https://canadamb.ca/account/properties?max_price=320000')->assertOk()->assertSee($draft->title);
        $this->getJson('https://canadamb.ca/account/properties?min_price=400000&max_price=300000')->assertUnprocessable();
        $this->get('https://canadamb.ca/account/properties/new?location=brandon&transaction=rent&property_type=apartment')->assertOk()->assertSee('value="apartment" selected', false)
            ->assertSee('value="rent" selected', false)->assertSee('value="'.$draft->location_id.'" selected', false);
        $this->actingAs($other)->get('https://canadamb.ca/account/properties')->assertOk()->assertDontSee($draft->title);
        $this->actingAs($author);
        $this->get($thumbnail)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($other)->get($path)->assertNotFound();
        $this->get($thumbnail)->assertNotFound();
        $this->post($path.'/submit')->assertNotFound();
        $this->post($path.'/withdraw-review')->assertNotFound();
        $this->delete($path)->assertNotFound();
        $this->actingAs($author)->get($path)->assertOk()
            ->assertSee('name="authorization_capacity"', false)
            ->assertSee('name="advertising_consent"', false);
        $this->post("$path/submit", ['version' => str_repeat('0', 64)])->assertConflict();
        $this->post("$path/submit", ['version' => $draft->contentVersion()])->assertSessionHasErrors(['authorization_capacity', 'advertising_consent']);
        $this->post("$path/submit", [
            'version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner',
            'advertising_consent' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $author->id,
            'action' => 'property-draft.authority-declared',
        ]);
        $this->get('https://canadamb.ca/real-estate')->assertOk()->assertDontSee($draft->title)
            ->assertDontSee('Private address sample');
        $this->get('https://canadamb.ca/sitemap.xml')->assertDontSee($draft->title);

        $review = "https://canadamb.ca/admin/properties/$draft->id";
        $this->post($review, ['action' => 'review'])->assertForbidden();
        $this->actingAs($admin)->get($review)->assertOk()->assertSee($draft->title)->assertSee('Current self-declaration: Owner')->assertHeader('Cache-Control', 'no-store, private');
        $this->get('https://canadamb.ca/admin/properties?status=submitted&q=outbuilding&location='.$draft->location_id)->assertOk()->assertSee($draft->title);
        $this->get('https://canadamb.ca/admin/properties?status=submitted&location='.$outside)->assertOk()->assertDontSee($draft->title);
        $this->get('https://canadamb.ca/admin/properties?status=reviewed')->assertOk()->assertDontSee($draft->title);
        DB::enableQueryLog();
        try {
            foreach (['' => 1, '?status=submitted' => 1, '?status=reviewed' => 0, '?q=unmatched' => 0,
                '?location='.$outside => 0, '?page=2' => 1] as $suffix => $expected) {
                DB::flushQueryLog();
                $page = $this->get('https://canadamb.ca/admin/properties'.$suffix)->assertOk()
                    ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
                $this->assertSame($expected, $page->viewData('items')->total());
                $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                $this->assertCount(0, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select count(*) as aggregate from property_listings ')));
                $this->assertCount(1, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select status, count(*) as total from property_listings ')));
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->post($review, ['version' => $draft->fresh()->contentVersion(), 'action' => 'publish'])->assertSessionHasErrors('action');
        $this->post($review, ['version' => $draft->fresh()->contentVersion(), 'action' => 'review', 'note' => 'The draft has the required internal fields.'])
            ->assertSessionHasErrors(['owner_authority_checked', 'seller_role_checked',
                'property_details_checked', 'media_checked']);
        $this->post($review, [
            'version' => $draft->fresh()->contentVersion(), 'action' => 'review',
            'note' => 'The draft has the required internal fields.',
            'owner_authority_checked' => '1',
            'seller_role_checked' => '1',
            'property_details_checked' => '1',
            'media_checked' => '1',
        ])->assertRedirect();
        $this->assertDatabaseHas('property_listings', ['id' => $draft->id, 'status' => 'reviewed']);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'property-draft.review',
        ]);
        $this->get("https://brandonmb.ca/real-estate/$draft->id")->assertNotFound();
    }

    public function test_public_property_flag_fails_closed_without_approved_schema(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true, 'network.property_saves' => true]);
        $owner = User::factory()->create();
        $draft = PropertyListing::create(['owner_id' => $owner->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Schema missing private fixture', 'description' => 'A private property never approved for advertising.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000]);
        $draft->forceFill(['status' => 'published'])->save();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $base) {
            $this->get($base.'/real-estate')->assertOk()->assertDontSee($draft->title);
            $this->get($base.'/real-estate/'.$draft->id)->assertNotFound();
            $this->get($base.'/real-estate/'.$draft->id.'/photo/1')->assertNotFound();
            $this->get($base.'/sitemap.xml')->assertOk()->assertDontSee('/real-estate/'.$draft->id);
        }
        $this->actingAs($owner)->get('https://canadamb.ca/account/saved-properties')->assertNotFound();
        $this->post('https://canadamb.ca/account/saved-properties/searches', ['name' => 'Unavailable'])->assertNotFound();
    }

    public function test_same_second_withdrawal_and_resubmission_invalidates_old_review_version(): void
    {
        config(['network.property_drafts' => true]);
        $this->freezeSecond();
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $draft = PropertyListing::create(['owner_id' => $owner->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Same second authority fixture', 'description' => 'A private property for revision identity testing.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000]);
        $path = 'https://canadamb.ca/account/properties/'.$draft->id;
        $review = 'https://canadamb.ca/admin/properties/'.$draft->id;
        $this->actingAs($owner)->post($path.'/submit', ['version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner', 'advertising_consent' => '1'])->assertRedirect();
        $oldVersion = $draft->fresh()->contentVersion();
        $oldFingerprint = $draft->fresh()->contentFingerprint();
        $this->post($path.'/withdraw-review', ['version' => $oldVersion])->assertRedirect();
        // A status-only restoration must not revive an earlier declaration.
        $draft->refresh()->forceFill(['status' => 'submitted'])->save();
        $this->assertSame($oldFingerprint, $draft->fresh()->contentFingerprint());
        $this->actingAs($admin)->get($review)->assertOk()->assertSee('No matching authority declaration');
        $draft->refresh()->forceFill(['status' => 'draft'])->save();
        $this->actingAs($owner)->post($path.'/submit', ['version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'authorized-agent', 'advertising_consent' => '1'])->assertRedirect();
        $this->assertNotSame($oldVersion, $draft->fresh()->contentVersion());
        $this->actingAs($admin)->get($review)->assertOk()->assertSee('Authorized representative');
        $input = ['action' => 'review', 'note' => 'Current authorization checked independently.', 'owner_authority_checked' => '1',
            'seller_role_checked' => '1', 'property_details_checked' => '1', 'media_checked' => '1'];
        $this->post($review, $input + ['version' => $oldVersion])->assertConflict();
        $this->post($review, $input + ['version' => $draft->fresh()->contentVersion()])->assertRedirect();
        $this->assertSame('reviewed', $draft->fresh()->status);
    }

    public function test_review_requires_current_authority_declaration(): void
    {
        config(['network.property_drafts' => true]);
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $draft = PropertyListing::create(['owner_id' => $owner->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Missing authority fixture', 'description' => 'A private property without an authority declaration.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000]);
        $draft->forceFill(['status' => 'submitted'])->save();
        $path = 'https://canadamb.ca/admin/properties/'.$draft->id;
        $this->actingAs($admin)->get($path)->assertOk()->assertSee('No matching authority declaration')->assertDontSee('Mark privately reviewed');
        $this->post($path, ['version' => $draft->fresh()->contentVersion(), 'action' => 'review', 'note' => 'All checks marked for fixture.',
            'owner_authority_checked' => '1', 'seller_role_checked' => '1', 'property_details_checked' => '1', 'media_checked' => '1'])->assertConflict();
        $this->post($path, ['version' => $draft->fresh()->contentVersion(), 'action' => 'request-changes', 'note' => 'Please resubmit an authority declaration.'])->assertRedirect();
        $this->assertSame('changes_requested', $draft->fresh()->status);
    }

    public function test_private_property_draft_composer_retains_explicit_all_manitoba_scope(): void
    {
        config(['network.property_drafts' => true]);
        $place = Location::where('slug', 'brandon')->sole();
        $this->actingAs(User::factory()->create())->withCookie('canadamb_community', 'brandon')
            ->get('https://canadamb.ca/real-estate?location=')->assertOk()
            ->assertSee('href="/account/properties/new?location="', false);
        $this->get('https://canadamb.ca/account/properties/new?location=')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location === null)
            ->assertDontSee('value="'.$place->id.'" selected', false)
            ->assertSee('action="/account/properties?browse="', false);
        $this->get('https://canadamb.ca/account/properties/new')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location?->id === $place->id);
    }

    public function test_batch_submission_requires_authority_and_current_versions_for_all_selected_properties(): void
    {
        config(['network.property_drafts' => true]);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $items = collect();
        foreach (['brandon', 'brandon', 'winnipeg'] as $index => $slug) {
            $items->push(PropertyListing::create([
                'owner_id' => $owner->id, 'location_id' => Location::where('slug', $slug)->sole()->id,
                'title' => 'Batch draft '.$index, 'description' => 'A private property submitted for independent review.',
                'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000,
            ]));
        }
        $base = 'https://brandonmb.ca/account/properties';
        $versions = $items->mapWithKeys(fn ($item) => [$item->id => $item->fresh()->contentVersion()])->all();
        $data = ['properties' => [$items[0]->id, $items[1]->id], 'versions' => $versions, 'authorization_capacity' => 'owner', 'advertising_consent' => '1'];
        $this->actingAs($other)->post($base.'/submit-selected', $data)->assertNotFound();
        $this->actingAs($owner)->get($base)->assertOk()->assertSee('Submit selected properties for review');
        $this->post($base.'/submit-selected', array_replace($data, ['advertising_consent' => '0']))->assertSessionHasErrors('advertising_consent');
        $this->post($base.'/submit-selected', array_replace($data, ['properties' => [$items[0]->id, $items[2]->id]]))->assertNotFound();
        $this->post($base.'/submit-selected', array_replace($data, ['versions' => array_replace($versions, [$items[1]->id => str_repeat('0', 64)])]))->assertSessionHasErrors('properties');
        $this->assertSame('draft', $items[0]->fresh()->status);
        $this->post($base.'/submit-selected', $data + ['return_filters' => ['q' => '0', 'sort' => 'price-high', 'min_price' => '0', 'location' => ['ignored']]])
            ->assertRedirect('/account/properties?q=0&sort=price-high&min_price=0')->assertSessionHasNoErrors();
        $this->assertSame('submitted', $items[0]->fresh()->status);
        $this->assertSame('submitted', $items[1]->fresh()->status);
        $this->assertSame('draft', $items[2]->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 2);
        $this->get('https://brandonmb.ca/real-estate')->assertOk()->assertDontSee('Batch draft');
        $this->get($base.'?location%5B%5D=invalid&status=submitted&min_price=0')->assertOk()
            ->assertSee('name="return_filters[min_price]" value="0"', false)
            ->assertDontSee('name="return_filters[location]"', false);
        $withdraw = ['properties' => [$items[0]->id, $items[1]->id], 'versions' => $items->mapWithKeys(fn ($item) => [$item->id => $item->fresh()->contentVersion()])->all(), 'confirm_withdraw' => '1'];
        $this->post($base.'/withdraw-selected', $withdraw + ['return_filters' => ['min_price' => '300000', 'max_price' => '100000']])
            ->assertSessionHasErrors('return_filters.max_price');
        $this->assertSame('submitted', $items[0]->fresh()->status);
        $this->post($base.'/withdraw-selected', $withdraw + ['return_filters' => ['min_price' => '0', 'sort' => 'price-low']])
            ->assertRedirect('/account/properties?sort=price-low&min_price=0')->assertSessionHasNoErrors();
        $this->assertSame('draft', $items[0]->fresh()->status);
    }

    public function test_private_property_navigation_preserves_validated_workspace_context(): void
    {
        config(['network.property_drafts' => true]);
        Storage::fake('local');
        $owner = User::factory()->create();
        $base = 'https://brandonmb.ca/account/properties';
        $input = [
            'title' => 'Private property zero', 'description' => 'A private property draft for workspace navigation.',
            'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner', 'price' => '250000',
        ];
        $filters = ['q' => '0', 'sort' => 'price-low', 'min_price' => '0'];
        $query = '?'.http_build_query(['return_filters' => $filters], '', '&', PHP_QUERY_RFC3986);
        $back = '/account/properties?q=0&sort=price-low&min_price=0';
        $this->actingAs($owner)->get($base.'/new'.$query)->assertOk()
            ->assertViewHas('returnFilters', $filters)
            ->assertSee('name="return_filters[min_price]" value="0"', false);
        $this->post($base, $input + ['return_filters' => $filters + ['location' => ['ignored'], 'redirect' => 'https://example.com']])->assertSessionHasNoErrors();
        $draft = PropertyListing::sole();
        $path = $base.'/'.$draft->id;
        $detail = '/account/properties/'.$draft->id.$query;
        $this->get($base.'?reference='.$draft->id)->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 1)
            ->assertSee('Reference #'.$draft->id)->assertSee('name="reference" type="number" min="1" value="'.$draft->id.'"', false);
        $this->get($base.'?reference='.($draft->id + 1))->assertOk()->assertViewHas('items', fn ($items) => $items->total() === 0)
            ->assertDontSee($draft->title);
        $referenceFilters = ['reference' => (string) $draft->id];
        $referenceQuery = '?'.http_build_query(['return_filters' => $referenceFilters], '', '&', PHP_QUERY_RFC3986);
        $this->get($path.'/edit?return_filters[reference]=0')->assertRedirect('/account/properties/'.$draft->id.'/edit')
            ->assertSessionHasErrors('return_filters.reference');
        $this->get($path.'/edit'.$referenceQuery)->assertOk()->assertViewHas('returnFilters', $referenceFilters)
            ->assertSee('name="return_filters[reference]" value="'.$draft->id.'"', false);
        $this->get($path.$referenceQuery)->assertOk()->assertSee('href="/account/properties?reference='.$draft->id.'"', false);
        $this->get($path.$query)->assertOk()->assertViewHas('returnFilters', $filters)
            ->assertSee('href="'.e($back).'"', false);
        $this->get($path.'/edit'.$query)->assertOk()->assertViewHas('returnFilters', $filters);
        $this->get($path.'/duplicate'.$query)->assertOk()->assertViewHas('returnFilters', $filters);
        $this->put($path, $input + ['version' => $draft->fresh()->contentVersion(), 'return_filters' => $filters])->assertRedirect($detail);
        $this->post($path.'/submit', ['version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner', 'advertising_consent' => '1',
            'return_filters' => ['min_price' => '10', 'max_price' => '1']])->assertSessionHasErrors('return_filters.max_price');
        $this->assertSame('draft', $draft->fresh()->status);
        $this->post($path.'/submit', ['version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner', 'advertising_consent' => '1',
            'return_filters' => $filters])->assertRedirect($detail);
        $this->post($path.'/withdraw-review', ['version' => $draft->fresh()->contentVersion(), 'return_filters' => $filters])->assertRedirect($detail);
        $this->delete($path, ['version' => $draft->fresh()->contentVersion(), 'return_filters' => $filters])->assertRedirect($back);
        $this->get($base.'/history'.$query)->assertOk()->assertViewHas('returnFilters', $filters)
            ->assertSee('href="'.e($back).'"', false);
        $this->actingAs(User::factory()->create())->get($path.$query)->assertNotFound();
    }

    public function test_private_property_workspace_keeps_browsing_scope_separate_from_owned_inventory(): void
    {
        config(['network.property_drafts' => true]);
        Storage::fake('local');
        $owner = User::factory()->create();
        $place = Location::where('slug', 'winnipeg')->sole();
        $base = 'https://canadamb.ca/account/properties';
        $input = [
            'title' => 'Winnipeg private draft', 'description' => 'A property in a different community from the current browsing scope.',
            'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner', 'price' => '250000',
            'location_id' => $place->id,
        ];
        $this->actingAs($owner)->withCookie('canadamb_community', 'winnipeg')
            ->get($base.'/new?browse=brandon')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location?->slug === 'brandon')
            ->assertSee('action="/account/properties?browse=brandon"', false);
        $this->post($base.'?browse=brandon', $input)->assertSessionHasNoErrors();
        $draft = PropertyListing::sole();
        $this->assertEquals($place->id, $draft->location_id);
        $path = '/account/properties/'.$draft->id;
        $filters = ['location' => (string) $place->id];
        $query = http_build_query(['return_filters' => $filters], '', '&', PHP_QUERY_RFC3986).'&browse=brandon';
        $back = '/account/properties?location='.$place->id.'&browse=brandon';
        $this->get($base.'?location='.$place->id.'&browse=brandon')->assertOk()
            ->assertViewHas('items', fn ($items) => $items->total() === 1 && str_contains($items->url(2), 'browse=brandon'))
            ->assertSee('name="browse" value="brandon"', false)
            ->assertSee('action="/account/properties/submit-selected?browse=brandon"', false)
            ->assertSee('href="'.e($path.'?'.$query).'"', false);
        $this->get('https://canadamb.ca'.$path.'?'.$query)->assertOk()
            ->assertSee('href="'.e($back).'"', false)
            ->assertSee('action="'.$path.'/submit?browse=brandon"', false)
            ->assertSee('href="'.e($path.'/edit?'.$query).'"', false);
        $this->get('https://canadamb.ca'.$path.'/edit?'.$query)->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location === null)
            ->assertSee('action="'.$path.'?browse=brandon"', false);
        $this->get('https://canadamb.ca'.$path.'/duplicate?'.$query)->assertOk()
            ->assertViewHas('item', fn ($item) => (int) $item->location_id === (int) $place->id)
            ->assertSee('action="/account/properties?browse=brandon"', false);
        $this->put('https://canadamb.ca'.$path.'?browse=brandon', $input + ['version' => $draft->fresh()->contentVersion(), 'return_filters' => $filters])
            ->assertRedirect($path.'?'.$query);
        $this->post('https://canadamb.ca'.$path.'/submit?browse=brandon', ['version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner', 'advertising_consent' => '1', 'return_filters' => $filters])
            ->assertRedirect($path.'?'.$query);
        $this->post($base.'/withdraw-selected?browse=brandon', ['properties' => [$draft->id], 'versions' => [$draft->id => $draft->fresh()->contentVersion()], 'confirm_withdraw' => '1', 'return_filters' => $filters])
            ->assertRedirect($back);
        $this->post($base.'/submit-selected?browse=brandon', ['properties' => [$draft->id], 'versions' => [$draft->id => $draft->fresh()->contentVersion()], 'authorization_capacity' => 'owner', 'advertising_consent' => '1', 'return_filters' => $filters])
            ->assertRedirect($back);
        $this->post('https://canadamb.ca'.$path.'/withdraw-review?browse=brandon', ['version' => $draft->fresh()->contentVersion(), 'return_filters' => $filters])
            ->assertRedirect($path.'?'.$query);
        $this->get('https://brandonmb.ca'.$path.'/edit?browse=winnipeg')->assertNotFound();
        $this->delete('https://canadamb.ca'.$path.'?browse=', ['version' => $draft->fresh()->contentVersion(), 'return_filters' => $filters])
            ->assertRedirect('/account/properties?location='.$place->id.'&browse=');
        $this->get('https://canadamb.ca/account/profile?browse=brandon')->assertOk()
            ->assertSee('href="/account/properties?browse=brandon"', false);
        $this->get($base.'/history?browse=')->assertOk()
            ->assertViewHas('items', fn ($items) => $items->total() === 1 && str_contains($items->url(2), 'browse='))
            ->assertSee('name="browse" value=""', false)
            ->assertSee('href="/account/properties?browse="', false);
        $this->get($base.'/new?location=&return_filters[reference]=0')
            ->assertRedirect('/account/properties/new?browse=')->assertSessionHasErrors('return_filters.reference');
        $this->get('https://brandonmb.ca/account/properties?browse=winnipeg')->assertOk()
            ->assertDontSee('name="browse"', false);
    }

    public function test_private_reviewer_retains_queue_filters_and_rejects_stale_incomplete_decisions(): void
    {
        config(['network.property_drafts' => true]);
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $place = Location::where('slug', 'brandon')->sole();
        $draft = PropertyListing::create([
            'owner_id' => $owner->id, 'location_id' => $place->id, 'title' => 'Property 0',
            'description' => 'Private property for review queue regression testing.',
            'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner',
            'price_cents' => 20000000,
        ]);
        $this->actingAs($owner)->post('https://canadamb.ca/account/properties/'.$draft->id.'/submit', [
            'version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner', 'advertising_consent' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('submitted', $draft->fresh()->status);
        $base = 'https://canadamb.ca/admin/properties';
        $path = $base.'/'.$draft->id;
        $this->actingAs($admin)->get($base.'?reference='.$draft->id)->assertOk()->assertSee('1 matching property drafts');
        $this->get($base.'?reference='.($draft->id + 1))->assertOk()->assertSee('0 matching property drafts')->assertDontSee('Property 0');
        $filters = ['status' => 'submitted', 'q' => '0', 'location' => (string) $place->id, 'reference' => (string) $draft->id];
        $query = http_build_query(['return_filters' => $filters], '', '&', PHP_QUERY_RFC3986);
        $back = '/admin/properties?'.http_build_query($filters, '', '&', PHP_QUERY_RFC3986);
        $this->actingAs($admin)->get($base.'?'.http_build_query($filters))->assertOk()
            ->assertSee('href="/admin/properties/'.$draft->id.'?'.e($query).'"', false);
        $this->get($path.'?'.$query)->assertOk()->assertSee('href="'.e($back).'"', false)
            ->assertSee('name="return_filters[q]" value="0"', false);
        $this->post($path, ['version' => str_repeat('0', 64)])->assertConflict();
        $input = ['version' => $draft->fresh()->contentVersion(), 'action' => 'request-changes', 'note' => 'Please verify the property details.'];
        $this->post($path, $input + ['return_filters' => ['status' => 'published']])->assertSessionHasErrors('return_filters.status');
        $this->assertSame('submitted', $draft->fresh()->status);
        $this->post($path, $input + ['return_filters' => $filters + ['page' => 2, 'redirect' => 'https://example.com']])->assertRedirect($back.'&page=2');
        $this->assertSame('changes_requested', $draft->fresh()->status);
        $this->get($path)->assertNotFound();
    }

    public function test_private_review_can_be_reopened_and_withdrawal_is_audited(): void
    {
        config(['network.property_drafts' => true]);
        $owner = User::factory()->create();
        $moderator = User::factory()->create(['role' => 'network_admin']);
        $draft = PropertyListing::create([
            'owner_id' => $owner->id,
            'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Private family property',
            'description' => 'A home draft used to verify the internal review audit.',
            'transaction' => 'sale',
            'property_type' => 'house',
            'seller_type' => 'owner',
            'price_cents' => 22000000,
        ]);
        $path = 'https://brandonmb.ca/account/properties/'.$draft->id;
        $review = 'https://canadamb.ca/admin/properties/'.$draft->id;

        $this->actingAs($owner)->post($path.'/submit', [
            'version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner',
            'advertising_consent' => '1',
        ])->assertRedirect();
        $version = $draft->fresh()->contentVersion();
        $this->actingAs($owner)->post($path.'/withdraw-review', ['version' => $version])->assertRedirect();
        $this->assertSame('draft', $draft->fresh()->status);
        $this->actingAs($moderator)->get($review)->assertNotFound();
        $this->actingAs($owner)->post($path.'/submit', [
            'version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner', 'advertising_consent' => '1',
        ])->assertRedirect();
        $this->actingAs($moderator)->post($review, [
            'version' => $draft->fresh()->contentVersion(), 'action' => 'review', 'note' => 'The authority and property details were checked.',
            'owner_authority_checked' => '1', 'seller_role_checked' => '1',
            'property_details_checked' => '1', 'media_checked' => '1',
        ])->assertRedirect();
        $this->post($review, [
            'version' => $draft->fresh()->contentVersion(), 'action' => 'request-changes',
            'note' => 'Please confirm the updated property description.',
        ])->assertRedirect();
        $this->assertSame('changes_requested', $draft->fresh()->status);

        $this->actingAs($owner)->delete($path)->assertSessionHasErrors('version');
        $this->delete($path, ['version' => str_repeat('0', 64)])->assertConflict();
        $this->assertSame('changes_requested', $draft->fresh()->status);
        $this->delete($path, ['version' => $draft->fresh()->contentVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('archived', $draft->fresh()->status);
        $history = 'https://brandonmb.ca/account/properties/history';
        $this->get($history.'?reference='.$draft->id)->assertOk()->assertSee($draft->title)->assertDontSee($draft->description)->assertDontSee('Create similar draft');
        $this->actingAs($moderator)->get($history)->assertOk()->assertDontSee($draft->title);
        $this->actingAs($owner)->get('https://canadamb.ca/account/properties/history?q=family')->assertOk()->assertSee($draft->title);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'action' => 'property-draft.withdrawn']);
        $this->get($path)->assertNotFound();
        $this->get('https://brandonmb.ca/real-estate/'.$draft->id)->assertNotFound();
    }

    public function test_failed_property_edit_preserves_photo_choices_and_prompts_to_reselect_uploads(): void
    {
        Storage::fake('local');
        config(['network.property_drafts' => true]);
        $owner = User::factory()->create();
        $base = 'https://brandonmb.ca/account/properties';
        $data = [
            'title' => 'Property photo management', 'description' => 'A sufficiently detailed private property description.',
            'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner', 'price' => '250000',
        ];
        $this->actingAs($owner)->post($base, $data + ['photos' => [
            UploadedFile::fake()->image('first.jpg'), UploadedFile::fake()->image('second.jpg'),
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $draft = PropertyListing::sole();
        $path = $base.'/'.$draft->id;
        $initial = $draft->photos()->get();
        $version = $draft->contentVersion();
        $this->from($path.'/edit')->put($path, array_replace($data, [
            'title' => '', 'version' => $version, 'manage_photos' => 1, 'keep_photos' => [$initial[1]->id],
            'new_photos_selected' => '1', 'photos' => [UploadedFile::fake()->image('new.jpg')],
        ]))->assertRedirect($path.'/edit')->assertSessionHasErrors('title')->assertSessionHasInput('new_photos_selected', '1');
        $this->get($path.'/edit')->assertOk()->assertSee('Choose your new photos again.')
            ->assertSee('Previous photo choices restored.')->assertSee('data-saved-photo-position="0"', false)
            ->assertSee('data-reset-photo-changes', false);
        $this->assertCount(2, $draft->photos()->get());
        $this->assertSame($version, $draft->fresh()->contentVersion());
    }

    public function test_retained_property_photos_are_private_scoped_and_version_bound(): void
    {
        Storage::fake('local');
        config(['network.property_drafts' => true]);
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $base = 'https://brandonmb.ca/account/properties';
        $data = [
            'title' => 'Property photo management', 'description' => 'A sufficiently detailed private property description.',
            'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner', 'price' => '250000',
        ];
        $this->actingAs($owner)->post($base, $data + ['photos' => [
            UploadedFile::fake()->image('first.jpg'), UploadedFile::fake()->image('second.jpg'),
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $draft = PropertyListing::sole();
        $path = $base.'/'.$draft->id;
        $initial = $draft->photos()->get();
        $version = $draft->contentVersion();
        $this->put($path, $data + ['version' => $version, 'manage_photos' => 1, 'keep_photos' => [$initial[1]->id, 999999]])
            ->assertSessionHasErrors('photos');
        $this->assertCount(2, $draft->photos()->get());
        $this->put($path, $data + ['version' => $version, 'manage_photos' => 1, 'keep_photos' => $initial->pluck('id')->all()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'property-draft.revised']);
        $this->assertSame($version, $draft->fresh()->contentVersion());
        $this->put($path, $data + ['version' => $version, 'manage_photos' => 1, 'keep_photos' => [$initial[1]->id],
            'photos' => [UploadedFile::fake()->image('third.jpg')]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($initial[1]->id, $draft->photos()->first()->id);
        $this->assertCount(2, $draft->photos()->get());
        $this->get($path.'/media/'.$initial[1]->id.'?size=full')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $directory = Storage::disk('local')->path('property-drafts');
        rename($directory, $directory.'-original');
        symlink($directory.'-original', $directory);
        try {
            $this->get($path.'/media/'.$initial[1]->id.'?size=full')->assertNotFound();
        } finally {
            unlink($directory);
            rename($directory.'-original', $directory);
        }
        $this->get($path.'/duplicate')->assertOk()->assertSee('Property photo management')->assertSee('Private address, legal land description');
        $this->assertDatabaseCount('property_listings', 1);
        $this->actingAs($admin)->get($path.'/duplicate')->assertNotFound();
        $this->get($path.'/media/'.$initial[1]->id.'?size=full')->assertNotFound();
        $this->actingAs($owner);
        Storage::disk('local')->assertMissing($initial[0]->image_path);
        Storage::disk('local')->assertExists($initial[1]->image_path);
        // An incomplete stale edit must conflict before field or photo processing.
        $this->put($path, ['version' => $version])->assertConflict();
        $this->post($path.'/submit', ['version' => $draft->fresh()->contentVersion(), 'authorization_capacity' => 'owner', 'advertising_consent' => '1'])->assertRedirect();
        $reviewVersion = $draft->fresh()->contentVersion();
        $this->actingAs($admin)->get('https://canadamb.ca/admin/properties/'.$draft->id)->assertOk();
        $this->actingAs($owner)->get($base)->assertOk()->assertSee('Return selected properties to draft');
        $this->post($base.'/withdraw-selected', ['properties' => [$draft->id], 'versions' => [$draft->id => str_repeat('0', 64)], 'confirm_withdraw' => '1'])->assertSessionHasErrors('properties');
        $this->assertSame('submitted', $draft->fresh()->status);
        $this->post($base.'/withdraw-selected', ['properties' => [$draft->id], 'versions' => [$draft->id => $reviewVersion], 'confirm_withdraw' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(2, $draft->photos()->get());
        $this->assertSame('draft', $draft->fresh()->status);
    }
}
