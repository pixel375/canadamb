<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MemberProfileTransition;
use App\Support\ProfessionalProfileReadiness;
use App\Support\StagedActivationPlan;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MemberProfilePrivateActivationRehearsalTest extends TestCase
{
    use DatabaseMigrations;

    private const PROFILE = '2026_12_06_000036_create_member_profile_preferences';

    private const AVATAR = '2026_12_06_000037_create_member_avatars';

    public function runDatabaseMigrations(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_exact_member_transition_evidence_is_fail_closed_without_production_authority(): void
    {
        $gateHash = password_hash('isolated-profile-fixture', PASSWORD_BCRYPT, ['cost' => 4]);
        config(['network.prelaunch' => true, 'network.prelaunch_password_hash' => $gateHash, 'network.staging' => false,
            'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        $proposals = StagedActivationPlan::inspect()['migrations'];
        $this->artisan('migrate', ['--path' => array_map(
            fn (string $name): string => 'database/proposed-migrations/'.$name.'.php',
            array_keys($proposals)
        )])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();

        $commit = '22f398783c35d0736d6a673fb5b86e3f7436ec2f';
        $baseline = MemberProfileTransition::history();
        $approval = ['scope' => MemberProfileTransition::SCOPE, 'commit' => $commit,
            'manifest_sha256' => MemberProfileTransition::fingerprint(MemberProfileTransition::manifest()),
            'baseline_sha256' => MemberProfileTransition::fingerprint($baseline), 'nonce' => 'isolated-member-fixture'];
        $assess = fn (?array $receipt, bool $consumed = false, string $phase = 'before') => MemberProfileTransition::assess($commit, $baseline, $approval, $receipt, $consumed, $phase);
        $this->assertTrue($assess($approval)['compatible']);
        $this->assertFalse($assess($approval)['production_authorized']);
        $this->assertTrue($assess($approval)['ordinary_guard_accepts']);
        $this->assertFalse($assess(null)['compatible']);
        $this->assertFalse(MemberProfileTransition::assess($commit, $baseline, null, $approval, false, 'before')['compatible']);
        foreach (array_keys($approval) as $field) {
            $this->assertFalse($assess(array_replace($approval, [$field => 'wrong']))['compatible']);
        }
        $this->assertFalse($assess($approval, true)['compatible']);
        $this->assertFalse($assess($approval, false, 'unknown')['compatible']);
        $this->assertFalse($assess($approval, true, 'after')['compatible']);
        foreach (['member_profiles', 'member_avatars', 'agent_profiles', 'staging', 'public_registration_enabled', 'public_indexing_enabled'] as $flag) {
            config(['network.'.$flag => true]);
            $this->assertFalse($assess($approval)['compatible']);
            config(['network.'.$flag => false]);
        }
        foreach (['', 'not-a-password-hash'] as $invalidHash) {
            config(['network.prelaunch_password_hash' => $invalidHash]);
            $this->assertFalse($assess($approval)['compatible']);
        }
        config(['network.prelaunch_password_hash' => $gateHash]);

        $this->artisan('migrate', ['--path' => 'database/review-profile-migrations/'.self::PROFILE.'.php'])->assertSuccessful();
        $this->assertFalse($assess($approval)['compatible']);
        $this->assertFalse($assess($approval, true, 'after')['compatible']);
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => array_map(
            fn (string $name): string => 'database/proposed-migrations/'.$name.'.php',
            array_keys($proposals)
        )])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();
        $this->assertSame($baseline, MemberProfileTransition::history());
        $this->artisan('migrate', ['--path' => [
            'database/review-profile-migrations/'.self::PROFILE.'.php',
            'database/review-avatar-migrations/'.self::AVATAR.'.php',
        ]])->assertSuccessful();
        $complete = MemberProfileTransition::history();
        $this->assertTrue($assess($approval, true, 'after')['compatible'], implode('; ', $assess($approval, true, 'after')['problems']));
        $this->assertFalse($assess($approval, true, 'after')['ordinary_guard_accepts']);
        $this->assertFalse($assess($approval, true, 'after')['production_authorized']);
        $this->assertFalse($assess($approval, false, 'after')['compatible']);
        $this->assertFalse($assess($approval, true, 'before')['compatible']);
        $this->assertSame($complete, MemberProfileTransition::history());
        $this->assertContains('Unrecognized recorded migration; reconcile history', StagedActivationPlan::inspect()['blockers']);

        $historyTable = config('database.migrations.table', 'migrations');
        $avatar = $complete[count($complete) - 1];
        DB::table($historyTable)->where('id', $avatar['id'])->update(['batch' => $avatar['batch'] + 1]);
        $this->assertFalse($assess($approval, true, 'after')['compatible']);
        DB::table($historyTable)->where('id', $avatar['id'])->update(['batch' => $avatar['batch']]);
        DB::table($historyTable)->insert(['migration' => 'unreviewed_fixture', 'batch' => $avatar['batch']]);
        $this->assertFalse($assess($approval, true, 'after')['compatible']);
        DB::table($historyTable)->where('migration', 'unreviewed_fixture')->delete();
        $this->assertSame($complete, MemberProfileTransition::history());
        $this->assertTrue($assess($approval, true, 'after')['compatible']);
    }

    public function test_additive_member_tables_are_separable_but_without_authorization_are_not_deployable(): void
    {
        $proposals = StagedActivationPlan::inspect()['migrations'];
        $this->artisan('migrate', ['--path' => array_map(
            fn (string $name): string => 'database/proposed-migrations/'.$name.'.php',
            array_keys($proposals)
        )])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();

        $historyTable = config('database.migrations.table', 'migrations');
        $history = fn (): array => DB::table($historyTable)->orderBy('id')->pluck('migration')->all();
        $owner = User::factory()->create();
        $baseline = $history();
        $this->assertSame([], StagedActivationPlan::inspect()['blockers']);
        $this->assertFalse(Schema::hasTable('member_profile_preferences'));
        $this->assertFalse(Schema::hasTable('member_avatars'));

        $this->artisan('migrate', ['--path' => 'database/review-profile-migrations/'.self::PROFILE.'.php'])->assertSuccessful();
        $this->assertSame([...$baseline, self::PROFILE], $history());
        $partial = ProfessionalProfileReadiness::inspect();
        $this->assertTrue($partial['flags']['member_profiles']['schema_ready']);
        $this->assertFalse($partial['flags']['member_avatars']['schema_ready']);
        $this->assertContains('Unrecognized recorded migration; reconcile history', StagedActivationPlan::inspect()['blockers']);

        $this->artisan('migrate', ['--path' => 'database/review-avatar-migrations/'.self::AVATAR.'.php'])->assertSuccessful();
        $expected = [...$baseline, self::PROFILE, self::AVATAR];
        $this->assertSame($expected, $history());
        $complete = ProfessionalProfileReadiness::inspect();
        foreach (['member_profiles', 'member_avatars'] as $flag) {
            $this->assertTrue($complete['flags'][$flag]['schema_ready']);
            $this->assertFalse($complete['flags'][$flag]['configured']);
        }
        $this->assertFalse($complete['flags']['member_avatars']['dependencies_ready']);
        $this->assertSame('Legacy schema intact', $complete['report_index_transition']['state']);
        $this->assertSame([], $complete['blockers']);
        $this->assertContains('Unrecognized recorded migration; reconcile history', StagedActivationPlan::inspect()['blockers']);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);

        foreach (['profile' => self::PROFILE, 'avatar' => self::AVATAR] as $directory => $name) {
            $this->artisan('migrate', ['--path' => 'database/review-'.$directory.'-migrations/'.$name.'.php'])->assertSuccessful();
        }
        $this->assertSame($expected, $history());
    }
}
