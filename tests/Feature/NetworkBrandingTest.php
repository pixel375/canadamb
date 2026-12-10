<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\NetworkSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NetworkBrandingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_header_upload_is_draft_only_and_publishes_on_both_portals_with_restore(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'super_admin']);
        $base = 'https://canadamb.ca';
        $settings = app(NetworkSettings::class);
        $this->actingAs($admin)->post($base.'/admin/theme/branding', [
            'configuration_version' => NetworkSettings::stateVersion($settings->state()),
            'branding_action' => 'upload',
            'header_logo' => UploadedFile::fake()->image('logo.png', 128, 64),
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/theme');
        $this->get($base.'/admin/theme/branding/header.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($base.'/branding/header.png')->assertNotFound();
        $this->get($base.'/admin/settings')->assertOk()->assertSee('Network header logo');
        $this->post($base.'/admin/settings/publish')->assertRedirect();
        foreach (['canadamb.ca' => 'CanadaMB', 'brandonmb.ca' => 'BrandonMB'] as $host => $name) {
            $this->get("https://$host/")->assertOk()->assertSee('/branding/header.png?v=', false)->assertSee($name);
            $icon = $this->get("https://$host/branding/header.png")->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->assertSame([128, 64], array_slice(getimagesizefromstring($icon->getContent()), 0, 2));
        }
        $this->post($base.'/admin/theme/branding', [
            'configuration_version' => NetworkSettings::stateVersion($settings->state()),
            'branding_action' => 'reset',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get($base.'/branding/header.png')->assertOk();
        $this->post($base.'/admin/settings/publish')->assertRedirect();
        $this->get($base.'/branding/header.png')->assertNotFound();
        $this->get($base.'/')->assertOk()->assertDontSee('/branding/header.png?v=', false);
    }

    public function test_header_upload_and_draft_preview_are_admin_only_and_invalid_file_is_rejected(): void
    {
        Storage::fake('local');
        $base = 'https://canadamb.ca';
        $data = [
            'configuration_version' => NetworkSettings::stateVersion(app(NetworkSettings::class)->state()),
            'branding_action' => 'upload',
            'header_logo' => UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml'),
        ];
        $this->actingAs(User::factory()->create())->post($base.'/admin/theme/branding', $data)->assertForbidden();
        $this->get($base.'/admin/theme/branding/header.png')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))
            ->from($base.'/admin/theme')->post($base.'/admin/theme/branding', $data)->assertSessionHasErrors('header_logo');
        $this->assertNull(app(NetworkSettings::class)->state()->draft_id);
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10']]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])->get($base.'/branding/header.png')->assertForbidden();
    }
}
