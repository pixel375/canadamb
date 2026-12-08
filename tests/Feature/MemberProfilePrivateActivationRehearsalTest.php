<?php

namespace Tests\Feature;

use App\Models\User;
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
