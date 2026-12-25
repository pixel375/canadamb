<?php

namespace Tests\Feature;

use App\Support\StagedActivationPlan;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberIpDeploymentPlanTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations(): void
    {
        // This test exercises a missing table. Start from a disposable fresh
        // schema, and let the next RefreshDatabase test rebuild its own schema.
        // Legacy SQLite migration down methods cannot roll back all indexes.
        $this->artisan('migrate:fresh', $this->migrateFreshUsing())->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
    }

    public function test_single_exact_ip_schema_is_only_allowed_in_reviewed_private_preflight(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.prelaunch_password_hash' => password_hash('synthetic-gate', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $blocker = 'Standard migration history incomplete; reconcile before ordinary update';
        $migration = '2026_12_24_210000_create_member_ip_records_table';
        $row = DB::table('migrations')->where('migration', $migration)->first();
        DB::table('migrations')->where('migration', $migration)->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, false, true)['blockers']);
        Schema::drop('member_ip_records');
        try {
            $this->assertContains($blocker, StagedActivationPlan::inspect()['blockers']);
            $this->assertNotContains($blocker, StagedActivationPlan::inspect(false, false, false, true)['blockers']);
            $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, true, true)['blockers']);
            $this->artisan('network:staged-plan', ['--reviewed-member-ip-schema' => true])->assertFailed();
            config(['network.public_registration_enabled' => true]);
            $this->assertContains($blocker, StagedActivationPlan::inspect(false, false, false, true)['blockers']);
        } finally {
            (require database_path('migrations/'.$migration.'.php'))->up();
            DB::table('migrations')->insert((array) $row);
        }
    }
}
