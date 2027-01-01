<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use App\Support\ReportNotices;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessDisputesTest extends TestCase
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

    public function test_dispute_intake_is_private_scoped_and_does_not_transfer_ownership(): void
    {
        $owner = User::factory()->create(['role' => 'network_admin']);
        $claimant = User::factory()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $business = Business::create(['slug' => 'dispute-test', 'name' => 'Dispute Test', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '10 Dispute Road']);
        $url = 'https://brandonmb.ca/businesses/dispute-test/dispute';
        $history = 'https://brandonmb.ca/account/business-disputes';
        $queue = 'https://canadamb.ca/admin/business-disputes';
        $data = ['contact_email' => 'claimant@example.test', 'explanation' => 'I can supply independent evidence of a contested ownership claim.'];
        $this->actingAs($claimant)->get($url)->assertNotFound();
        config(['network.business_disputes' => true, 'network.owner_notifications' => true]);
        $this->get($url)->assertOk();
        $this->withCookie('canadamb_community', 'brandon')->get('https://canadamb.ca/businesses/dispute-test/dispute?browse=')
            ->assertOk()->assertSee('href="/businesses/dispute-test?browse="', false)
            ->assertSee('action="/businesses/dispute-test/dispute?browse="', false);
        $this->post($url.'?browse=winnipeg', $data)->assertRedirect('/businesses/dispute-test')->assertSessionHasNoErrors();
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('business_disputes')->value('id');
        $this->get($history)->assertRedirect('/account/settings');
        $this->get($queue)->assertForbidden();
        $this->actingAs($owner)->get($history)->assertRedirect('/account/settings');
        $this->get($queue)->assertSee($data['contact_email']);
        $decision = ['decision' => 'escalated', 'note' => 'Further verification is required.', 'expected_status' => 'pending'];
        $this->post($queue.'/'.$id, [])->assertSessionHasErrors('decision');
        $this->actingAs($reviewer)->get($queue)->assertSee($data['contact_email']);
        $alert = DB::table('owner_notifications')->where('kind', ReportNotices::OWNERSHIP_KIND)->where('user_id', $reviewer->id)->sole();
        $this->get('https://canadamb.ca/account/notifications')->assertOk()
            ->assertSee($claimant->name.' reported '.$business->name)->assertSee('Incorrect ownership')
            ->assertSee('href="/admin/business-disputes?reference='.$id.'"', false)->assertSee('Review ownership report');
        $legacyAlert = clone $alert;
        $legacyAlert->kind = 'admin-ownership-report';
        $this->assertSame(ReportNotices::details($alert), ReportNotices::details($legacyAlert));
        $this->post('https://canadamb.ca/account/notifications/updates/'.$alert->id.'/open')
            ->assertStatus(303)->assertRedirect('/businesses/dispute-test');
        $this->get('https://canadamb.ca/admin?review_type=ownership-disputes')->assertOk()
            ->assertSee('href="/businesses/dispute-test"', false)->assertSee('href="/admin/business-disputes?reference='.$id.'"', false);
        $this->post($queue.'/'.$id, ['decision' => 'escalated', 'note' => $decision['note']])->assertSessionHasErrors('expected_status');
        $this->get($queue.'?status=pending&reference='.$id)->assertOk()->assertSee('name="return_filters[status]" value="pending"', false);
        $this->postJson($queue.'/'.$id, $decision + ['return_filters' => ['reference' => ['invalid']]])->assertUnprocessable();
        $this->actingAs($owner)->post($queue.'/'.$id, $decision + ['return_filters' => ['status' => 'pending', 'reference' => $id, 'page' => '2']])->assertRedirect('/admin/business-disputes?status=pending&reference='.$id)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('business_disputes', ['id' => $id, 'status' => 'escalated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.own-submission-reviewed', 'actor_id' => $owner->id]);
        $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $this->assertDatabaseCount('business_memberships', 1);
        $this->actingAs($claimant)->get($history)->assertRedirect('/account/settings');
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->get($queue.'?status=escalated')->assertSee($data['contact_email']);
        $this->post($queue.'/'.$id, ['decision' => 'closed', 'note' => 'Independent verification was completed.', 'expected_status' => 'pending'])->assertSessionHasErrors('expected_status');
        $this->post($queue.'/'.$id, ['decision' => 'closed', 'note' => 'Independent verification was completed.', 'expected_status' => 'escalated'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($claimant)->get($history)->assertRedirect('/account/settings');
        $this->assertDatabaseCount('business_disputes', 1);
    }
}
