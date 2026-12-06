<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use App\Support\ProfessionalProfileReadiness;
use App\Support\StagedActivationPlan;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ProfessionalProfileMigrationRehearsalTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->assertTrue(app()->environment('testing'));
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            // Disposable database only, never a production rollback procedure.
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_combined_review_proposals_preserve_existing_records_and_reverse_without_evidence_loss(): void
    {
        $plan = StagedActivationPlan::inspect();
        $baselinePaths = array_map(fn ($name) => 'database/proposed-migrations/'.$name.'.php', array_keys($plan['migrations']));
        $this->artisan('migrate', ['--path' => $baselinePaths])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();
        $owner = User::factory()->create();
        $reporter = User::factory()->create();
        $site = Site::where('code', 'brandon')->sole();
        $property = PropertyListing::create(['owner_id' => $owner->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Existing private property', 'description' => 'Retained fixture.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000, 'private_address' => 'Private fixture road']);
        $report = DB::table('content_reports')->insertGetId(['reporter_id' => $reporter->id, 'site_id' => $site->id,
            'target_type' => 'profile', 'target_id' => $owner->id, 'reason' => 'other', 'explanation' => 'Existing report fixture.',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $baseline = [];
        foreach (['users', 'property_listings', 'content_reports', 'network_configuration', 'businesses', 'business_memberships', 'audit_logs'] as $table) {
            $baseline[$table] = [Schema::getColumnListing($table), DB::table($table)->get()->map(fn ($row) => (array) $row)->all()];
        }
        $before = ProfessionalProfileReadiness::inspect();
        $this->assertFalse($before['schema_ready']);
        $this->assertSame([], $before['blockers']);
        $paths = array_map(fn ($path) => 'database/'.$path.'.php', array_keys(ProfessionalProfileReadiness::PROPOSALS));
        $this->assertCount(8, $paths);
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $after = ProfessionalProfileReadiness::inspect();
        $this->assertTrue($after['schema_ready'], json_encode($after, JSON_THROW_ON_ERROR));
        $this->assertSame([], $after['blockers']);
        $this->assertFalse($after['production_activation_authorized']);
        $this->assertSame($before['manifest_sha256'], $after['manifest_sha256']);
        foreach ($after['flags'] as $flag) {
            $this->assertFalse($flag['configured']);
        }
        foreach ($baseline as $table => [$columns, $rows]) {
            $this->assertEquals($rows, DB::table($table)->get($columns)->map(fn ($row) => (array) $row)->all(), $table);
        }
        $this->assertDatabaseHas('content_reports', ['id' => $report, 'target_generation' => '', 'property_evidence' => null]);
        $this->assertContains('Unrecognized recorded migration; reconcile history', StagedActivationPlan::inspect()['blockers']);
        $history = DB::table('migrations')->count();
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $this->assertSame($history, DB::table('migrations')->count());
        config(['network.member_avatars' => true]);
        $this->assertContains('Professional-profile configuration mismatch: member_avatars', ProfessionalProfileReadiness::inspect()['blockers']);
        config(['network.member_avatars' => false]);
        $this->get('https://brandonmb.ca/real-estate/'.$property->id)->assertNotFound();
        $this->get('https://canadamb.ca/real-estate/'.$property->id)->assertNotFound();

        // Refuse reversal of populated review evidence; no fixture is removed until the guard has been exercised.
        DB::table('member_profile_preferences')->insert(['user_id' => $owner->id, 'hide_all' => true, 'updated_at' => now()]);
        DB::table('content_reports')->where('id', $report)->update(['target_generation' => str_repeat('a', 64), 'property_evidence' => '{}']);
        foreach ([2, 7] as $index) {
            $migration = require base_path($paths[$index]);
            try {
                $migration->down();
                $this->fail('Populated review migration unexpectedly allowed rollback.');
            } catch (RuntimeException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
        $this->assertDatabaseHas('member_profile_preferences', ['user_id' => $owner->id, 'hide_all' => true]);
        $this->assertDatabaseHas('content_reports', ['id' => $report, 'target_generation' => str_repeat('a', 64)]);
        DB::table('member_profile_preferences')->where('user_id', $owner->id)->delete();
        DB::table('content_reports')->where('id', $report)->update(['target_generation' => '', 'property_evidence' => null]);
        $this->artisan('migrate:rollback', ['--path' => $paths])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('content_reports', 'target_generation'));
        $this->assertFalse(ProfessionalProfileReadiness::inspect()['schema_ready']);
        $this->assertSame([], ProfessionalProfileReadiness::inspect()['blockers']);
        $this->assertSame([], StagedActivationPlan::inspect()['blockers']);
        foreach ($baseline as $table => [$columns, $rows]) {
            $this->assertEquals($rows, DB::table($table)->get($columns)->map(fn ($row) => (array) $row)->all(), $table);
        }
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $this->assertTrue(ProfessionalProfileReadiness::inspect()['schema_ready']);
        $this->assertDatabaseHas('content_reports', ['id' => $report, 'target_generation' => '', 'property_evidence' => null]);
    }
}
