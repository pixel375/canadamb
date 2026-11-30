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
