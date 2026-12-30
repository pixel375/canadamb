<?php

namespace Tests\Feature;

use App\Support\StagedActivationPlan;
use App\Support\StagedFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StagedFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_rejects_duplicate_unknown_and_missing_baseline_history(): void
    {
        $row = DB::table('migrations')->orderBy('id')->first();
        $missing = DB::table('migrations')->where('id', '!=', $row->id)->orderBy('id')->first();
        DB::table('migrations')->insert(['migration' => $row->migration, 'batch' => $row->batch]);
        DB::table('migrations')->insert(['migration' => 'unrecognized_fixture', 'batch' => 999]);
        DB::table('migrations')->where('id', $missing->id)->delete();
        $plan = StagedActivationPlan::inspect();
        $this->assertContains('Duplicate recorded migration; reconcile history', $plan['blockers']);
        $this->assertContains('Unrecognized recorded migration; reconcile history', $plan['blockers']);
        $this->assertContains('Standard migration history incomplete; reconcile before ordinary update', $plan['blockers']);
        $this->artisan('network:staged-plan')->assertFailed();
    }

    public function test_homepage_preferences_migration_is_recorded_and_cannot_be_replayed(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.prelaunch_password_hash' => password_hash('synthetic-gate', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $this->assertTrue(StagedActivationPlan::inspect()['homepage_preferences_recorded']);
        DB::table('migrations')->where('migration', '2026_12_30_000001_add_homepage_preferences_to_users')->delete();
        $this->assertContains('Standard migration history incomplete; reconcile before ordinary update',
            StagedActivationPlan::inspect(reviewedHomepage: true)['blockers']);
        $this->artisan('network:staged-plan', ['--reviewed-homepage-preference-schema' => true])->assertFailed();
    }

    public function test_reviewed_category_preflight_accepts_only_exact_pending_private_migration(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.prelaunch_password_hash' => password_hash('synthetic-gate', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $blocker = 'Standard migration history incomplete; reconcile before ordinary update';
        DB::table('migrations')->where('migration', '2026_12_10_000044_add_hunting_trapping_listing_category')->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, true)['blockers']);
        DB::table('listing_categories')->where('slug', 'hunting-trapping')->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect()['blockers']);
        $this->assertContains($blocker, StagedActivationPlan::inspect(true, false, true)['blockers']);
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, true, true)['blockers']);
        $this->assertNotContains($blocker, StagedActivationPlan::inspect(false, false, true)['blockers']);
        $this->artisan('network:staged-plan', ['--reviewed-category' => true])->assertFailed();
        config(['network.public_indexing_enabled' => true]);
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, true)['blockers']);
        config(['network.public_indexing_enabled' => false]);
        DB::table('migrations')->where('migration', '2026_12_09_000043_create_member_weather_preferences')->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, true)['blockers']);
    }

    public function test_reviewed_food_migration_is_single_exact_private_exception(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.prelaunch_password_hash' => password_hash('synthetic-gate', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $blocker = 'Standard migration history incomplete; reconcile before ordinary update';
        DB::table('migrations')->where('migration', '2026_12_13_000045_add_food_listing_category')->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, true)['blockers']);
        DB::table('listing_categories')->where('slug', 'food')->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect()['blockers']);
        $this->assertNotContains($blocker, StagedActivationPlan::inspect(false, false, true)['blockers']);
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, true, true)['blockers']);
        config(['network.public_registration_enabled' => true]);
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, true)['blockers']);
        config(['network.public_registration_enabled' => false]);
        DB::table('migrations')->where('migration', '2026_12_10_000044_add_hunting_trapping_listing_category')->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, true)['blockers']);
    }

    public function test_manifest_covers_every_proposal_and_detects_enabled_missing_schema(): void
    {
        $paths = glob(database_path('proposed-migrations/*.php'));
        $files = array_map(fn ($path) => basename($path, '.php'), $paths);
        $manifest = array_values(array_unique(array_column(StagedFeatures::DEFINITIONS, 0)));
        sort($files);
        sort($manifest);
        $this->assertSame($files, $manifest);
        $plan = StagedActivationPlan::inspect();
        $this->assertSame(29, $plan['core_count']);
        $this->assertSame(2, $plan['commercial_count']);
        $this->assertSame([], $plan['blockers']);
        $this->artisan('network:staged-plan')->assertSuccessful();
        $this->assertFalse(StagedFeatures::inspect()['job_searches']['ready']);
        $this->artisan('network:staged-features')->assertSuccessful();
        config(['network.job_searches' => true]);
        $this->assertTrue(StagedFeatures::inspect()['job_searches']['configured']);
        $this->artisan('network:staged-features')->assertFailed();
        $this->artisan('network:staged-plan')->assertFailed();
    }
}
