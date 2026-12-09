<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessAccessTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_business_management_keeps_temporary_browsing_scope_without_granting_access(): void
    {
        config(['network.business_access_requests' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $recipient = User::factory()->withLaunchTerms()->create();
        $stranger = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'scoped-team', 'name' => 'Scoped Team', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '10 Team Road']);
        $base = 'https://canadamb.ca';
        $dashboard = '/account/businesses/'.$business->id;
        $this->actingAs($owner)->withCookie('canadamb_community', 'winnipeg')
            ->get($base.$dashboard.'?browse=elkhorn')->assertOk()
            ->assertSee('href="'.$dashboard.'/team?browse=elkhorn"', false);
        $this->get($base.$dashboard.'/team?browse=elkhorn')->assertOk()
            ->assertSee('href="'.$dashboard.'?browse=elkhorn"', false)
            ->assertSee('action="'.$dashboard.'/access-requests?browse=elkhorn"', false);
        $this->post($base.$dashboard.'/access-requests?browse=elkhorn', [
            'email' => $recipient->email, 'kind' => 'manager', 'current_password' => 'password',
        ])->assertRedirect('/account/business-access?browse=elkhorn')->assertSessionHasNoErrors();
        $id = DB::table('business_access_requests')->value('id');
        $this->get($base.'/account/business-access?browse=elkhorn')->assertOk()
            ->assertSee('name="browse" value="elkhorn"', false)
            ->assertSee('action="/account/business-access/'.$id.'/cancel?browse=elkhorn"', false);
        $this->post($base.'/account/business-access/'.$id.'/cancel?browse=')
            ->assertRedirect('/account/business-access?browse=');
        $this->actingAs($stranger)->get($base.$dashboard.'/team?browse=elkhorn')->assertNotFound();
        $this->post($base.$dashboard.'/access-requests?browse=elkhorn', [
            'email' => $recipient->email, 'kind' => 'manager', 'current_password' => 'password',
        ])->assertNotFound();
        $this->actingAs($owner)->get('https://brandonmb.ca'.$dashboard.'/team?browse=elkhorn')->assertOk()
            ->assertSee('href="'.$dashboard.'"', false)
            ->assertDontSee('action="'.$dashboard.'/access-requests?browse=elkhorn"', false);
    }

    public function test_transfer_waits_for_open_dispute_and_current_verified_owner(): void
    {
        config(['network.business_access_requests' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $recipient = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $business = Business::create(['slug' => 'disputed-transfer', 'name' => 'Disputed Transfer', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $this->actingAs($owner)->post('https://canadamb.ca/account/businesses/'.$business->id.'/access-requests', ['email' => $recipient->email, 'kind' => 'transfer', 'current_password' => 'password'])->assertRedirect()->assertSessionHasNoErrors();
        $transfer = DB::table('business_access_requests')->value('id');
        $this->actingAs($recipient)->post('https://canadamb.ca/account/business-access/'.$transfer.'/respond', ['action' => 'accept', 'current_password' => 'password'])->assertRedirect();
        $owner->forceFill(['email_verified_at' => null])->save();
        $path = 'https://canadamb.ca/admin/business-transfers/'.$transfer;
        $decision = ['decision' => 'approve', 'note' => 'Independent verification completed.', 'current_password' => 'password'];
        $this->actingAs($reviewer)->post($path, $decision)->assertConflict();
        $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['email_verified_at' => now()])->save();
        $dispute = DB::table('business_disputes')->insertGetId(['business_id' => $business->id, 'claimant_id' => User::factory()->withLaunchTerms()->create()->id,
            'site_id' => DB::table('sites')->where('code', 'network')->value('id'), 'contact_email' => 'dispute@example.test', 'explanation' => 'Outstanding ownership dispute fixture.',
            'status' => 'escalated', 'created_at' => now(), 'updated_at' => now()]);
        $this->post($path, $decision)->assertConflict();
        DB::table('business_disputes')->where('id', $dispute)->update(['status' => 'closed']);
        $this->post($path, $decision)->assertRedirect();
        $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $recipient->id, 'role' => 'owner']);
    }

    public function test_expired_and_cancelled_requests_do_not_grant_access(): void
    {
        config(['network.business_access_requests' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $recipient = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'expiry-test', 'name' => 'Expiry Test', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $base = 'https://canadamb.ca/account/business-access';
        $create = 'https://canadamb.ca/account/businesses/'.$business->id.'/access-requests';
        $data = ['email' => $recipient->email, 'kind' => 'editor', 'current_password' => 'password'];
        $this->actingAs($owner)->post($create, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($create, $data)->assertSessionHasErrors('email');
        $id = DB::table('business_access_requests')->value('id');
        DB::table('business_access_requests')->where('id', $id)->update(['expires_at' => now()->subMinute()]);
        $response = ['action' => 'accept', 'current_password' => 'password'];
        $this->actingAs($recipient)->get($base)->assertSee('Expired');
        $this->get($base.'?direction=received&status=expired&reference='.$id)->assertOk()->assertSee('Expiry Test');
        $this->get($base.'?direction=sent&status=expired')->assertOk()->assertDontSee('Expiry Test');
        $this->get($base.'?status=open')->assertOk()->assertDontSee('Expiry Test');
        $this->post($base.'/'.$id.'/respond', $response)->assertConflict();
        $this->actingAs($owner)->post($create, $data)->assertRedirect()->assertSessionHasNoErrors();
        $second = DB::table('business_access_requests')->max('id');
        $this->post($base.'/'.$second.'/cancel')->assertRedirect();
        $this->actingAs($recipient)->post($base.'/'.$second.'/respond', $response)->assertConflict();
        $this->assertDatabaseCount('business_memberships', 1);
    }

    public function test_invitation_and_transfer_require_recipient_and_independent_review(): void
    {
        $owner = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $recipient = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $stranger = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'access-test', 'name' => 'Access Test', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $base = 'https://canadamb.ca/account/business-access';
        $create = 'https://canadamb.ca/account/businesses/'.$business->id.'/access-requests';
        $data = ['email' => $recipient->email, 'kind' => 'manager', 'current_password' => 'password'];
        $this->actingAs($owner)->post($create, $data)->assertNotFound();
        config(['network.business_access_requests' => true]);
        $this->actingAs($stranger)->post($create, [])->assertNotFound();
        $this->post($create, $data)->assertNotFound();
        $this->actingAs($owner)->post($create, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('business_memberships', 1);
        $id = DB::table('business_access_requests')->value('id');
        $this->actingAs($stranger)->get($base)->assertDontSee('Access Test');
        $this->post($base.'/'.$id.'/respond', [])->assertNotFound();
        $this->post($base.'/'.$id.'/respond', ['action' => 'accept', 'current_password' => 'password'])->assertNotFound();
        $this->actingAs($recipient)->get($base)->assertSee('Access Test');
        $this->post($base.'/'.$id.'/respond', ['action' => 'accept', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post($base.'/'.$id.'/respond', ['action' => 'accept', 'current_password' => 'password'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $recipient->id, 'role' => 'manager']);
        $this->actingAs($owner)->post($create, array_replace($data, ['kind' => 'transfer']))->assertRedirect()->assertSessionHasNoErrors();
        $transfer = DB::table('business_access_requests')->where('kind', 'transfer')->value('id');
        $review = 'https://canadamb.ca/admin/business-transfers/'.$transfer;
        $decision = ['decision' => 'approve', 'note' => 'Independent verification completed.', 'current_password' => 'password'];
        $this->actingAs($reviewer)->post($review, $decision)->assertConflict();
        $this->actingAs($recipient)->post($base.'/'.$transfer.'/respond', ['action' => 'accept', 'current_password' => 'password'])->assertRedirect();
        $this->actingAs($owner)->post($review, [])->assertForbidden();
        $this->post($review, $decision)->assertForbidden();
        $this->actingAs($reviewer)->get('https://canadamb.ca/admin/business-transfers')->assertSee('Access Test');
        $this->post($review, $decision)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('business_memberships', ['business_id' => $business->id, 'user_id' => $owner->id]);
        $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $recipient->id, 'role' => 'owner']);
        $this->post($review, $decision)->assertConflict();
    }
}
