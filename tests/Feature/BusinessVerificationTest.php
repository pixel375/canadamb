<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessUpdate;
use App\Models\JobPosting;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\BusinessVerification;
use App\Support\NetworkSettings;
use App\Support\PublicationPolicy;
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

    public function test_admin_own_claim_requires_confirmation_even_if_intake_is_disabled_after_submission(): void
    {
        config(['network.business_verification' => true]);
        $member = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $stranger = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'verification-claim', 'name' => 'Verification Claim', 'category' => 'services', 'status' => 'active']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '25 Fixture Road']);
        $publicPath = '/businesses/verification-claim';
        $this->actingAs($member)->get('https://brandonmb.ca'.$publicPath)->assertOk()
            ->assertSee('Own this business?')
            ->assertSee('action="'.$publicPath.'/claim"', false)
            ->assertDontSee('Manage profile')->assertDontSee('Verified business ownership');
        $this->post('https://brandonmb.ca'.$publicPath.'/claim', $this->details() + [
            'contact_email' => 'claim@example.test', 'evidence' => 'I can demonstrate my authority through the business office.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $claim = DB::table('business_claims')->where('business_id', $business->id)->value('id');
        $application = BusinessVerification::application($business->id, $claim);
        $this->get('https://canadamb.ca'.$publicPath)->assertOk()
            ->assertSee('Your claim is awaiting review.')->assertDontSee('action="'.$publicPath.'/claim"', false);
        $this->actingAs($stranger)->get('https://canadamb.ca'.$publicPath)->assertOk()
            ->assertSee('action="'.$publicPath.'/claim"', false)->assertDontSee('Your claim is awaiting review.');
        config(['network.business_verification' => false]);
        $url = 'https://canadamb.ca/admin/business-claims/'.$claim;
        $decision = ['decision' => 'approved', 'notes' => 'Independent business verification.'];
        $this->get('https://canadamb.ca/admin/business-claims')->assertForbidden();
        $this->actingAs($member)->get('https://canadamb.ca/admin/business-claims?reference='.$claim)
            ->assertOk()->assertSee('href="'.$publicPath.'"', false)->assertSee('Approve')->assertSee('Decline');
        $this->postJson($url, $decision)->assertUnprocessable();
        $this->post($url, $decision + $this->confirmation($application))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $member->id, 'role' => 'owner']);
        $this->assertSame($member->email, $member->fresh()->email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.own-submission-reviewed', 'actor_id' => $member->id]);

        $accountPath = '/account/businesses/'.$business->id;
        $this->actingAs($stranger)->get('https://canadamb.ca'.$accountPath)->assertNotFound();
        $this->post('https://canadamb.ca'.$accountPath.'/jobs')->assertNotFound();
        $this->post('https://canadamb.ca'.$accountPath.'/updates')->assertNotFound();
        $this->get('https://canadamb.ca'.$publicPath)->assertOk()
            ->assertSee('Verified business ownership')->assertDontSee('Manage profile')->assertDontSee('Claim your business listing for free');
        $this->actingAs($member)->get('https://brandonmb.ca'.$accountPath)->assertOk();
        $this->post('https://brandonmb.ca'.$accountPath.'/jobs', [
            'business_location_id' => $branch->id, 'title' => 'Verified business store assistant', 'description' => 'Help customers and support the local store team.',
            'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/careers',
            'closing_on' => today('America/Winnipeg')->addWeek()->toDateString(),
            'pay_unit' => 'hour', 'pay_min' => '26.50', 'pay_max' => '30',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'Job published.');
        $this->post('https://canadamb.ca'.$accountPath.'/updates', [
            'business_location_id' => $branch->id, 'type' => 'update', 'title' => 'New store hours',
            'body' => 'Our store is now open on Saturday mornings.',
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'Business update published.');
        $job = JobPosting::sole();
        $this->assertSame('approved', $job->status);
        $this->assertSame('approved', BusinessUpdate::sole()->status);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.$publicPath)->assertOk()->assertSee('Verified business ownership')->assertSee('Manage profile')
                ->assertSee('Verified business store assistant')->assertSee('New store hours')->assertDontSee('claim@example.test')
                ->assertDontSee('Claim your business listing for free');
            foreach (['/', '/jobs', $publicPath, $accountPath.'/jobs'] as $path) {
                $this->get($host.$path)->assertOk()->assertSee('$26.50–$30/hour')->assertDontSee('$26.50–$30/hour CAD');
            }
            $this->get($host.'/jobs/'.$job->id)->assertOk()->assertSee('$26.50–$30/hour')->assertDontSee('$26.50–$30/hour CAD')
                ->assertSee('"currency":"CAD"', false);
        }
    }

    public function test_admin_can_review_own_business_with_current_verification_evidence(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'],
            'network.business_verification' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $member = User::factory()->withLaunchTerms()->create();
        foreach ([$admin, $member] as $user) {
            $this->actingAs($user)->post('https://brandonmb.ca/account/businesses', [
                'name' => 'Preview Workshop '.$user->id, 'category' => 'services', 'address' => '19 Fixture Road',
                'business_email' => 'private-'.$user->id.'@example.test',
                'authority_evidence' => 'I can demonstrate my authority through the business office.',
            ] + $this->details())->assertRedirect()->assertSessionHasNoErrors();
        }

        $own = Business::where('name', 'Preview Workshop '.$admin->id)->sole();
        $other = Business::where('name', 'Preview Workshop '.$member->id)->sole();
        $this->actingAs($admin)->get('https://canadamb.ca/admin')
            ->assertOk()->assertSee('Pending reviews')->assertSee($own->name)->assertSee($other->name)
            ->assertViewHas('queues', fn ($queues) => collect($queues)->firstWhere('label', 'Business profiles')['count'] === 2);
        $this->get('https://canadamb.ca/admin/business-review?kind=profiles&reference='.$own->id)
            ->assertOk()->assertSee($own->name)->assertSee('private-'.$admin->id.'@example.test');
        $ownApplication = BusinessVerification::application($own->id, null);
        $this->post('https://canadamb.ca/admin/business-review/'.$own->id, [
            'version' => $own->profileVersion(), 'decision' => 'approved', 'notes' => 'Review without authority checks.',
        ])->assertSessionHasErrors(['verification_version', 'business_email_confirmed', 'business_authority_confirmed']);
        $this->post('https://canadamb.ca/admin/business-review/'.$own->id, [
            'version' => $own->profileVersion(), 'decision' => 'approved', 'notes' => 'Confirmed the business through its public contact.',
        ] + $this->confirmation($ownApplication))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('active', $own->fresh()->status);
        $this->assertNotNull(BusinessVerification::application($own->id, null)->confirmed_at);
        $this->assertTrue(BusinessVerification::verifiedOwner($own->fresh()));

        $application = BusinessVerification::application($other->id, null);
        $this->get('https://canadamb.ca/admin/business-review?kind=profiles&reference='.$other->id)
            ->assertOk()->assertSee($other->name);
        $this->post('https://canadamb.ca/admin/business-review/'.$other->id, [
            'version' => $other->profileVersion(), 'decision' => 'approved', 'notes' => 'Independent owner verification.',
        ] + $this->confirmation($application))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('active', $other->fresh()->status);
        $this->assertNotNull(BusinessVerification::application($other->id, null)->confirmed_at);

        $update = BusinessUpdate::create([
            'business_location_id' => $own->locations()->sole()->id, 'author_id' => $admin->id,
            'title' => 'Pending preview update', 'body' => 'A pending update for review.', 'type' => 'announcement',
        ]);
        $this->get('https://canadamb.ca/admin')->assertOk()->assertSee($update->title);
        $this->get('https://canadamb.ca/admin/business-review?kind=updates&reference='.$update->id)->assertOk()->assertSee($update->title);
        $decision = ['version' => $update->fresh()->reviewVersion(), 'decision' => 'approved', 'notes' => 'Private preview review.'];
        config(['network.prelaunch' => false]);
        $this->get('https://canadamb.ca/admin/business-review?kind=updates&reference='.$update->id)->assertOk()->assertSee($update->title);
        $this->post('https://canadamb.ca/admin/business-updates/'.$update->id, $decision)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('approved', $update->fresh()->status);
    }

    public function test_job_publication_policy_controls_edits_and_submissions_in_the_branch_community(): void
    {
        $owner = User::factory()->withLaunchTerms()->create(['created_at' => now()->subDays(8)]);
        $manager = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $business = Business::create(['name' => 'Policy employer', 'slug' => 'policy-employer', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach([$owner->id => ['role' => 'owner'], $manager->id => ['role' => 'manager']]);
        $brandon = Location::where('slug', 'brandon')->sole();
        $brandonBranch = $business->locations()->create(['location_id' => $brandon->id, 'address' => '1 Main St']);
        $winnipegBranch = $business->locations()->create(['location_id' => Location::where('slug', 'winnipeg')->sole()->id, 'address' => '2 Main St']);
        DB::table('business_verifications')->insert([
            'application_key' => 'policy-employer', 'business_id' => $business->id, 'user_id' => $owner->id,
            'contact_name' => $owner->name, 'contact_role' => 'Owner', 'business_email' => $owner->email,
            'authority_evidence' => 'Policy fixture', 'reviewer_id' => $admin->id, 'confirmed_at' => now(), 'created_at' => now(),
        ]);

        $main = 'https://canadamb.ca';
        $manage = '/account/businesses/'.$business->id.'/jobs';
        $data = [
            'title' => 'Job policy fixture', 'description' => 'Help the local team with store operations.',
            'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/careers',
            'closing_on' => today('America/Winnipeg')->addWeek()->toDateString(),
            'business_location_id' => $winnipegBranch->id,
        ];

        $this->assertSame('verified', PublicationPolicy::mode([], 'jobs'));
        $this->actingAs($owner)->post($main.$manage, $data)->assertSessionHas('status', 'Job published.');
        $job = JobPosting::sole();
        $this->get($main.'/jobs/'.$job->id)->assertOk();
        $this->get($main.'/admin/publication-policy')->assertForbidden();

        $this->saveJobPolicy($admin, 'manual');
        $this->actingAs($owner)->get($main.'/jobs/'.$job->id)->assertOk();
        $this->put($main.$manage.'/'.$job->id, array_replace($data, [
            'title' => 'Edited policy fixture', 'version' => $job->reviewVersion(),
        ]))->assertSessionHas('status', 'Job submitted for review.');
        $this->assertSame('pending', $job->fresh()->status);
        $this->get($main.'/jobs/'.$job->id)->assertNotFound();

        $this->saveJobPolicy($admin, 'established');
        $this->actingAs($manager)->post($main.$manage, array_replace($data, ['title' => 'New manager job']))
            ->assertSessionHas('status', 'Job submitted for review.');

        $site = Site::where('location_id', $brandon->id)->sole();
        $communityPolicy = $main.'/admin/communities/'.$site->id.'/publication-policy';
        $this->actingAs($admin)->post($communityPolicy, [
            'version' => $site->configurationVersion(), 'confirm_policy' => 1,
            'manual' => ['listings' => 0, 'discussions' => 0, 'replies' => 0, 'jobs' => 1],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($owner)->post($main.$manage, array_replace($data, [
            'title' => 'Brandon job under local approval', 'business_location_id' => $brandonBranch->id,
        ]))->assertSessionHas('status', 'Job submitted for review.');
        $this->assertSame('pending', JobPosting::where('title', 'Brandon job under local approval')->sole()->status);
        $this->post($main.$manage, array_replace($data, ['title' => 'Winnipeg job under network policy']))
            ->assertSessionHas('status', 'Job published.');
        $open = JobPosting::where('title', 'Winnipeg job under network policy')->sole();

        $open->forceFill(['status' => 'expired', 'closing_on' => today('America/Winnipeg')->subDay(), 'published_at' => now()->subWeek()])->save();
        $previousPublication = $open->published_at;
        $this->put($main.$manage.'/'.$open->id, array_replace($data, [
            'title' => $open->title, 'version' => $open->refresh()->reviewVersion(),
        ]))->assertSessionHas('status', 'Job published.');
        $this->assertTrue($open->fresh()->published_at->greaterThan($previousPublication));

        $this->actingAs($admin)->post($main.'/admin/jobs/'.$open->id, [
            'action' => 'reject', 'reason' => 'Independent review fixture.', 'version' => $open->refresh()->reviewVersion(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($owner)->put($main.$manage.'/'.$open->id, array_replace($data, [
            'title' => 'Edited rejected job', 'version' => $open->refresh()->reviewVersion(),
        ]))->assertSessionHas('status', 'Job submitted for review.');
        $this->assertSame('pending', $open->fresh()->status);
    }

    private function saveJobPolicy(User $admin, string $mode): void
    {
        $this->actingAs($admin)->post('https://canadamb.ca/admin/publication-policy', [
            'configuration_version' => NetworkSettings::stateVersion(app(NetworkSettings::class)->state()),
            'confirm_policy' => 1,
            'policy' => ['listings' => 'manual', 'discussions' => 'manual', 'replies' => 'manual', 'jobs' => $mode],
        ])->assertSessionHasNoErrors()->assertRedirect();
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
