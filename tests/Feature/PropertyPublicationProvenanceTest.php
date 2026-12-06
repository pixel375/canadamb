<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\User;
use App\Support\Audit;
use App\Support\NetworkSettings;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PropertyPublicationProvenanceTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations/2026_11_30_000028_create_property_publication_snapshots.php'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-publication-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('property_automatic_publications')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-publication-migrations'])->assertSuccessful();
            DB::table('property_publication_photos')->delete();
            DB::table('property_publications')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations/2026_11_30_000028_create_property_publication_snapshots.php'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_automatic_read_gate_requires_distinct_current_provenance_and_no_fake_reviewer(): void
    {
        $member = User::factory()->create();
        $item = PropertyListing::create(['owner_id' => $member->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Automatic provenance fixture', 'description' => 'Synthetic test only.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000, 'private_address' => 'Private fixture road']);
        $item->forceFill(['status' => 'published'])->save();
        Audit::record('property-publication.authority-confirmed', $member->id, context: ['property' => $item->id]);
        $audit = DB::table('audit_logs')->where('action', 'property-publication.authority-confirmed')->sole();
        $at = now()->toDateTimeString();
        DB::table('property_publications')->insert($item->only(['location_id', 'title', 'description', 'transaction', 'property_type', 'seller_type', 'price_cents']) + [
            'property_listing_id' => $item->id, 'reviewer_id' => null, 'authority_reference' => 'fixture-reference',
            'approved_at' => $at, 'expires_at' => now()->addWeek(),
        ]);
        $detail = 'https://brandonmb.ca/real-estate/'.$item->id;
        config(['network.real_estate_public_listings' => true]);
        $this->get($detail)->assertNotFound();
        config(['network.property_publication_lifecycle' => true]);
        $this->get($detail)->assertNotFound();
        DB::table('property_automatic_publications')->insert([
            'property_listing_id' => $item->id, 'owner_id' => $member->id, 'publication_approved_at' => $at,
            'authority_reference' => 'fixture-reference', 'authority_audit_id' => $audit->id,
            'policy_revision_id' => app(NetworkSettings::class)->state()->published_id,
        ]);
        $this->get($detail)->assertOk()->assertSee($item->title)->assertDontSee('Private fixture road')->assertDontSee('fixture-reference');
        $this->get('https://canadamb.ca/real-estate/'.$item->id)->assertOk();
        $this->assertNull(DB::table('property_publications')->where('property_listing_id', $item->id)->value('reviewer_id'));
        DB::table('property_publications')->where('property_listing_id', $item->id)->update(['authority_reference' => 'different-reference']);
        $this->get($detail)->assertNotFound();
        DB::table('property_publications')->where('property_listing_id', $item->id)->update(['authority_reference' => 'fixture-reference', 'reviewer_id' => $member->id]);
        $this->get($detail)->assertNotFound();
        DB::table('property_publications')->where('property_listing_id', $item->id)->update(['reviewer_id' => null]);
        config(['network.property_publication_lifecycle' => false]);
        $this->get($detail)->assertNotFound();
    }
}
