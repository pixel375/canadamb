<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use App\Support\BusinessVerification;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessVerificationTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        foreach ($this->paths() as $path) {
            $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        }
        $this->beforeApplicationDestroyed(function () {
            DB::table('business_verifications')->delete();
            foreach (array_reverse($this->paths()) as $path) {
                $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
            }
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    private function paths(): array
    {
        return ['database/proposed-migrations/2026_11_24_000005_create_business_access_requests.php',
            'database/review-business-migrations', 'database/review-profile-migrations'];
    }

    public function test_transfer_does_not_revive_a_previous_owner_confirmation(): void
    {
        config(['network.business_verification' => true, 'network.member_profiles' => true, 'network.business_access_requests' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $recipient = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $this->actingAs($owner)->post('https://brandonmb.ca/account/businesses', [
            'name' => 'Ownership cycle workshop', 'category' => 'services', 'address' => '19 Fixture Road',
            'business_email' => 'private@example.test', 'authority_evidence' => 'I can demonstrate my authority through the business office.',
        ] + $this->details())->assertRedirect()->assertSessionHasNoErrors();
        $business = Business::where('name', 'Ownership cycle workshop')->sole();
        $application = BusinessVerification::application($business->id, null);
        $this->actingAs($admin)->post('https://canadamb.ca/admin/business-review/'.$business->id, [
            'version' => $business->profileVersion(), 'decision' => 'approved', 'notes' => 'Independent business verification.',
        ] + $this->confirmation($application))->assertRedirect()->assertSessionHasNoErrors();
        $profile = 'https://canadamb.ca/users/'.$owner->id;
        $this->get($profile)->assertOk()->assertSee('Ownership cycle workshop');
        foreach ([[$owner, $recipient], [$recipient, $owner]] as [$from, $to]) {
            $this->actingAs($from)->post('https://canadamb.ca/account/businesses/'.$business->id.'/access-requests', [
                'email' => $to->email, 'kind' => 'transfer', 'current_password' => 'password',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $transfer = DB::table('business_access_requests')->max('id');
            $this->actingAs($to)->post('https://canadamb.ca/account/business-access/'.$transfer.'/respond', [
                'action' => 'accept', 'current_password' => 'password',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($admin)->post('https://canadamb.ca/admin/business-transfers/'.$transfer, [
                'decision' => 'approve', 'note' => 'Independent transfer approval.', 'current_password' => 'password',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $to->id, 'role' => 'owner']);
            $this->get($profile)->assertOk()->assertDontSee('Ownership cycle workshop');
        }
        $this->assertNotNull(BusinessVerification::application($business->id, null)->invalidated_at);
        $this->assertNotNull(BusinessVerification::application($business->id, null)->confirmed_at);
        $this->get('https://brandonmb.ca/businesses/'.$business->slug)->assertOk();
        $path = 'https://brandonmb.ca/account/businesses/'.$business->id.'/verification';
        $input = $this->details() + ['profile_version' => $business->fresh()->profileVersion(),
            'business_email' => 'renewed@example.test', 'authority_evidence' => 'Updated authority evidence from the business office.'];
        $this->actingAs($recipient)->postJson($path, $input)->assertNotFound();
        $workspace = '/account/businesses/'.$business->id.'/verification';
        $networkPath = 'https://canadamb.ca'.$workspace;
        $this->actingAs($owner)->withCookie('canadamb_community', 'winnipeg')->get($path.'?browse=winnipeg')->assertOk()->assertSee('Request verification')
            ->assertSee('action="'.$workspace.'"', false);
        $this->get($networkPath.'?browse=brandon')->assertOk()->assertSee('action="'.$workspace.'?browse=brandon"', false)
            ->assertSee('href="/account/businesses/'.$business->id.'?browse=brandon"', false);
        $this->post($networkPath.'?browse=brandon', $input)->assertRedirect($workspace.'?browse=brandon')->assertSessionHasNoErrors();
        $pending = BusinessVerification::pendingRenewal($business->id, $owner->id);
        $this->get($networkPath.'?browse=')->assertOk()->assertSee('action="'.$workspace.'/withdraw?browse="', false);
        $this->post($networkPath.'/withdraw?browse=', ['verification_version' => BusinessVerification::version($pending)])
            ->assertRedirect($workspace.'?browse=')->assertSessionHasNoErrors();
        $this->assertNull(BusinessVerification::pendingRenewal($business->id, $owner->id));
        $this->post($path, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($path, $input)->assertStatus(409);
        $pending = BusinessVerification::pendingRenewal($business->id, $owner->id);
        $this->get($profile)->assertOk()->assertDontSee('Ownership cycle workshop');
        $this->get($path)->assertOk()->assertSee('Waiting for independent review');
        $review = 'https://canadamb.ca/admin/business-verifications/'.$pending->id;
        $this->actingAs($admin)->get('https://canadamb.ca/admin/business-review')->assertOk()->assertSee('Existing business verification');
        $queue = 'https://canadamb.ca/admin/business-verifications';
        $this->get($queue.'?business[]=1')->assertRedirect('/admin/business-verifications')->assertSessionHasErrors('business');
        $this->get($queue)->assertOk()->assertSee('renewed@example.test')
            ->assertSee(BusinessVerification::version($pending));
        $this->getJson($queue.'?reference=0')->assertUnprocessable()->assertJsonValidationErrors('reference');
        $decision = $this->confirmation($pending) + ['decision' => 'approved', 'note' => 'Confirmed business authority and email.'];
        $this->postJson($review, ['decision' => 'approved', 'note' => $decision['note'], 'verification_version' => $decision['verification_version']])->assertUnprocessable();
        $this->get('https://canadamb.ca/admin/business-verifications?reference='.$pending->id)->assertOk()->assertSee('name="return_filters[reference]" value="'.$pending->id.'"', false);
        $this->get('https://canadamb.ca/admin/business-verifications?business='.($business->id + 1))->assertOk()->assertDontSee('renewed@example.test');
        $this->postJson($review, $decision + ['return_filters' => ['business' => 0]])->assertUnprocessable();
        $this->post($review, $decision + ['return_filters' => ['reference' => $pending->id, 'business' => $business->id]])->assertRedirect('/admin/business-verifications?reference='.$pending->id.'&business='.$business->id)->assertSessionHasNoErrors();
        $this->get($profile)->assertOk()->assertSee('Ownership cycle workshop')->assertDontSee('renewed@example.test');
        $this->get('https://brandonmb.ca/businesses/'.$business->slug)->assertOk()->assertDontSee('renewed@example.test');
        $this->assertSame($owner->email, $owner->fresh()->email);
        $this->assertNotNull(BusinessVerification::current($business->id, $owner->id));
        $this->postJson($review, $decision)->assertStatus(409);
    }

    public function test_new_profile_requires_private_business_verification_before_activation(): void
    {
        config(['network.business_verification' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $url = 'https://brandonmb.ca/account/businesses';
        $data = ['name' => 'Verification Workshop', 'category' => 'services', 'address' => '19 Fixture Road'];
        $this->actingAs($owner)->post($url, $data)->assertSessionHasErrors('business_email');
        $this->post($url, $data + $this->details() + [
            'business_email' => 'private@example.test', 'authority_evidence' => 'I can demonstrate my authority through the business office.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $business = Business::where('name', 'Verification Workshop')->sole();
        $application = BusinessVerification::application($business->id, null);
        $this->assertSame('pending', $business->status);
        $review = 'https://canadamb.ca/admin/business-review/'.$business->id;
        $decision = ['version' => $business->profileVersion(), 'decision' => 'approved', 'notes' => 'Independent business verification.'];
        $this->actingAs($admin)->postJson($review, $decision)->assertUnprocessable();
        $this->post($review, $decision + $this->confirmation($application))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('active', $business->fresh()->status);
        $this->assertSame($owner->email, $owner->fresh()->email);
        $this->assertNotNull(BusinessVerification::application($business->id, null)->confirmed_at);
        $this->get('https://brandonmb.ca/businesses/'.$business->slug)->assertOk()->assertDontSee('private@example.test');
    }

    public function test_claim_requires_confirmation_even_if_intake_is_disabled_after_submission(): void
    {
        config(['network.business_verification' => true]);
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $business = Business::create(['slug' => 'verification-claim', 'name' => 'Verification Claim', 'category' => 'services', 'status' => 'active']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '25 Fixture Road']);
        $this->actingAs($member)->post('https://brandonmb.ca/businesses/verification-claim/claim', $this->details() + [
            'contact_email' => 'claim@example.test', 'evidence' => 'I can demonstrate my authority through the business office.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $claim = DB::table('business_claims')->where('business_id', $business->id)->value('id');
        $application = BusinessVerification::application($business->id, $claim);
        config(['network.business_verification' => false]);
        $url = 'https://canadamb.ca/admin/business-claims/'.$claim;
        $decision = ['decision' => 'approved', 'notes' => 'Independent business verification.'];
        $this->actingAs($admin)->postJson($url, $decision)->assertUnprocessable();
        $this->post($url, $decision + $this->confirmation($application))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $member->id, 'role' => 'owner']);
        $this->assertSame($member->email, $member->fresh()->email);
    }

    private function details(): array
    {
        return ['contact_name' => 'Fixture Contact', 'contact_role' => 'Owner', 'authority_declaration' => 1];
    }

    private function confirmation(object $application): array
    {
        return ['verification_version' => BusinessVerification::version($application), 'business_email_confirmed' => 1, 'business_authority_confirmed' => 1];
    }
}
