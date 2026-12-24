<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMembersTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_member_directory_is_scoped_to_network_admins_and_excludes_private_fields(): void
    {
        $url = 'https://canadamb.ca/admin/members';
        $verified = User::factory()->create(['name' => 'Brandon Fixture Member', 'email' => 'private-fixture@example.test']);
        $unverified = User::factory()->unverified()->create(['name' => 'Brandon Unverified Fixture']);
        $editor = User::factory()->create(['role' => 'news_editor']);
        $admin = User::factory()->create(['role' => 'network_admin']);
        $this->get($url)->assertRedirect();
        $this->actingAs($verified)->get($url)->assertForbidden();
        $this->actingAs($editor)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url.'?q=Brandon&verification=verified&role=member')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee($verified->name)->assertDontSee($verified->email)->assertDontSee($unverified->name)
            ->assertDontSee('href="/admin/audit?actor_id='.$verified->id.'"', false)
            ->assertSee('href="/users/'.$verified->id.'"', false)
            ->assertDontSee('name="signup_location"', false);
        $this->get($url.'?reference='.$unverified->id)->assertOk()->assertSee($unverified->name)->assertDontSee($verified->name);
        $this->get('https://brandonmb.ca/admin/members')->assertNotFound();
        $this->getJson($url.'?role=unknown')->assertUnprocessable();
        $this->post($url)->assertStatus(405);
    }

    public function test_moderated_member_audit_filter_is_private_and_allowlisted(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $operator = User::factory()->create(['role' => 'network_admin']);
        Audit::record('user.warning-issued', $admin->id, context: ['member' => $member->id, 'reason' => 'private fixture detail']);
        Audit::record('user.access-changed', $admin->id, context: ['member' => $other->id]);
        Audit::record('fixture.unrelated', $admin->id, context: ['member' => $member->id]);
        $url = 'https://canadamb.ca/admin/audit?member_id='.$member->id;
        $this->actingAs($operator)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('user.warning-issued')->assertDontSee('user.access-changed')->assertDontSee('fixture.unrelated')->assertDontSee('private fixture detail');
        $this->get('https://canadamb.ca/admin/members?reference='.$member->id)->assertOk()->assertDontSee('href="/admin/audit?member_id='.$member->id.'"', false);
    }

    public function test_exact_actor_filter_distinguishes_members_with_the_same_name(): void
    {
        $first = User::factory()->create(['name' => 'Same display name']);
        $second = User::factory()->create(['name' => 'Same display name']);
        Audit::record('fixture.first-action', $first->id);
        Audit::record('fixture.second-action', $second->id);
        $admin = User::factory()->create(['role' => 'network_admin']);
        $url = 'https://canadamb.ca/admin/audit?actor_id='.$first->id;
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('fixture.first-action')->assertDontSee('fixture.second-action')
            ->assertSee('href="/admin/members?reference='.$first->id.'"', false);
        $this->getJson($url.'&actor=system')->assertUnprocessable();
    }
}
