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
use RuntimeException;
use Tests\Support\MemberSchemaRehearsal;
use Tests\Support\SyntheticProfessionalRecovery;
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

    public function test_combined_review_proposals_member_schema_runner_requires_recovery_and_burns_receipts(): void
    {
        if (! SyntheticProfessionalRecovery::enabled()) {
            $this->markTestSkipped('Native synthetic recovery phase only.');
        }
        config(['network.prelaunch' => true, 'network.staging' => false,
            'network.prelaunch_password_hash' => password_hash('isolated-profile-fixture', PASSWORD_BCRYPT, ['cost' => 4]),
            'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        $paths = array_map(fn ($name) => 'database/proposed-migrations/'.$name.'.php', array_keys(StagedActivationPlan::inspect()['migrations']));
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();
        $baseline = MemberProfileTransition::history();
        $candidate = getenv('GITHUB_SHA');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/D', $candidate);
        $source = '51ff404c27ed756415b817560d82083432428299';
        $directory = sys_get_temp_dir().'/cmb-member-'.bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($directory, 0700));
        try {
            $recovery = SyntheticProfessionalRecovery::rehearse('baseline');
            $this->assertSame($recovery['expected'], $recovery['restored']);
            $this->assertSame($recovery['expected'], $recovery['recovered']);
            $this->assertTrue($recovery['source_unchanged']);
            $this->assertTrue($recovery['truncation_rejected']);
            // Independent synthetic media copy, with byte reconciliation.
            $media = random_bytes(512);
            $this->assertSame(512, file_put_contents($directory.'/media-source', $media));
            $this->assertSame(512, file_put_contents($directory.'/media-backup', file_get_contents($directory.'/media-source')));
            $this->assertTrue(copy($directory.'/media-backup', $directory.'/media-restored'));
            $digest = hash_file('sha256', $directory.'/media-source');
            $this->assertSame($digest, hash_file('sha256', $directory.'/media-restored'));
            $database = DB::connection()->getDriverName() === 'sqlite' ? 'sqlite:memory' : 'mariadb:127.0.0.1:3306/canadamb_qa';
            $approval = ['candidate' => $candidate, 'source_release' => $source, 'database' => $database,
                'baseline_sha256' => MemberProfileTransition::fingerprint($baseline), 'files' => MemberProfileTransition::manifest(),
                'nonce' => bin2hex(random_bytes(16)), 'restored_at' => now()->getTimestamp(),
                'database_digest' => $recovery['backup_digest'], 'media_digest' => $digest,
                'database_restored' => true, 'media_restored' => true];
            $runner = new MemberSchemaRehearsal($directory, $candidate, $source);
            $reject = function (array $trusted, array $presented, string $message, ?\Closure $interrupt = null) use ($runner, $baseline): void {
                try {
                    $runner->execute($baseline, $trusted, $presented, $interrupt);
                    $this->fail('Unexpected schema runner success.');
                } catch (RuntimeException $exception) {
                    $this->assertSame($message, $exception->getMessage());
                }
            };
            foreach (array_keys($approval) as $key) {
                $reject($approval, array_replace($approval, [$key => null]), 'Invalid or stale trusted recovery evidence.');
            }
            foreach (['candidate' => 'wrong', 'source_release' => 'wrong', 'database' => 'wrong', 'files' => [],
                'baseline_sha256' => 'wrong', 'nonce' => 'bad', 'restored_at' => now()->getTimestamp() - 901,
                'database_restored' => false, 'media_restored' => false, 'media_digest' => 'bad', 'database_digest' => 'bad'] as $key => $value) {
                $bad = array_replace($approval, [$key => $value]);
                $reject($bad, $bad, 'Invalid or stale trusted recovery evidence.');
            }
            $lock = fopen($directory.'/schema.lock', 'c');
            $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));
            try {
                $reject($approval, $approval, 'Schema rehearsal lock busy.');
            } finally {
                fclose($lock);
            }
            $reject($approval, $approval, 'Injected before DDL', function (string $phase): void {
                if ($phase === 'before') {
                    throw new RuntimeException('Injected before DDL');
                }
            });
            $this->assertSame($baseline, MemberProfileTransition::history());
            $reject($approval, $approval, 'Schema rehearsal receipt already consumed.');
            $approval['nonce'] = bin2hex(random_bytes(16));
            // A fresh independently issued fixture receipt can proceed only
            // while the exact original baseline still exists.
            $reject($approval, $approval, 'Injected between migrations', function (string $phase): void {
                if ($phase === 'between') {
                    throw new RuntimeException('Injected between migrations');
                }
            });
            $this->assertTrue(Schema::hasTable('member_profile_preferences'));
            $this->assertFalse(Schema::hasTable('member_avatars'));
            $reject($approval, $approval, 'Schema rehearsal receipt already consumed.');
            $approval['nonce'] = bin2hex(random_bytes(16));
            $reject($approval, $approval, 'Incompatible member transition baseline.');

            // Discard the disposable CI database, not a production rollback.
            $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
            $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
            $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();
            $this->assertSame($baseline, MemberProfileTransition::history());
            $recovery = SyntheticProfessionalRecovery::rehearse('baseline');
            $this->assertSame($recovery['expected'], $recovery['restored']);
            $this->assertSame($recovery['expected'], $recovery['recovered']);
            $this->assertTrue($recovery['source_unchanged']);
            $approval['database_digest'] = $recovery['backup_digest'];
            $approval['restored_at'] = now()->getTimestamp();
            $approval['nonce'] = bin2hex(random_bytes(16));
            $flags = config('network');
            $before = SyntheticProfessionalRecovery::snapshot();
            $result = $runner->execute($baseline, $approval, $approval);
            $this->assertTrue($result['compatible']);
            $this->assertFalse($result['production_authorized']);
            $this->assertFalse($result['ordinary_guard_accepts']);
            $after = SyntheticProfessionalRecovery::snapshot();
            foreach ($before['tables'] as $table => $state) {
                if (! in_array($table, ['migrations', 'member_profile_preferences', 'member_avatars'], true)) {
                    $this->assertSame($state, $after['tables'][$table], $table);
                }
            }
            $this->assertSame($flags, config('network'));
            $this->assertSame($digest, hash_file('sha256', $directory.'/media-source'));
            $reject($approval, $approval, 'Schema rehearsal receipt already consumed.');
            $approval['nonce'] = bin2hex(random_bytes(16));
            $reject($approval, $approval, 'Incompatible member transition baseline.');
            $this->assertSame($after, SyntheticProfessionalRecovery::snapshot());
        } finally {
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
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
