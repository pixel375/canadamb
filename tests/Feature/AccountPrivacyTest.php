<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AgentProfiles;
use App\Support\DirectMessaging;
use App\Support\LaunchGovernance;
use App\Support\MemberEmailPreferences;
use App\Support\MemberProfiles;
use App\Support\PrivacyImpact;
use App\Support\PrivacyRequests;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountPrivacyTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('account_privacy_requests')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_impact_counts_member_oauth_relationships_without_exposing_credentials(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$member, $other] as $user) {
            $id = str_pad((string) $user->id, 80, 'a');
            DB::table('oauth_access_tokens')->insert(['id' => $id, 'user_id' => $user->id, 'client_id' => '00000000-0000-0000-0000-000000000001', 'revoked' => false]);
            DB::table('oauth_refresh_tokens')->insert(['id' => $id, 'access_token_id' => $id, 'revoked' => false]);
            DB::table('oauth_auth_codes')->insert(['id' => $id, 'user_id' => $user->id, 'client_id' => '00000000-0000-0000-0000-000000000001', 'revoked' => false]);
        }
        $counts = PrivacyImpact::counts($member->id);
        $this->assertSame(1, $counts['OAuth access tokens']);
        $this->assertSame(1, $counts['OAuth refresh tokens linked to member access tokens']);
        $this->assertSame(1, $counts['OAuth authorization codes']);
        $this->assertStringNotContainsString(str_pad((string) $member->id, 80, 'a'), json_encode($counts));
        $this->assertDatabaseCount('oauth_refresh_tokens', 2);
    }

    public function test_erasure_preview_maps_email_records_without_exposing_routing_metadata_or_deleting(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $fingerprint = str_repeat('a', 64);
        foreach ([$member, $other] as $user) {
            DB::table('member_email_preferences')->insert(['user_id' => $user->id, 'messages' => false]);
            DB::table('transactional_email_events')->insert([
                'user_id' => $user->id,
                'kind' => 'message',
                'event_id' => 85941,
                'recipient_fingerprint' => $fingerprint,
                'created_at' => now(),
            ]);
        }

        $counts = PrivacyImpact::counts($member->id);
        $plan = PrivacyImpact::erasurePlan($counts, $member->id);
        $this->assertSame(1, $counts['Email preferences'] ?? null);
        $this->assertSame(1, $counts['Transactional email delivery records'] ?? null);
        $this->assertArrayHasKey('Email preferences', $plan['groups']['Credentials and private preferences — review revocation']);
        $this->assertArrayHasKey('Transactional email delivery records', $plan['groups']['Evidence, operator history and other records — review retention']);
        $this->assertNotContains('member_email_preferences.user_id', $plan['unknown_references']);
        $this->assertNotContains('transactional_email_events.user_id', $plan['unknown_references']);
        $this->assertStringNotContainsString($fingerprint, json_encode($plan));
        $this->assertStringNotContainsString('85941', json_encode($plan));
        $this->assertFalse($plan['execution_allowed']);
        $this->assertDatabaseCount('member_email_preferences', 2);
        $this->assertDatabaseCount('transactional_email_events', 2);
    }

    public function test_erasure_plan_flags_unmapped_schema_without_executing_changes(): void
    {
        $member = User::factory()->create();
        Schema::create('privacy_test_unmapped', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_reference')->constrained('users')->restrictOnDelete();
        });
        try {
            DB::table('privacy_test_unmapped')->insert(['member_reference' => $member->id]);
            $counts = PrivacyImpact::counts($member->id);
            $plan = PrivacyImpact::erasurePlan($counts, $member->id);
            $this->assertFalse($plan['execution_allowed']);
            $this->assertTrue($plan['schema_scan_complete']);
            $this->assertContains('privacy_test_unmapped.member_reference', $plan['unknown_references']);
            $this->assertNotContains('conversations.buyer_id', $plan['unknown_references']);
            $this->assertEquals($counts, array_merge(...array_values($plan['groups'])));
            $this->assertDatabaseHas('users', ['id' => $member->id]);
            $this->assertDatabaseHas('privacy_test_unmapped', ['member_reference' => $member->id]);
        } finally {
            Schema::dropIfExists('privacy_test_unmapped');
        }
    }

    public function test_data_review_response_requires_explicit_confirmation_and_never_closes_deletion(): void
    {
        config(['network.privacy_requests' => true]);
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $data = ['kind' => 'data-review', 'confirm_request' => '1', 'current_password' => 'password'];
        $this->actingAs($member)->post('https://canadamb.ca/account/privacy-requests', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('https://canadamb.ca/account/privacy-requests', array_replace($data, ['kind' => 'deletion']))->assertRedirect()->assertSessionHasNoErrors();
        $review = DB::table('account_privacy_requests')->where('kind', 'data-review')->first();
        $deletion = DB::table('account_privacy_requests')->where('kind', 'deletion')->first();
        $governance = app(LaunchGovernance::class)->inspect();
        $this->assertSame(2, $governance['privacy_open_requests']);
        $this->assertSame(2, $governance['privacy_waiting_initial_response']);
        $base = 'https://canadamb.ca/admin/privacy-requests/';
        $input = ['note' => 'Verified private response recorded.', 'current_password' => 'password', 'version' => PrivacyRequests::reviewVersion($review)];
        $this->actingAs($admin)->post($base.$review->id, $input + ['decision' => 'responded', 'confirm_response' => '1'])->assertSessionHasErrors('decision');
        $this->post($base.$review->id, $input)->assertRedirect()->assertSessionHasNoErrors();
        $input['version'] = PrivacyRequests::reviewVersion(DB::table('account_privacy_requests')->where('id', $review->id)->first());
        $this->post($base.$review->id, $input + ['decision' => 'responded'])->assertSessionHasErrors('confirm_response');
        $this->post($base.$deletion->id, array_replace($input, ['version' => PrivacyRequests::reviewVersion($deletion)]) + ['decision' => 'responded', 'confirm_response' => '1'])->assertSessionHasErrors('decision');
        $this->post($base.$review->id, $input + ['decision' => 'responded', 'confirm_response' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_privacy_requests', ['id' => $review->id, 'status' => 'responded']);
        $this->assertDatabaseHas('account_privacy_requests', ['id' => $deletion->id, 'status' => 'pending']);
        $governance = app(LaunchGovernance::class)->inspect();
        $this->assertSame(1, $governance['privacy_open_requests']);
        $this->assertSame(1, $governance['privacy_waiting_initial_response']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.privacy-response-recorded', 'actor_id' => $admin->id]);
        $this->actingAs($member)->get('https://brandonmb.ca/account/privacy-requests?status=responded')->assertOk()
            ->assertSee('Responded')->assertSee('Initial response recorded')->assertDontSee($input['note']);
        $this->assertDatabaseHas('users', ['id' => $member->id]);
    }

    public function test_initial_response_is_attested_private_and_keeps_deletion_open(): void
    {
        config(['network.privacy_requests' => true]);
        $member = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $url = 'https://canadamb.ca/account/privacy-requests';
        $queue = 'https://canadamb.ca/admin/privacy-requests';
        $data = ['kind' => 'deletion', 'confirm_request' => '1', 'current_password' => 'password'];
        foreach ([$member, $other] as $user) {
            $this->actingAs($user)->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        }
        $id = (int) DB::table('account_privacy_requests')->where('user_id', $member->id)->value('id');
        $otherId = (int) DB::table('account_privacy_requests')->where('user_id', $other->id)->value('id');
        DB::table('account_privacy_requests')->where('id', $id)->update(['created_at' => now()->subDays(14)]);
        $item = DB::table('account_privacy_requests')->where('id', $id)->first();
        $this->actingAs($member)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('Awaiting initial response');
        $this->actingAs($other)->get($url)->assertOk()->assertDontSee('Reference #'.$id);
        $this->post($queue.'/'.$id, ['decision' => 'initial-response'])->assertForbidden();
        $this->actingAs($admin)->get($queue.'?response=waiting')->assertOk()
            ->assertViewHas('waiting', 2)->assertViewHas('acknowledged', 0)
            ->assertSee('Reference #'.$id)->assertSee('Past weekday target')->assertSee('Reference #'.$otherId);
        $this->get($queue.'?response=invalid')->assertSessionHasErrors('response');
        $input = [
            'note' => 'Synthetic internal response review note.',
            'current_password' => 'password',
            'version' => PrivacyRequests::reviewVersion($item),
            'decision' => 'initial-response',
        ];
        $this->post($queue.'/'.$id, $input)->assertSessionHasErrors(['confirm_identity', 'confirm_response']);
        $confirmed = $input + ['confirm_identity' => '1', 'confirm_response' => '1'];
        $this->post($queue.'/'.$id, array_replace($confirmed, ['current_password' => 'wrong']))->assertSessionHasErrors('current_password');
        $this->assertDatabaseMissing('audit_logs', ['action' => PrivacyRequests::INITIAL_RESPONSE]);
        $this->post($queue.'/'.$id, $confirmed + ['return_filters' => ['response' => 'waiting']])
            ->assertRedirect('/admin/privacy-requests?response=waiting')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('account_privacy_requests', ['id' => $id, 'status' => 'in-review', 'reviewer_id' => $admin->id]);
        $this->assertDatabaseHas('users', ['id' => $member->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => PrivacyRequests::INITIAL_RESPONSE, 'actor_id' => $admin->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.privacy-response-recorded']);
        $updated = DB::table('account_privacy_requests')->where('id', $id)->first();
        $this->post($queue.'/'.$id, array_replace($confirmed, ['version' => PrivacyRequests::reviewVersion($updated)]))
            ->assertSessionHasErrors('decision');
        $this->assertSame(1, DB::table('audit_logs')->where('action', PrivacyRequests::INITIAL_RESPONSE)->count());
        $this->get($queue.'?response=waiting')->assertOk()->assertViewHas('waiting', 1)->assertViewHas('acknowledged', 1)
            ->assertDontSee('Reference #'.$id)->assertSee('Reference #'.$otherId);
        $this->get($queue.'?response=recorded')->assertOk()->assertSee('Reference #'.$id)->assertDontSee('Reference #'.$otherId)
            ->assertSee('Initial response recorded')->assertSee('name="return_filters[response]" value="recorded"', false);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->actingAs($member)->get('https://'.$host.'/account/privacy-requests')->assertOk()
                ->assertSee('Initial response recorded')->assertSee('Your request remains open while reviewed.')
                ->assertDontSee($input['note'])->assertDontSee('Reference #'.$otherId);
        }
        $this->actingAs($other)->get($url)->assertOk()->assertDontSee('Initial response recorded')->assertDontSee($input['note']);
        $this->assertSame('2026-12-11', PrivacyRequests::responseTarget('2026-12-04 15:00:00')->toDateString());
    }

    public function test_temporary_browsing_scope_survives_account_settings_and_privacy_history(): void
    {
        $this->artisan('migrate', ['--path' => 'database/review-profile-migrations'])->assertSuccessful();
        try {
            config(['network.privacy_requests' => true, 'network.member_profiles' => true,
                'network.direct_messaging' => true, 'network.extended_messaging' => true]);
            $member = User::factory()->create();
            $base = 'https://canadamb.ca';
            $settings = $base.'/account/settings';
            $privacy = $base.'/account/privacy-requests';
            $this->actingAs($member)->withCookie('canadamb_community', 'winnipeg')
                ->get($base.'/account/profile?browse=brandon')->assertOk()
                ->assertSee('href="/account/settings?browse=brandon"', false);
            $this->get($settings.'?browse=brandon')->assertOk()
                ->assertSee('href="/account/profile?browse=brandon"', false)
                ->assertSee('href="/account/privacy-requests?browse=brandon"', false)
                ->assertSee('href="/account/blocked-members?browse=brandon"', false)
                ->assertSee('action="/account/settings?browse=brandon"', false)
                ->assertSee('action="/account/settings/email-preferences?browse=brandon"', false)
                ->assertSee('action="/account/settings/public-profile?browse=brandon"', false)
                ->assertSee('action="/account/messages/preferences?browse=brandon"', false);
            $this->post($settings.'?browse=brandon', ['name' => 'Scope test member', 'version' => $member->fresh()->profileVersion()])
                ->assertRedirect('/account/settings?browse=brandon');
            $this->assertDatabaseHas('users', ['id' => $member->id, 'name' => 'Scope test member']);
            $this->post($settings.'/email-preferences?browse=brandon', ['messages' => '0', 'notifications' => '1',
                'email_version' => MemberEmailPreferences::version(MemberEmailPreferences::forMember($member->id))])
                ->assertRedirect('/account/settings?browse=brandon');
            $this->assertFalse(MemberEmailPreferences::forMember($member->id)['messages']);
            $this->post($settings.'/public-profile?browse=brandon', ['profile_version' => MemberProfiles::version(MemberProfiles::preferences($member->id)), 'hide_all' => '1'])
                ->assertRedirect('/account/settings?browse=brandon');
            $this->assertTrue(MemberProfiles::preferences($member->id)['hide_all']);
            $this->post($base.'/account/messages/preferences?browse=brandon', ['member_messages' => '1', 'official_messages' => '0',
                'version' => DirectMessaging::version(DirectMessaging::preferences($member->id))])
                ->assertRedirect('/account/settings?browse=brandon');
            $this->assertTrue(DirectMessaging::preferences($member->id)['member_messages']);
            $this->post($settings.'/weather-location?browse=', ['action' => 'reset'])->assertRedirect('/account/settings?browse=#weather-location-heading');
            $this->get($base.'/account/blocked-members?browse=brandon')->assertOk()
                ->assertSee('href="/account/settings?browse=brandon"', false);
            $this->get($base.'/account/listing-reports?browse=brandon')->assertOk()
                ->assertSee('href="/account/settings?browse=brandon"', false);
            $this->get($privacy.'?browse=brandon')->assertOk()
                ->assertSee('href="/account/settings?browse=brandon"', false)
                ->assertSee('action="/account/privacy-requests?browse=brandon"', false)
                ->assertSee('name="browse" value="brandon"', false)
                ->assertSee('href="/account/privacy-requests?browse=brandon#privacy-history"', false);
            $this->post($privacy.'?browse=brandon', ['kind' => 'data-review', 'current_password' => 'password', 'confirm_request' => '1'])
                ->assertRedirect('/account/privacy-requests?browse=brandon');
            $id = DB::table('account_privacy_requests')->where('user_id', $member->id)->value('id');
            $this->get($privacy.'?kind=data-review&browse=brandon')->assertOk()
                ->assertViewHas('items', fn ($items) => $items->total() === 1 && str_contains($items->url(2), 'browse=brandon'))
                ->assertSee('action="/account/privacy-requests/'.$id.'/withdraw?browse=brandon"', false)
                ->assertSee('name="return_filters[kind]" value="data-review"', false);
            $this->post($privacy.'/'.$id.'/withdraw?browse=', ['current_password' => 'password', 'return_filters' => ['kind' => 'data-review']])
                ->assertRedirect('/account/privacy-requests?kind=data-review&browse=#privacy-history');
            $this->assertDatabaseHas('account_privacy_requests', ['id' => $id, 'status' => 'withdrawn']);
            $this->assertDatabaseHas('users', ['id' => $member->id]);
            $this->get($privacy.'?reference=0&browse=brandon')->assertRedirect('/account/privacy-requests?browse=brandon')
                ->assertSessionHasErrors('reference');
            $this->get($settings)->assertOk()->assertSee('href="/account/profile"', false);
            $this->get('https://brandonmb.ca/account/settings?browse=winnipeg')->assertOk()
                ->assertSee('href="/account/profile"', false)
                ->assertDontSee('action="/account/settings?browse=', false);
        } finally {
            DB::table('member_profile_preferences')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-profile-migrations'])->assertSuccessful();
        }
    }

    public function test_agent_application_scope_is_preserved_without_approving_or_publishing(): void
    {
        $this->artisan('migrate', ['--path' => 'database/review-agent-migrations'])->assertSuccessful();
        try {
            config(['network.agent_profiles' => true, 'network.property_drafts' => true]);
            $member = User::factory()->create();
            $base = 'https://canadamb.ca/account/agent-profile';
            $this->actingAs($member)->withCookie('canadamb_community', 'winnipeg')
                ->get('https://canadamb.ca/account/properties/new?browse=brandon')->assertOk()
                ->assertSee('href="/account/agent-profile?browse=brandon"', false);
            $this->get($base.'?browse=brandon')->assertOk()
                ->assertSee('href="/account/properties?browse=brandon"', false)
                ->assertSee('action="/account/agent-profile?browse=brandon"', false);
            $this->post($base.'?browse=brandon', [
                'registered_name' => 'Synthetic agent', 'brokerage_name' => 'Fixture brokerage', 'designation' => 'salesperson',
                'registration_reference' => 'fixture-registration', 'registration_expires_on' => now()->addYear()->toDateString(),
                'business_email' => 'fixture@example.test', 'business_phone' => '204-555-0100',
            ])->assertRedirect('/account/agent-profile?browse=brandon');
            $profile = AgentProfiles::record($member->id);
            $this->assertSame('pending', $profile->status);
            $this->assertNull(AgentProfiles::approvedCard($member->id));
            $this->get($base.'?browse=')->assertOk()
                ->assertSee('href="/account/properties?browse="', false)
                ->assertSee('action="/account/agent-profile/withdraw?browse="', false);
            $this->post($base.'/withdraw?browse=', ['version' => AgentProfiles::version($profile)])
                ->assertRedirect('/account/agent-profile?browse=');
            $this->assertSame('withdrawn', AgentProfiles::record($member->id)->status);
            $this->assertNull(AgentProfiles::approvedCard($member->id));
            $this->get('https://brandonmb.ca/account/agent-profile?browse=winnipeg')->assertOk()
                ->assertSee('href="/account/properties"', false)
                ->assertDontSee('action="/account/agent-profile?browse=', false);
        } finally {
            DB::table('real_estate_agent_profiles')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-agent-migrations'])->assertSuccessful();
        }
    }

    public function test_privacy_intake_is_password_confirmed_private_and_never_deletes(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $url = 'https://canadamb.ca/account/privacy-requests';
        $queue = 'https://canadamb.ca/admin/privacy-requests';
        $data = ['kind' => 'deletion', 'confirm_request' => '1', 'current_password' => 'password'];
        $this->actingAs($member)->get($url)->assertNotFound();
        config(['network.privacy_requests' => true]);
        $this->get($url)->assertOk();
        $this->post($url, array_replace($data, ['current_password' => 'wrong']))->assertSessionHasErrors('current_password');
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $data)->assertSessionHasErrors('kind');
        $id = DB::table('account_privacy_requests')->value('id');
        $this->get($url)->assertSee('Reference #'.$id);
        $this->actingAs($other)->get($url)->assertDontSee('Reference #'.$id);
        $this->post($url.'/'.$id.'/withdraw')->assertNotFound();
        $this->post($url.'/'.$id.'/withdraw', ['current_password' => 'password'])->assertNotFound();
        $this->get($queue)->assertForbidden();
        $this->post($queue.'/'.$id.'/inspect')->assertForbidden();
        $this->actingAs($admin)->get($queue)->assertSee('Reference #'.$id)->assertSee('aria-label="Privacy request status"', false)
            ->assertSee('href="/admin/privacy-requests?status=withdrawn"', false);
        $filtered = $this->get($queue.'?kind=data-review')->assertOk();
        $this->assertSame(0, $filtered->viewData('counts')->sum());
        $filtered = $this->get($queue.'?reference='.($id + 1))->assertOk();
        $this->assertSame(0, $filtered->viewData('counts')->sum());
        $this->get($queue.'?reference='.$id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('href="/admin/privacy-requests?status=withdrawn&amp;reference='.$id.'"', false)
            ->assertSee('name="return_filters[reference]" value="'.$id.'"', false)
            ->assertSee('class="search-disclosure"', false)->assertDontSee('class="search-disclosure" open', false);
        $this->get($queue.'?inspect='.$id)->assertOk()->assertDontSee('Record impact · request');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.privacy-impact-inspected']);
        $this->get($queue.'/'.$id.'/inspect')->assertStatus(405);
        $this->post($queue.'/'.$id.'/inspect')->assertOk()->assertSee('Record impact')->assertSee('Business ownership memberships')->assertSee('Private property photos')->assertSee('Saved listings')->assertSee('OAuth authorization codes')->assertSee('OAuth refresh tokens linked to member access tokens')
            ->assertSee('Business disputes reviewed')->assertSee('News revisions edited')->assertSee('Erasure planning')->assertSee('Execution is not available')->assertSee('Property publication and report evidence')->assertDontSee($member->email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.privacy-impact-inspected', 'actor_id' => $admin->id]);
        $returnFilters = ['status' => 'pending', 'kind' => 'deletion', 'reference' => $id, 'page' => 2, 'redirect' => 'https://example.test'];
        $this->post($queue.'/'.$id.'/inspect', ['return_filters' => $returnFilters])->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('href="/admin/privacy-requests?status=pending&amp;kind=deletion&amp;reference='.$id.'&amp;page=2"', false)
            ->assertDontSee('https://example.test');
        $note = 'Check shared records before arranging a response.';
        $version = PrivacyRequests::reviewVersion(DB::table('account_privacy_requests')->where('id', $id)->first());
        $this->post($queue.'/'.$id, ['note' => $note, 'current_password' => 'password'])->assertSessionHasErrors('version');
        $this->post($queue.'/'.$id, ['note' => $note, 'current_password' => 'password', 'version' => $version, 'return_filters' => ['status' => 'invalid']])->assertSessionHasErrors('return_filters.status');
        $this->assertDatabaseHas('account_privacy_requests', ['id' => $id, 'status' => 'pending']);
        $this->post($queue.'/'.$id, ['note' => $note, 'current_password' => 'password', 'version' => $version, 'return_filters' => $returnFilters])
            ->assertRedirect('/admin/privacy-requests?status=pending&kind=deletion&reference='.$id)->assertSessionHasNoErrors();
        $this->post($queue.'/'.$id, ['note' => 'Stale review must not overwrite progress.', 'current_password' => 'password', 'version' => $version])->assertSessionHasErrors('version');
        $this->assertDatabaseHas('account_privacy_requests', ['id' => $id, 'review_note' => $note]);
        $this->actingAs($member)->get($url)->assertSee('In review')->assertDontSee($note);
        $this->get($url.'?status=in-review&kind=deletion')->assertOk()->assertSee('Reference #'.$id);
        $this->get($url.'?status=pending')->assertOk()->assertDontSee('Reference #'.$id)->assertSee('No requests match these filters.');
        $this->assertDatabaseHas('users', ['id' => $member->id]);
        $this->get($url.'?kind=deletion&reference='.$id)->assertOk()->assertSee('name="return_filters[reference]" value="'.$id.'"', false);
        $this->get($url.'?reference='.($id + 1))->assertOk()->assertSee('No requests match these filters.');
        $this->postJson($url.'/'.$id.'/withdraw', ['current_password' => 'password', 'return_filters' => ['reference' => 0]])->assertUnprocessable();
        $this->post($url.'/'.$id.'/withdraw', ['current_password' => 'password', 'return_filters' => ['kind' => 'deletion', 'reference' => $id, 'page' => 2]])->assertRedirect('/account/privacy-requests?kind=deletion&reference='.$id.'#privacy-history');
        $this->assertDatabaseHas('account_privacy_requests', ['id' => $id, 'status' => 'withdrawn']);
        $this->post($url.'/'.$id.'/withdraw')->assertConflict();
        $this->actingAs($admin)->post($queue.'/'.$id.'/inspect')->assertNotFound();
        $this->get($queue.'?status=withdrawn&reference='.$id)->assertOk()->assertSee('Withdrawn by the member');
        $this->post($queue.'/'.$id, ['note' => $note, 'current_password' => 'password'])->assertConflict();
    }
}
