<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use App\Support\CommunitySuggestions;
use App\Support\LaunchTerms;
use App\Support\OtherRuralRelease;
use App\Support\OtherRuralSchema;
use App\Support\PrelaunchFeatureRelease;
use App\Support\PublicOpeningReadiness;
use App\Support\SignupLocations;
use App\Support\StagedActivationPlan;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class SignupLocationsTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            foreach (array_reverse(array_keys(OtherRuralSchema::MIGRATIONS)) as $migration) {
                $this->artisan('migrate:rollback', ['--path' => ['database/review-migrations/'.$migration.'.php'], '--step' => 1])->assertSuccessful();
            }
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_review_schema_is_recognized_without_changing_frozen_proposal_manifest(): void
    {
        config(['network.signup_locations' => true, 'network.community_suggestions' => true]);
        $plan = StagedActivationPlan::inspect();
        $this->assertSame(29, $plan['core_count']);
        $this->assertSame(2, $plan['commercial_count']);
        $this->assertSame(PrelaunchFeatureRelease::MANIFEST, $plan['manifest_sha256']);
        $this->assertSame([], $plan['blockers']);
        $this->assertTrue($plan['other_rural_review']['schema_ready']);
        $this->assertTrue($plan['other_rural_review']['configured']);
        $this->assertCount(2, $plan['other_rural_review']['migrations']);
        $this->artisan('network:staged-plan')->assertSuccessful();
        DB::table('migrations')->where('migration', array_key_last(OtherRuralSchema::MIGRATIONS))->delete();
        try {
            $this->assertNotEmpty(OtherRuralSchema::inspect()['blockers']);
            $this->artisan('network:staged-plan')->assertFailed();
        } finally {
            DB::table('migrations')->insert(['migration' => array_key_last(OtherRuralSchema::MIGRATIONS), 'batch' => DB::table('migrations')->max('batch')]);
        }
    }

    public function test_other_rural_release_rehearses_exact_schema_without_enabling_feature(): void
    {
        config(['network.signup_locations' => true, 'network.community_suggestions' => false]);
        $this->artisan('migrate:rollback', ['--path' => 'database/review-migrations'])->assertSuccessful();
        try {
            OtherRuralRelease::migrateReviewed(str_repeat('0', 64));
            $this->fail('Unapproved manifest accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('manifest', $exception->getMessage());
        }
        $this->assertFalse(OtherRuralSchema::inspect()['schema_ready']);
        OtherRuralRelease::migrateReviewed(OtherRuralRelease::MANIFEST);
        OtherRuralRelease::migrateReviewed(OtherRuralRelease::MANIFEST);
        $this->assertTrue(OtherRuralSchema::inspect()['schema_ready']);
        $this->assertFalse(config('network.community_suggestions'));
        $this->assertFalse(OtherRuralRelease::markerPresent());
        $this->artisan('network:staged-plan')->assertSuccessful();
    }

    public function test_public_community_registration_waits_for_production_identity_mail(): void
    {
        Notification::fake();
        $this->withoutVite();
        $this->app->instance('env', 'production');
        try {
            config([
                'network.prelaunch' => false,
                'network.staging' => false,
                'network.public_registration_enabled' => true,
                'network.public_indexing_enabled' => false,
                'network.signup_locations' => true,
                'mail.default' => 'log',
                'mail.after_preview' => 'log',
            ]);
            $host = 'https://brandonmb.ca';
            $data = ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION, 'name' => 'Brandon public fixture',
                'email' => 'brandon-public@example.test', 'password' => 'Test4567', 'password_confirmation' => 'Test4567',
                'location_public' => '1'];
            $this->get($host.'/')->assertOk();
            $this->get($host.'/register')->assertStatus(503);
            $csrf = 'public-community-csrf-fixture';
            $this->withSession(['_token' => $csrf])->post($host.'/register', $data + ['_token' => $csrf])->assertStatus(503);
            $this->assertDatabaseCount('users', 0);
            Notification::assertNothingSent();

            config([
                'mail.default' => 'smtp',
                'mail.after_preview' => 'smtp',
                'mail.mailers.smtp.host' => 'smtp.hostinger.com',
                'mail.mailers.smtp.port' => 465,
                'mail.mailers.smtp.scheme' => 'smtps',
                'mail.mailers.smtp.url' => null,
                'mail.mailers.smtp.username' => 'noreply@canadamb.ca',
                'mail.mailers.smtp.password' => 'synthetic-fixture-only',
                'mail.from.address' => 'noreply@canadamb.ca',
                'mail.from.name' => 'CanadaMB',
            ]);
            $this->get($host.'/register')->assertOk();
            $this->withSession(['_token' => $csrf])->post($host.'/register', $data + ['_token' => $csrf])->assertRedirect($host.'/account/verify-email')->assertSessionHasNoErrors();
            $user = User::where('email', $data['email'])->sole();
            $brandon = Location::where('slug', 'brandon')->sole();
            $this->assertDatabaseHas('user_signup_locations', ['user_id' => $user->id, 'location_id' => $brandon->id]);
            Notification::assertSentTo($user, VerifyEmail::class);
            $this->get($host.'/account/verify-email')->assertOk()->assertSee('Check verification');
            $this->get($host.'/robots.txt')->assertSee('Disallow: /');
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_all_public_opening_phases_preserve_both_portals_and_reclosure(): void
    {
        Notification::fake();
        $this->withoutVite();
        $this->app->instance('env', 'production');
        try {
            config([
                'network.staging' => false,
                'network.signup_locations' => true,
                'network.privacy_requests' => true,
                'network.prelaunch_password_hash' => password_hash('phase-fixture', PASSWORD_BCRYPT, ['cost' => 4]),
                'mail.after_preview' => 'smtp',
                'mail.mailers.smtp.host' => 'smtp.hostinger.com',
                'mail.mailers.smtp.port' => 465,
                'mail.mailers.smtp.scheme' => 'smtps',
                'mail.mailers.smtp.url' => null,
                'mail.mailers.smtp.username' => 'noreply@canadamb.ca',
                'mail.mailers.smtp.password' => 'synthetic-fixture-only',
                'mail.from.address' => 'noreply@canadamb.ca',
                'mail.from.name' => 'CanadaMB',
            ]);
            $member = User::factory()->create();
            foreach (['browse', 'signup', 'indexing'] as $phase) {
                config(PublicOpeningReadiness::target($phase, false, false));
                foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                    $home = $this->get($host.'/')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
                    if ($phase === 'indexing') {
                        $home->assertHeaderMissing('X-Robots-Tag');
                        $this->get($host.'/robots.txt')->assertOk()->assertSee('Sitemap: '.$host.'/sitemap.xml');
                        $this->get($host.'/sitemap.xml')->assertOk()->assertSee('<loc>'.$host.'/</loc>', false)
                            ->assertDontSee('/account/')->assertDontSee('/admin/')->assertDontSee('/users/');
                    } else {
                        $home->assertHeader('X-Robots-Tag', 'noindex, nofollow');
                        $this->get($host.'/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
                        $this->get($host.'/sitemap.xml')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                            ->assertHeader('Cache-Control', 'no-store, private');
                    }
                    foreach (['/marketplace', '/community', '/events', '/businesses', '/jobs', '/news', '/privacy-overview'] as $path) {
                        $this->get($host.$path)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
                    }
                    foreach (['/account/profile', '/account/privacy-requests', '/account/data-export', '/account/messages/1/attachments/1'] as $path) {
                        $this->getJson($host.$path)->assertUnauthorized();
                    }
                    $this->get($host.'/app.webmanifest')->assertOk();
                    $registration = $this->get($host.'/register');
                    $registration->assertStatus($phase === 'browse' ? 404 : 200);
                    $registration->assertHeader('X-Robots-Tag', 'noindex, nofollow');
                }
            }
            $this->assertDatabaseCount('users', 1);
            $this->assertDatabaseHas('users', ['id' => $member->id]);
            Notification::assertNothingSent();

            // Stage the deliberately inconsistent flags to prove the password
            // gate still wins over a previously approved public phase.
            config(['network.prelaunch' => true]);
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                foreach (['/', '/register', '/sitemap.xml', '/account/privacy-requests', '/sw.js'] as $path) {
                    $this->get($host.$path)->assertForbidden()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
                }
                $this->get($host.'/robots.txt')->assertSee('Disallow: /')->assertDontSee('Sitemap:');
                $this->get($host.'/app.webmanifest')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_registration_bot_trap_rejects_filled_or_malformed_values_on_both_portals(): void
    {
        Notification::fake();
        config(['network.signup_locations' => true]);
        $brandon = Location::where('slug', 'brandon')->sole();
        $data = ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION, 'name' => 'New member', 'email' => 'trap-test@example.test', 'password' => 'Test4567',
            'password_confirmation' => 'Test4567', 'location_id' => $brandon->id, 'location_public' => '1'];
        foreach (['https://canadamb.ca/register', 'https://brandonmb.ca/register'] as $url) {
            $this->get($url)->assertOk()->assertSee('name="contact_confirmation"', false);
            $this->postJson($url, $data + ['contact_confirmation' => 'filled'])->assertUnprocessable()->assertJsonValidationErrors('name');
            $this->postJson($url, $data + ['contact_confirmation' => ['']])->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_signup_locations', 0);
        Notification::assertNothingSent();
        $this->post('https://canadamb.ca/register', $data + ['contact_confirmation' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_new_imported_community_signup_is_distinct_from_browsing_preference(): void
    {
        Notification::fake();
        config(['network.signup_locations' => true]);
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        try {
            file_put_contents($file, "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\nTST01,Signup Expansion Fixture,Locality,50.1,-99.1,Manitoba\n");
            $this->artisan('locations:import-cgn', ['file' => $file, '--apply' => true, '--rehearsal-only' => true])->assertSuccessful();
        } finally {
            unlink($file);
        }
        $place = Location::where('source_key', 'TST01')->sole();
        $main = 'https://canadamb.ca';
        $data = ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION, 'name' => 'Expansion member',
            'email' => 'expansion@example.test', 'password' => 'Test4567', 'password_confirmation' => 'Test4567',
            'location_id' => $place->id, 'location_public' => '1'];
        $this->get($main.'/register')->assertOk()->assertSee($place->name);
        $this->post('https://brandonmb.ca/register', $data)->assertSessionHasErrors('location_id');
        $this->post($main.'/register', $data)->assertSessionHasNoErrors()->assertRedirect();
        $member = User::where('email', $data['email'])->sole();
        $member->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($member)->get($main.'/account/settings')->assertOk()->assertSee($place->name);
        $this->post($main.'/communities/preference', ['location' => 'brandon'])->assertRedirect();
        $this->assertDatabaseHas('user_signup_locations', ['user_id' => $member->id, 'location_id' => $place->id]);
    }

    public function test_provincial_signup_requires_selectable_community_and_public_acknowledgment(): void
    {
        Notification::fake();
        config(['network.signup_locations' => true]);
        $url = 'https://canadamb.ca/register';
        $brandon = Location::where('slug', 'brandon')->sole();
        $this->get($url)->assertOk()->assertSee('Select a Manitoba community')->assertSee('will be shown on your public profile');
        $data = ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION, 'name' => 'New member', 'email' => 'new@example.test', 'password' => 'Test4567', 'password_confirmation' => 'Test4567'];
        $this->post($url, $data)->assertSessionHasErrors(['location_id', 'location_public']);
        $this->post($url, $data + ['location_id' => 999999, 'location_public' => '1'])->assertSessionHasErrors('location_id');
        $this->post($url, $data + ['location_id' => $brandon->id])->assertSessionHasErrors('location_public');
        $this->post($url, $data + ['location_id' => $brandon->id, 'location_public' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $user = User::where('email', 'new@example.test')->sole();
        $this->assertDatabaseHas('user_signup_locations', ['user_id' => $user->id, 'location_id' => $brandon->id]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($user)->get('https://canadamb.ca/account/settings')->assertOk()->assertSee('Signup community')->assertSee('Brandon')->assertSee('Request a privacy review');
        $this->post('https://canadamb.ca/communities/preference', ['location' => 'winnipeg'])->assertRedirect();
        $this->assertDatabaseHas('user_signup_locations', ['user_id' => $user->id, 'location_id' => $brandon->id]);
        $this->actingAs($user)->post('https://canadamb.ca/account/data-export', ['section' => 'profile', 'current_password' => 'Test4567'])
            ->assertOk()->assertJsonPath('records.0.signup_location_id', $brandon->id);
        $this->post('https://canadamb.ca/account/logout')->assertRedirect();
        $this->get('https://canadamb.ca/users/'.$user->id)->assertOk()->assertSee('Brandon, Manitoba')->assertSee('Signup community')->assertDontSee($user->email);
    }

    public function test_local_signup_cannot_change_its_location_and_uses_central_verification_link(): void
    {
        Notification::fake();
        $url = 'https://brandonmb.ca/register';
        $this->get($url)->assertNotFound();
        config(['network.signup_locations' => true]);
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $this->get($url)->assertOk()->assertSee('This signup is for Brandon')->assertDontSee('name="location_id"', false);
        $data = ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION, 'name' => 'Brandon member', 'email' => 'local@example.test', 'password' => 'Test4567', 'password_confirmation' => 'Test4567', 'location_public' => '1'];
        $this->post($url, $data + ['location_id' => $winnipeg->id])->assertSessionHasErrors('location_id');
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect('https://brandonmb.ca/account/verify-email');
        $user = User::where('email', 'local@example.test')->sole();
        $this->assertDatabaseHas('user_signup_locations', ['user_id' => $user->id, 'location_id' => $brandon->id]);
        $link = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $mail) use ($user, &$link) {
            $link = $mail->toMail($user)->actionUrl;
            $this->assertStringStartsWith('https://canadamb.ca/email/verify/', $link);

            return true;
        });
        $this->post('https://brandonmb.ca/account/logout')->assertRedirect();
        $this->post('https://canadamb.ca/login', ['email' => $user->email, 'password' => 'Test4567'])->assertRedirect();
        $this->get($link)->assertRedirect();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get('https://canadamb.ca/users/'.$user->id)->assertOk()->assertSee('Signup community');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_members_can_filter_public_signup_communities_without_exposing_private_fields(): void
    {
        config(['network.signup_locations' => true]);
        $admin = User::factory()->create(['role' => 'network_admin']);
        $local = User::factory()->create(['name' => 'Local signup fixture']);
        $rural = User::factory()->create(['name' => 'Rural signup fixture']);
        $legacy = User::factory()->create(['name' => 'Legacy signup fixture']);
        $brandon = Location::where('slug', 'brandon')->sole();
        $elkhorn = Location::where('slug', 'elkhorn')->sole();
        DB::table('user_signup_locations')->insert([
            ['user_id' => $local->id, 'location_id' => $brandon->id, 'created_at' => now()],
            ['user_id' => $rural->id, 'location_id' => $elkhorn->id, 'created_at' => now()],
        ]);
        $url = 'https://canadamb.ca/admin/members';
        $this->actingAs($local)->get($url.'?signup_location='.$brandon->id)->assertForbidden();
        $this->actingAs($admin)->get($url.'?signup_location='.$brandon->id)->assertOk()
            ->assertSee($local->name)->assertSee('Signup community: Brandon')
            ->assertDontSee($rural->name)->assertDontSee($legacy->name)->assertDontSee($local->email);
        $this->get($url.'?reference='.$legacy->id)->assertOk()->assertSee($legacy->name)->assertDontSee('Signup community: Not recorded or unavailable');
        $this->getJson($url.'?signup_location=99999999')->assertUnprocessable()->assertJsonValidationErrors('signup_location');
        $this->get('https://brandonmb.ca/admin/members?signup_location='.$brandon->id)->assertNotFound();

        config(['network.signup_locations' => false]);
        $this->get($url.'?signup_location='.$brandon->id)->assertOk()
            ->assertSee($local->name)->assertSee($rural->name)->assertDontSee('name="signup_location"', false)
            ->assertDontSee('Signup community: Brandon');
    }

    public function test_custom_signup_immediately_records_consented_hidden_location(): void
    {
        Notification::fake();
        config(['network.signup_locations' => true, 'network.community_suggestions' => true]);
        $url = 'https://canadamb.ca/register';
        $this->get($url)->assertOk()->assertSee('Other / Custom');
        $data = ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION, 'name' => 'Rural signup', 'email' => 'rural-signup@example.test', 'password' => 'Test4567',
            'password_confirmation' => 'Test4567', 'location_id' => 'other-rural', 'location_public' => '1'];
        $this->post($url, $data)->assertSessionHasErrors('custom_community');
        $this->assertDatabaseCount('users', 0);
        $this->post($url, $data + ['custom_community' => 'rural signup fixture'])->assertSessionHasNoErrors()->assertRedirect();
        $user = User::where('email', $data['email'])->sole();
        $place = Location::where('name', 'Rural Signup Fixture')->sole();
        $this->assertFalse((bool) $place->selectable);
        $this->assertDatabaseHas('user_signup_locations', ['user_id' => $user->id, 'location_id' => $place->id]);
        $this->assertSame('Rural Signup Fixture', SignupLocations::publicName($user->id));
        $this->assertDatabaseCount('pending_signup_communities', 0);
        $this->assertNotContains($place->id, SignupLocations::choices()->pluck('id')->all());
    }

    public function test_legacy_pending_signup_can_be_confirmed_without_administrator_approval(): void
    {
        config(['network.signup_locations' => true, 'network.community_suggestions' => true]);
        $member = User::factory()->create();
        $id = CommunitySuggestions::submit($member, 'legacy rural fixture')['suggestion_id'];
        DB::table('pending_signup_communities')->insert(['user_id' => $member->id, 'suggestion_id' => $id, 'created_at' => now()]);
        $this->assertNull(SignupLocations::publicName($member->id));
        $url = 'https://canadamb.ca/account/settings/signup-community';
        $this->actingAs($member)->get('https://canadamb.ca/account/settings')->assertOk()->assertSee('Other / Custom')->assertDontSee('Awaiting review');
        $this->postJson($url, ['location_id' => 'other-rural', 'custom_community' => 'legacy rural fixture'])->assertUnprocessable();
        $this->post($url, ['location_id' => 'other-rural', 'custom_community' => 'legacy rural fixture', 'location_public' => '1'])->assertRedirect('/account/settings')->assertSessionHasNoErrors();
        $this->assertSame('Legacy Rural Fixture', SignupLocations::publicName($member->id));
        $this->assertDatabaseCount('pending_signup_communities', 0);
        $this->assertFalse((bool) Location::where('name', 'Legacy Rural Fixture')->sole()->selectable);
    }

    public function test_other_rural_signup_resolves_existing_name_without_creating_request(): void
    {
        Notification::fake();
        config(['network.signup_locations' => true, 'network.community_suggestions' => true]);
        $this->post('https://canadamb.ca/register', ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION, 'name' => 'Rural signup', 'email' => 'known-rural@example.test',
            'password' => 'Test4567', 'password_confirmation' => 'Test4567', 'location_id' => 'other-rural',
            'custom_community' => '  bRaNdOn  ', 'location_public' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $user = User::where('email', 'known-rural@example.test')->sole();
        $this->assertSame('Brandon', SignupLocations::publicName($user->id));
        $this->assertDatabaseCount('community_suggestions', 0);
        $this->assertDatabaseCount('pending_signup_communities', 0);
    }

    public function test_previously_linked_alternate_signup_name_reuses_existing_location(): void
    {
        Notification::fake();
        config(['network.signup_locations' => true, 'network.community_suggestions' => true]);
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $brandon = Location::where('slug', 'brandon')->sole();
        $suggestion = CommunitySuggestions::submit($member, 'Alternate signup fixture')['suggestion_id'];
        CommunitySuggestions::review($admin, $suggestion, ['action' => 'link', 'location_id' => $brandon->id, 'review_note' => 'Reviewed against official source.']);
        $this->post('https://canadamb.ca/register', ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION, 'name' => 'Rural signup', 'email' => 'alternate-rural@example.test',
            'password' => 'Test4567', 'password_confirmation' => 'Test4567', 'location_id' => 'other-rural',
            'custom_community' => 'Alternate signup fixture', 'location_public' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $user = User::where('email', 'alternate-rural@example.test')->sole();
        $this->assertSame('Brandon', SignupLocations::publicName($user->id));
        $this->assertDatabaseCount('pending_signup_communities', 0);
    }

    public function test_both_portals_progress_through_opening_phases_and_can_reclose(): void
    {
        $this->withoutVite();
        $hosts = ['https://canadamb.ca', 'https://brandonmb.ca'];
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => [], 'network.staging' => false,
            'network.signup_locations' => true, 'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false, 'network.real_estate_public_listings' => false,
            'network.public_activity_mail' => false, 'mail.default' => 'array']);
        foreach ($hosts as $host) {
            $this->get($host.'/')->assertForbidden();
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Disallow: /');
        }

        config(['network.prelaunch' => false]);
        foreach ($hosts as $host) {
            $this->get($host.'/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($host.'/register')->assertNotFound();
            $this->post($host.'/register', [])->assertNotFound();
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
            $this->get($host.'/account/settings')->assertRedirect();
        }

        config(['network.public_registration_enabled' => true]);
        foreach ($hosts as $host) {
            $this->get($host.'/register')->assertOk();
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
        }

        config(['network.public_indexing_enabled' => true]);
        foreach ($hosts as $host) {
            $this->get($host.'/register')->assertOk();
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Sitemap: '.$host.'/sitemap.xml');
            $this->get($host.'/sitemap.xml')->assertOk()->assertSee($host.'/')->assertDontSee('/account/')->assertDontSee('/auth/');
            $this->get($host.'/account/settings')->assertRedirect();
        }
        $this->assertFalse(config('network.real_estate_public_listings'));
        $this->assertFalse(config('network.public_activity_mail'));

        config(['network.prelaunch' => true, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        foreach ($hosts as $host) {
            $this->get($host.'/')->assertForbidden();
            $this->get($host.'/register')->assertForbidden();
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_prelaunch_gate_and_legacy_profile_remain_safe(): void
    {
        config(['network.signup_locations' => true, 'network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10']]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $legacy = User::factory()->create();
        $this->get('https://canadamb.ca/users/'.$legacy->id)->assertOk()->assertDontSee('Signup community');
        foreach (['https://canadamb.ca/register', 'https://brandonmb.ca/register'] as $url) {
            $this->get($url)->assertNotFound();
            $this->post($url, [])->assertNotFound();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);
        $this->get('https://brandonmb.ca/register')->assertForbidden();
        $this->assertDatabaseCount('user_signup_locations', 0);
    }
}
