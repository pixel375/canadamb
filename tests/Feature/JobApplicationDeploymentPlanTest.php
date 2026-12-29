<?php

namespace Tests\Feature;

use App\Support\StagedActivationPlan;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JobApplicationDeploymentPlanTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations(): void
    {
        $this->artisan('migrate:fresh', $this->migrateFreshUsing())->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
    }

    public function test_exact_additive_job_schema_requires_the_reviewed_private_preflight(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.prelaunch_password_hash' => password_hash('synthetic-gate', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $name = '2026_12_29_000001_add_job_application_methods';
        $migration = require database_path('migrations/'.$name.'.php');
        $history = DB::table('migrations')->where('migration', $name);
        $record = (array) $history->first();
        $history->delete();
        $migration->down();

        try {
            $pending = 'Standard migration history incomplete; reconcile before ordinary update';
            $this->assertContains($pending, StagedActivationPlan::inspect()['blockers']);
            $this->assertNotContains($pending, StagedActivationPlan::inspect(reviewedJobApplications: true)['blockers']);
            $this->assertContains($pending, StagedActivationPlan::inspect(reviewedDiscussionPhotos: true, reviewedJobApplications: true)['blockers']);
            $this->artisan('network:staged-plan', ['--reviewed-job-application-schema' => true])->assertFailed();

            config(['network.public_indexing_enabled' => true]);
            $this->assertContains($pending, StagedActivationPlan::inspect(reviewedJobApplications: true)['blockers']);
            config(['network.public_indexing_enabled' => false]);

            Schema::table('job_postings', function (Blueprint $table) {
                $table->string('application_email', 254)->nullable();
            });
            $this->assertContains($pending, StagedActivationPlan::inspect(reviewedJobApplications: true)['blockers']);
            DB::table('migrations')->insert($record);
            $this->assertContains('Recorded job application schema is incomplete', StagedActivationPlan::inspect()['blockers']);
        } finally {
            $history->delete();
            if (Schema::hasColumn('job_postings', 'application_email')) {
                Schema::table('job_postings', function (Blueprint $table) {
                    $table->dropColumn('application_email');
                });
            }
            $migration->up();
            DB::table('migrations')->insert($record);
        }
        $this->assertTrue(StagedActivationPlan::inspect()['job_applications_recorded']);
    }
}
