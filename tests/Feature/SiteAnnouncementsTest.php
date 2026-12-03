<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\NetworkSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteAnnouncementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_site_announcements_are_targeted_escaped_and_independent_of_configuration_drafts(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['role' => 'network_admin']);
        $member = User::factory()->create();
        $settings = app(NetworkSettings::class);
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, ['pwa_install_enabled' => false]));
        $state = $settings->state();
        $version = NetworkSettings::stateVersion($state);
        $brandon = Site::where('code', '!=', 'network')->where('status', 'active')->sole();
        $url = 'https://canadamb.ca/admin/announcements';
        $data = ['configuration_version' => $version, 'label' => 'Update', 'title' => 'Fixture update',
            'body' => '<script>fixture()</script>', 'audience' => 'selected', 'site_ids' => [$brandon->id]];
        $this->actingAs($member)->postJson($url, $data)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Site announcements');
        $this->postJson('https://brandonmb.ca/admin/announcements', $data)->assertNotFound();
        $this->post($url, $data)->assertRedirect('/admin/announcements')->assertSessionHasNoErrors();
        $this->postJson($url, $data)->assertUnprocessable();
        $state = $settings->state();
        $published = $settings->revision($state->published_id);
        $draft = $settings->revision($state->draft_id);
        $this->assertTrue($published['pwa_install_enabled']);
        $this->assertFalse($draft['pwa_install_enabled']);
        $this->assertSame($published['site_announcements'], $draft['site_announcements']);
        $this->get('https://canadamb.ca/')->assertDontSee('Fixture update');
        $this->get('https://brandonmb.ca/')->assertSee('Fixture update')->assertSee('&lt;script&gt;fixture()&lt;/script&gt;', false)->assertDontSee('<script>fixture()</script>', false);
        $id = $published['site_announcements'][0]['id'];
        $this->post($url.'/'.$id.'/remove', ['configuration_version' => NetworkSettings::stateVersion($state)])->assertRedirect('/admin/announcements');
        $this->get('https://brandonmb.ca/')->assertDontSee('Fixture update');
        $this->assertSame([], $settings->revision($settings->state()->draft_id)['site_announcements']);
    }

    public function test_all_sites_and_invalid_site_selection(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $settings = app(NetworkSettings::class);
        $url = 'https://canadamb.ca/admin/announcements';
        $data = ['configuration_version' => NetworkSettings::stateVersion($settings->state()), 'label' => 'Notice',
            'body' => 'All portals fixture', 'audience' => 'selected', 'site_ids' => [999999]];
        $this->actingAs($admin)->postJson($url, $data)->assertUnprocessable();
        $data['audience'] = 'all';
        $this->post($url, $data)->assertRedirect('/admin/announcements')->assertSessionHasNoErrors();
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/')->assertSee('All portals fixture');
            $this->get('https://'.$host.'/?location=brandon')->assertOk()->assertSee('All portals fixture');
            foreach (['/marketplace', '/account/messages', '/account/settings', '/account/notifications'] as $path) {
                $this->get('https://'.$host.$path)->assertOk()->assertDontSee('All portals fixture')->assertDontSee('data-site-announcement', false);
            }
        }
    }
}
