<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Support\MemberIps;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberIpManagementTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_network_admins_can_review_ips_and_shared_addresses_without_exposing_them_publicly(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $legacy = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        MemberIps::registered($first->id, '192.0.2.20');
        MemberIps::registered($second->id, '::ffff:192.0.2.20');
        $this->assertDatabaseHas('member_ip_records', ['user_id' => $second->id, 'registered_ip' => '192.0.2.20']);
        $this->actingAs($first)->withServerVariables(['REMOTE_ADDR' => '192.0.2.21'])
            ->get('https://canadamb.ca/')->assertOk();
        $this->assertDatabaseHas('member_ip_records', ['user_id' => $first->id, 'registered_ip' => '192.0.2.20', 'last_ip' => '192.0.2.21']);
        $this->actingAs($legacy)->withServerVariables(['REMOTE_ADDR' => '192.0.2.22'])
            ->get('https://canadamb.ca/')->assertOk();
        $this->assertDatabaseHas('member_ip_records', ['user_id' => $legacy->id, 'registered_ip' => null, 'last_ip' => '192.0.2.22']);
        $this->get('https://canadamb.ca/admin/members')->assertForbidden();
        $this->get('https://canadamb.ca/users/'.$first->id)->assertOk()->assertDontSee('192.0.2.20')->assertDontSee('192.0.2.21');
        $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '192.0.2.23'])
            ->get('https://canadamb.ca/admin/members?reference='.$first->id)->assertOk()
            ->assertSee('Registered IP: 192.0.2.20')->assertSee('Last used IP: 192.0.2.21')->assertSee('Shared IP')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get('https://canadamb.ca/admin/members?reference='.$legacy->id)->assertOk()->assertSee('Registered IP: Not recorded')
            ->assertDontSee('Shared IP');
    }

    public function test_member_ip_uses_the_connection_address_and_own_export_and_follows_account_deletion(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        MemberIps::registered($member->id, '2001:0db8::0020');
        MemberIps::registered($other->id, '192.0.2.31');

        $this->actingAs($member)->withServerVariables(['REMOTE_ADDR' => '2001:db8::21'])
            ->withHeader('X-Forwarded-For', '192.0.2.99')->get('https://brandonmb.ca/')->assertOk();
        $this->assertDatabaseHas('member_ip_records', [
            'user_id' => $member->id, 'registered_ip' => '2001:db8::20', 'last_ip' => '2001:db8::21',
        ]);
        $this->post('https://brandonmb.ca/account/data-export', [
            'current_password' => 'password', 'section' => 'account-ip-metadata', 'user_id' => $other->id,
        ])->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.registered_ip', '2001:db8::20')
            ->assertJsonPath('records.0.last_ip', '2001:db8::21')->assertDontSee('192.0.2.31');

        $member->delete();
        $this->assertDatabaseMissing('member_ip_records', ['user_id' => $member->id]);
        $this->assertDatabaseHas('member_ip_records', ['user_id' => $other->id]);
    }

    public function test_content_management_menu_includes_active_and_pending_businesses(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        Business::create(['slug' => 'active-management-fixture', 'name' => 'Active management fixture', 'category' => 'services', 'status' => 'active', 'description' => 'Fixture']);
        Business::create(['slug' => 'pending-management-fixture', 'name' => 'Pending management fixture', 'category' => 'services', 'status' => 'pending', 'description' => 'Fixture']);
        $this->actingAs($admin)->get('https://canadamb.ca/admin')->assertOk()->assertSee('Manage content')
            ->assertSee('href="/admin/moderation"', false)->assertSee('href="/admin/community"', false)
            ->assertSee('href="/admin/jobs"', false)->assertSee('href="/admin/business-review?history=all"', false);
        $this->get('https://canadamb.ca/admin/business-review?history=all')->assertOk()
            ->assertSee('Active management fixture')->assertSee('Pending management fixture')->assertSee('Remove from public view');
    }
}
