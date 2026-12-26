<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use App\Support\AgentProfiles;
use App\Support\ContentReports;
use App\Support\MemberProfileRelease;
use App\Support\PrivacyImpact;
use App\Support\PrivacyPropertyEvidence;
use App\Support\ProfessionalProfileReadiness;
use App\Support\RetentionInventory;
use App\Support\StagedActivationPlan;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\ProfessionalTransitionReview;
use Tests\Support\SyntheticProfessionalRecovery;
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
        if (SyntheticProfessionalRecovery::enabled()) {
            $this->assertSyntheticRecovery('baseline');
        }
        $legacyEvidence = PrivacyPropertyEvidence::inspect($owner->id);
        $this->assertNull($legacyEvidence['counts']['Historical publications involving account (scanned)']);
        $this->assertFalse($legacyEvidence['retention_clearance']);
        $before = ProfessionalProfileReadiness::inspect();
        $this->assertFalse($before['schema_ready']);
        $this->assertSame('Legacy schema intact', $before['report_index_transition']['state']);
        $this->assertSame([], $before['blockers']);
        $paths = array_map(fn ($path) => 'database/'.$path.'.php', array_keys(ProfessionalProfileReadiness::PROPOSALS));
        $this->assertCount(8, $paths);
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $after = ProfessionalProfileReadiness::inspect();
        $this->assertTrue($after['schema_ready'], json_encode($after, JSON_THROW_ON_ERROR));
        $this->assertSame('Generation schema recorded', $after['report_index_transition']['state']);
        $this->assertFalse($after['report_index_transition']['legacy_unique']);
        $this->assertTrue($after['report_index_transition']['generation_unique']);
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
        $this->assertSame('Legacy schema intact', ProfessionalProfileReadiness::inspect()['report_index_transition']['state']);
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

    public function test_reviewed_member_batch_replays_without_changing_migration_history_and_refuses_drift(): void
    {
        $plan = StagedActivationPlan::inspect();
        $paths = array_map(fn ($name) => 'database/proposed-migrations/'.$name.'.php', array_keys($plan['migrations']));
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();

        $this->app->instance('env', 'production');
        try {
            MemberProfileRelease::applyReviewed();
            $history = DB::table('migrations')->orderBy('id')->get()->all();
            $this->assertSame([], MemberProfileRelease::blockers());

            MemberProfileRelease::applyReviewed();
            $this->assertEquals($history, DB::table('migrations')->orderBy('id')->get()->all());

            DB::table('migrations')->where('migration', MemberProfileRelease::names()[0])->delete();
            $this->assertContains('Professional activation schema incomplete or inconsistent.', MemberProfileRelease::blockers());
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Professional activation scope or schema differs.');
            MemberProfileRelease::applyReviewed();
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_report_index_transition_rejects_partial_ddl_and_preserves_legacy_uniqueness(): void
    {
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations/2026_11_24_000003_create_content_reports.php'])->assertSuccessful();
        $reporter = User::factory()->create();
        $owner = User::factory()->create();
        $site = Site::where('code', 'brandon')->sole();
        $otherSite = Site::where('id', '!=', $site->id)->firstOrFail();
        $base = ['reporter_id' => $reporter->id, 'site_id' => $site->id, 'target_type' => 'profile',
            'target_id' => $owner->id, 'reason' => 'other', 'explanation' => 'Original report fixture.',
            'status' => 'resolved', 'reviewer_id' => $owner->id, 'review_note' => 'Existing decision fixture.',
            'resolved_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $id = DB::table('content_reports')->insertGetId($base);
        $this->assertSame(0, DB::table('content_reports')->insertOrIgnore(array_replace($base, ['site_id' => $otherSite->id])));
        $original = (array) DB::table('content_reports')->where('id', $id)->sole();
        $path = 'database/review-property-report-migrations/2026_12_06_000041_extend_content_report_generations.php';

        // Model a partial MariaDB DDL interruption on either engine. The old key still protects reports.
        Schema::table('content_reports', function (Blueprint $table) {
            $table->char('target_generation', 64)->default('');
            $table->json('property_evidence')->nullable();
        });
        $partial = ProfessionalProfileReadiness::inspect();
        $this->assertSame('Partial or unexpected transition — stop', $partial['report_index_transition']['state']);
        $this->assertContains('Content-report index transition incomplete; reconcile before any migration or rollback.', $partial['blockers']);
        $this->assertSame(0, DB::table('content_reports')->insertOrIgnore($base));
        Schema::table('content_reports', function (Blueprint $table) {
            $table->unique(['reporter_id', 'target_type', 'target_id', 'target_generation'], 'content_report_generation_unique');
        });
        $this->assertSame('Partial or unexpected transition — stop', ProfessionalProfileReadiness::inspect()['report_index_transition']['state']);
        $this->assertSame(0, DB::table('content_reports')->insertOrIgnore($base + ['target_generation' => str_repeat('a', 64)]));
        // Reconcile only the disposable, empty extension before exercising the real proposal.
        Schema::table('content_reports', function (Blueprint $table) {
            $table->dropUnique('content_report_generation_unique');
        });
        Schema::table('content_reports', function (Blueprint $table) {
            $table->dropColumn(['target_generation', 'property_evidence']);
        });
        $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        $this->assertEquals($original, (array) DB::table('content_reports')->where('id', $id)->sole(array_keys($original)));
        $this->assertSame(0, DB::table('content_reports')->insertOrIgnore(array_replace($base, ['site_id' => $otherSite->id])));
        $property = array_replace($base, ['target_type' => 'property', 'target_id' => 123, 'status' => 'pending',
            'reviewer_id' => null, 'review_note' => null, 'resolved_at' => null]);
        $first = $property + ['target_generation' => str_repeat('a', 64), 'property_evidence' => '{"title":"First","description":"Original"}'];
        $second = $property + ['target_generation' => str_repeat('b', 64), 'property_evidence' => '{"title":"Second","description":"Replacement"}'];
        $this->assertSame(1, DB::table('content_reports')->insertOrIgnore($first));
        $this->assertSame(0, DB::table('content_reports')->insertOrIgnore(array_replace($first, ['site_id' => $otherSite->id])));
        $this->assertSame(1, DB::table('content_reports')->insertOrIgnore($second));
        $this->assertDatabaseCount('content_reports', 3);
        $this->assertContains('Unrecognized recorded migration; reconcile history', StagedActivationPlan::inspect()['blockers']);
        $migration = require base_path($path);
        try {
            $migration->down();
            $this->fail('Property evidence must prevent reversal.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('property report history', $exception->getMessage());
        }
        $this->assertDatabaseCount('content_reports', 3);
        $this->assertSame('Generation schema recorded', ProfessionalProfileReadiness::inspect()['report_index_transition']['state']);
    }

    public function test_populated_cross_module_evidence_blocks_all_review_rollbacks(): void
    {
        $plan = StagedActivationPlan::inspect();
        $this->artisan('migrate', ['--path' => array_map(fn ($name) => 'database/proposed-migrations/'.$name.'.php', array_keys($plan['migrations']))])->assertSuccessful();
        $paths = array_map(fn ($path) => 'database/'.$path.'.php', array_keys(ProfessionalProfileReadiness::PROPOSALS));
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        config(['network.agent_profiles' => true, 'network.agent_portfolios' => true, 'network.member_profiles' => true,
            'network.member_avatars' => true, 'network.business_verification' => true, 'network.property_drafts' => true,
            'network.real_estate_public_listings' => true, 'network.property_publication_lifecycle' => true, 'network.content_reports' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $reader = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $place = Location::where('slug', 'brandon')->sole();
        $business = Business::create(['slug' => 'integrated-fixture', 'name' => 'Integrated fixture', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        DB::table('business_verifications')->insert(['application_key' => hash('sha256', 'combined-business'), 'business_id' => $business->id,
            'user_id' => $owner->id, 'contact_name' => 'Fixture Contact', 'contact_role' => 'Owner', 'business_email' => 'private@example.test',
            'authority_evidence' => 'Private evidence fixture.', 'reviewer_id' => $admin->id, 'confirmed_at' => now(), 'created_at' => now()]);
        AgentProfiles::submit($owner, ['registered_name' => 'Fixture Agent', 'brokerage_name' => 'Fixture Realty',
            'designation' => 'salesperson', 'registration_reference' => 'PRIVATE-123', 'business_email' => 'private@example.test',
            'business_phone' => '204-555-0100', 'registration_expires_on' => now()->addYear()->toDateString()]);
        AgentProfiles::approve($admin, $owner->id, AgentProfiles::version(AgentProfiles::record($owner->id)), true, true);
        DB::table('member_profile_preferences')->insert(['user_id' => $owner->id, 'hide_all' => true, 'updated_at' => now()]);
        DB::table('member_avatars')->insert(['user_id' => $owner->id, 'generation' => Str::uuid()->toString(), 'updated_at' => now()]);
        $property = PropertyListing::create(['owner_id' => $owner->id, 'location_id' => $place->id,
            'title' => 'Original agent fixture', 'description' => 'A house with a garden.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'agent', 'price_cents' => 20000000, 'private_address' => 'Private fixture road']);
        $path = 'https://brandonmb.ca/account/properties/'.$property->id;
        $detail = 'https://brandonmb.ca/real-estate/'.$property->id;
        $publish = fn () => ['version' => $property->fresh()->contentVersion(), 'authorization_capacity' => 'authorized-agent',
            'advertising_consent' => 1, 'public_copy_confirmed' => 1, 'advertiser_eligibility' => 1];
        $this->actingAs($owner)->post($path.'/publish', $publish())->assertRedirect()->assertSessionHasNoErrors();
        $this->get($detail)->assertOk()->assertDontSee('PRIVATE-123')->assertDontSee('Private fixture road');
        $generation = ContentReports::propertyEvidence($property->id)['target_generation'];
        $report = 'https://brandonmb.ca/account/report/property/'.$property->id;
        $this->actingAs($reader)->post($report, ['reason' => 'misleading', 'explanation' => 'Original advertisement report.', 'generation' => $generation])->assertRedirect()->assertSessionHasNoErrors();
        $first = DB::table('content_reports')->where('target_type', 'property')->sole();
        $this->actingAs($admin)->post('https://canadamb.ca/admin/content-reports/'.$first->id, ['note' => 'Independent review completed.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($path.'/reopen', ['version' => $property->fresh()->contentVersion(), 'confirm_reopen' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $property->refresh()->update(['title' => 'Replacement agent fixture']);
        $this->post($path.'/publish', $publish())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotSame($generation, ContentReports::propertyEvidence($property->id)['target_generation']);
        $this->assertSame('Original agent fixture', json_decode($first->property_evidence, true, flags: JSON_THROW_ON_ERROR)['title']);
        $history = DB::table('property_publication_history')->sole();
        $archived = json_decode($history->record, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Original agent fixture', $archived['snapshot']['title']);
        $this->assertDatabaseHas('audit_logs', ['id' => $archived['automatic']['authority_audit_id']]);
        $this->assertSame([], ProfessionalTransitionReview::historicalEvidenceProblems($history));
        $authority = DB::table('audit_logs')->where('id', $archived['automatic']['authority_audit_id'])->sole();
        $policy = DB::table('configuration_revisions')->where('id', $archived['automatic']['policy_revision_id'])->sole();
        $missing = clone $history;
        $altered = $archived;
        $altered['automatic']['authority_audit_id'] = 0;
        $altered['automatic']['policy_revision_id'] = 0;
        $missing->record = json_encode($altered, JSON_THROW_ON_ERROR);
        $this->assertSame(['Historical authority evidence missing or mismatched.', 'Historical policy revision missing.'], ProfessionalTransitionReview::historicalEvidenceProblems($missing));
        $altered = $archived;
        $altered['automatic']['authority_reference'] = 'mismatched-fixture-reference';
        $missing->record = json_encode($altered, JSON_THROW_ON_ERROR);
        $this->assertSame(['Historical authority evidence missing or mismatched.'], ProfessionalTransitionReview::historicalEvidenceProblems($missing));
        $this->assertSame(1, RetentionInventory::inspect(30)['Historical automatic property authority references (all ages)']);
        $impact = PrivacyImpact::counts($owner->id);
        foreach (['Member profile preferences', 'Member profile pictures', 'Real estate agent application', 'Business verification applications',
            'Agent property associations', 'Automatic property publication records', 'Retired property publications'] as $label) {
            $this->assertSame(1, $impact[$label], $label);
        }
        $plan = PrivacyImpact::erasurePlan($impact, $owner->id);
        $evidence = $plan['property_evidence'];
        $this->assertFalse($plan['execution_allowed']);
        $this->assertFalse($evidence['retention_clearance']);
        $this->assertSame([], $evidence['warnings']);
        $this->assertSame(1, $plan['groups']['Member profile visibility and personal media — review minimization']['Member profile preferences']);
        $this->assertSame(1, $plan['groups']['Professional identity and ownership evidence — preserve pending review']['Business verification applications']);
        foreach (['Current property publication records involving account', 'Current automatic authority records involving account',
            'Historical publications involving account (scanned)', 'Historical agent associations involving account (scanned)',
            'Historical authority audit references involving account (scanned)', 'Historical policy references involving account (scanned)',
            'Property reports involving account (scanned)', 'Reports matching a retired publication generation (scanned)'] as $label) {
            $this->assertSame(1, $evidence['counts'][$label], $label);
        }
        $this->assertSame(0, $evidence['counts']['Historical evidence with missing or mismatched references (scanned)']);
        $this->assertSame(0, $evidence['counts']['Reports without a reconciled generation or captured evidence (scanned)']);
        $this->assertSame(1, PrivacyPropertyEvidence::inspect($reader->id)['counts']['Reports matching a retired publication generation (scanned)']);
        $this->assertSame(1, PrivacyPropertyEvidence::inspect($admin->id)['counts']['Property reports involving account (scanned)']);
        $encoded = json_encode($plan, JSON_THROW_ON_ERROR);
        foreach (['PRIVATE-123', 'private@example.test', 'Private fixture road', 'Private evidence fixture.', 'Original advertisement report.', $generation, $archived['automatic']['authority_reference']] as $private) {
            $this->assertStringNotContainsString($private, $encoded);
        }
        // A policy author is related indirectly even when not the listing owner or reviewer.
        $policyAuthor = User::factory()->create();
        DB::table('configuration_revisions')->where('id', $policy->id)->update(['actor_id' => $policyAuthor->id]);
        $indirect = PrivacyPropertyEvidence::inspect($policyAuthor->id);
        $this->assertSame(1, $indirect['counts']['Historical policy references involving account (scanned)']);
        $this->assertSame(1, $indirect['counts']['Current automatic authority records involving account']);
        DB::table('configuration_revisions')->where('id', $policy->id)->update(['actor_id' => $policy->actor_id]);
        $altered = $archived;
        $altered['automatic']['authority_audit_id'] = 0;
        DB::table('property_publication_history')->where('id', $history->id)->update(['record' => json_encode($altered, JSON_THROW_ON_ERROR)]);
        $damaged = PrivacyPropertyEvidence::inspect($owner->id);
        $this->assertSame(1, $damaged['counts']['Historical evidence with missing or mismatched references (scanned)']);
        $this->assertNotEmpty($damaged['warnings']);
        DB::table('property_publication_history')->where('id', $history->id)->update(['record' => $history->record]);
        foreach (array_reverse($paths) as $reviewPath) {
            $migration = require base_path($reviewPath);
            try {
                $migration->down();
                $this->fail('Populated review migration unexpectedly allowed reversal: '.$reviewPath);
            } catch (RuntimeException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
        $this->assertTrue(ProfessionalProfileReadiness::inspect()['schema_ready']);
        $this->assertDatabaseHas('content_reports', ['id' => $first->id, 'target_generation' => $generation, 'status' => 'resolved']);
        $this->assertDatabaseHas('property_publication_history', ['id' => $history->id]);
        $this->assertEquals($authority, DB::table('audit_logs')->where('id', $authority->id)->sole());
        $this->assertEquals($policy, DB::table('configuration_revisions')->where('id', $policy->id)->sole());
        $this->assertEquals($history, DB::table('property_publication_history')->where('id', $history->id)->sole());
        $this->assertDatabaseHas('agent_property_links', ['property_listing_id' => $property->id]);
        config(['network.real_estate_public_listings' => false, 'network.agent_portfolios' => false, 'network.member_profiles' => false, 'network.member_avatars' => false]);
        $this->get($detail)->assertNotFound();
        $this->get('https://canadamb.ca/real-estate/'.$property->id)->assertNotFound();
        $this->assertDatabaseHas('member_profile_preferences', ['user_id' => $owner->id, 'hide_all' => true]);
        $this->assertSame($evidence, PrivacyPropertyEvidence::inspect($owner->id));
        if (SyntheticProfessionalRecovery::enabled()) {
            $this->assertSyntheticRecovery('populated');
        }
    }

    public function test_review_transition_is_commit_bound_and_fails_closed_on_incomplete_receipts_or_history(): void
    {
        $plan = StagedActivationPlan::inspect();
        $this->artisan('migrate', ['--path' => array_map(fn ($name) => 'database/proposed-migrations/'.$name.'.php', array_keys($plan['migrations']))])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();
        config(['network.prelaunch' => true, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        $baseline = ProfessionalTransitionReview::history();
        $manifest = ProfessionalTransitionReview::manifest();
        $approval = ['scope' => 'isolated-schema-review', 'commit' => ProfessionalTransitionReview::REVIEWED_COMMIT,
            'manifest_sha256' => ProfessionalTransitionReview::fingerprint($manifest),
            'baseline_sha256' => ProfessionalTransitionReview::fingerprint($baseline), 'nonce' => 'disposable-fixture-only'];
        $before = fn (?array $trusted, ?array $receipt, bool $used = false) => ProfessionalTransitionReview::assess($trusted, $receipt, $baseline, $used, 'before');
        $after = fn (?array $receipt, bool $used = true) => ProfessionalTransitionReview::assess($approval, $receipt, $baseline, $used, 'after');
        $this->assertTrue($before($approval, $approval)['review_compatible']);
        $this->assertTrue($before($approval, $approval)['ordinary_guard_accepts']);
        $this->assertFalse($before($approval, $approval)['production_authorized']);
        $this->assertFalse($before(null, $approval)['review_compatible']);
        $this->assertFalse($before($approval, null)['review_compatible']);
        foreach (['commit', 'manifest_sha256', 'baseline_sha256', 'scope', 'nonce'] as $field) {
            $changed = array_replace($approval, [$field => 'wrong-fixture-value']);
            $this->assertFalse($before($approval, $changed)['review_compatible'], $field);
            if ($field !== 'nonce') {
                $this->assertFalse($before($changed, $changed)['review_compatible'], $field);
            }
        }
        $this->assertFalse($before($approval, $approval, true)['review_compatible']);
        config(['network.prelaunch' => false]);
        $this->assertFalse($before($approval, $approval)['review_compatible']);
        config(['network.prelaunch' => true, 'network.member_profiles' => true]);
        $this->assertFalse($before($approval, $approval)['review_compatible']);
        config(['network.member_profiles' => false]);

        $paths = array_map(fn ($path) => 'database/'.$path.'.php', array_keys($manifest));
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $this->assertTrue($after($approval)['review_compatible'], json_encode($after($approval), JSON_THROW_ON_ERROR));
        $this->assertFalse($after($approval)['ordinary_guard_accepts']);
        $this->assertFalse($after($approval)['production_authorized']);
        $this->assertFalse($after($approval, false)['review_compatible']);
        $this->assertFalse($after(null)['review_compatible']);
        $this->assertFalse($before($approval, $approval)['review_compatible']);
        $last = DB::table('migrations')->orderByDesc('id')->first();
        DB::table('migrations')->where('id', $last->id)->delete();
        $this->assertFalse($after($approval)['review_compatible']);
        DB::table('migrations')->insert((array) $last);
        $this->assertTrue($after($approval)['review_compatible']);
        DB::table('migrations')->where('id', $last->id)->update(['batch' => $last->batch + 1]);
        $this->assertFalse($after($approval)['review_compatible']);
        DB::table('migrations')->where('id', $last->id)->update(['batch' => $last->batch]);
        $this->assertTrue($after($approval)['review_compatible']);

        // Empty review schemas can reverse, but this is not a recovery procedure
        // for populated production data or authorization to reuse a receipt.
        $this->artisan('migrate:rollback', ['--path' => $paths])->assertSuccessful();
        $this->assertSame($baseline, ProfessionalTransitionReview::history());
        $this->assertTrue($before($approval, $approval)['ordinary_guard_accepts']);
        $this->assertFalse($before($approval, $approval, true)['review_compatible']);
        $this->assertFalse($after($approval)['review_compatible']);
    }

    private function assertSyntheticRecovery(string $phase): void
    {
        $result = SyntheticProfessionalRecovery::rehearse($phase);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $result['backup_digest']);
        $this->assertTrue($result['truncation_rejected']);
        $this->assertTrue($result['source_unchanged']);
        $this->assertSame($result['expected'], $result['restored']);
        $this->assertNotSame($result['expected']['history'], $result['interrupted']['history']);
        $this->assertNotSame($result['expected'], $result['interrupted']);
        $this->assertSame($result['expected'], $result['recovered']);
        $this->assertSame([], $result['recovered']['history_problems']);
        if ($phase === 'baseline') {
            $this->assertSame([], $result['recovered']['ordinary_guard']);
            $this->assertFalse($result['recovered']['review_schema_ready']);
        } else {
            $this->assertTrue($result['recovered']['review_schema_ready']);
            $this->assertContains('Unrecognized recorded migration; reconcile history', $result['recovered']['ordinary_guard']);
            $this->assertContains('Historical authority evidence missing or mismatched.', $result['interrupted']['history_problems']);
            $this->assertNotSame($result['expected']['tables']['member_profile_preferences'], $result['interrupted']['tables']['member_profile_preferences']);
            foreach (['real_estate_agent_profiles', 'business_verifications', 'member_profile_preferences', 'member_avatars', 'agent_property_links',
                'property_automatic_publications', 'property_publication_history', 'content_reports', 'audit_logs', 'configuration_revisions'] as $table) {
                $this->assertGreaterThan(0, $result['recovered']['tables'][$table]['count'], $table);
            }
        }
    }
}
