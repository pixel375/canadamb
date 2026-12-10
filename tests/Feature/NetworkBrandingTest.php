<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\NetworkBranding;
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
        $this->get($base.'/admin/theme')->assertOk();
        $this->get($base.'/admin/theme/branding/header.png')->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSessionHas('_previous.url', $base.'/admin/theme');
        $this->get($base.'/branding/header.png')->assertNotFound();
        $this->get($base.'/admin/settings')->assertOk()->assertSee('Network header logo');
        $this->post($base.'/admin/settings/publish')->assertRedirect();
        foreach (['canadamb.ca' => 'CanadaMB', 'brandonmb.ca' => 'BrandonMB'] as $host => $name) {
            $this->get("https://$host/")->assertOk()->assertSee('/branding/header.png?v=', false)->assertSee($name);
            $icon = $this->get("https://$host/branding/header.png")->assertOk()->assertHeader('Content-Type', 'image/png')
                ->assertSessionHas('_previous.url', "https://$host/");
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

    public function test_icon_draft_is_separate_and_published_icons_keep_portal_identity_and_safe_mask(): void
    {
        Storage::fake('local');
        $base = 'https://canadamb.ca';
        $settings = app(NetworkSettings::class);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $image = imagecreatetruecolor(256, 256);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 64, 64, 191, 191, imagecolorallocate($image, 240, 40, 60));
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $data = [
            'configuration_version' => NetworkSettings::stateVersion($settings->state()),
            'branding_action' => 'upload',
            'icon_master' => UploadedFile::fake()->createWithContent('icon.png', $bytes),
            'icon_background' => '#123456',
        ];
        $this->actingAs(User::factory()->create())->post($base.'/admin/theme/branding/icon', $data)->assertForbidden();
        $this->get($base.'/admin/theme/branding/icon.png')->assertForbidden();
        $this->actingAs($admin)->post($base.'/admin/theme/branding/icon', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->get($base.'/admin/theme')->assertOk();
        $this->get($base.'/admin/theme/branding/icon.png?maskable=1')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertSessionHas('_previous.url', $base.'/admin/theme');
        $this->get($base.'/app.webmanifest')->assertJsonPath('icons.0.src', '/pwa/icon/192.png?v=2');
        $this->get($base.'/branding/favicon.png')->assertNotFound();
        $this->get($base.'/admin/settings')->assertSee('Network app icon');
        $this->post($base.'/admin/settings/publish')->assertRedirect();
        $version = NetworkBranding::iconVersion($settings->revision($settings->state()->published_id));
        $this->assertNotSame('2', $version);
        foreach (['canadamb.ca' => 'CanadaMB', 'brandonmb.ca' => 'BrandonMB'] as $host => $name) {
            $url = "https://$host";
            $this->get($url.'/app.webmanifest')->assertJsonPath('name', $name)
                ->assertJsonPath('icons.0.src', '/pwa/icon/192.png?v='.$version)
                ->assertJsonPath('icons.1.purpose', 'any')
                ->assertJsonPath('icons.2.purpose', 'maskable');
            $this->get($url.'/')->assertSee('/branding/favicon.png?v='.$version, false)
                ->assertSee('/pwa/icon/180.png?v='.$version, false)->assertDontSee('/branding/header.png?v=', false);
            foreach ([32 => '/branding/favicon.png', 180 => '/pwa/icon/180.png', 192 => '/pwa/icon/192.png', 512 => '/pwa/icon/512.png?maskable=1'] as $size => $path) {
                $response = $this->get($url.$path)->assertOk()->assertHeader('Content-Type', 'image/png')
                    ->assertSessionHas('_previous.url', $url.'/');
                $bitmap = imagecreatefromstring($response->getContent());
                $this->assertSame([$size, $size], [imagesx($bitmap), imagesy($bitmap)]);
                $corner = imagecolorsforindex($bitmap, imagecolorat($bitmap, 0, 0));
                if (in_array($size, [32, 192], true)) {
                    $this->assertSame(127, $corner['alpha']);
                } else {
                    $this->assertSame([18, 52, 86, 0], array_values($corner));
                }
                $center = imagecolorsforindex($bitmap, imagecolorat($bitmap, (int) ($size / 2), (int) ($size / 2)));
                $this->assertSame([240, 40, 60], [$center['red'], $center['green'], $center['blue']]);
                imagedestroy($bitmap);
            }
        }
        $this->post($base.'/admin/theme/branding/icon', [
            'configuration_version' => NetworkSettings::stateVersion($settings->state()),
            'branding_action' => 'reset',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->post($base.'/admin/settings/publish')->assertRedirect();
        $this->get($base.'/app.webmanifest')->assertJsonPath('icons.0.src', '/pwa/icon/192.png?v=2');
        $this->get($base.'/branding/favicon.png')->assertNotFound();
    }

    public function test_icon_upload_requires_square_png_and_valid_background(): void
    {
        Storage::fake('local');
        $base = 'https://canadamb.ca';
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $data = [
            'configuration_version' => NetworkSettings::stateVersion(app(NetworkSettings::class)->state()),
            'branding_action' => 'upload',
            'icon_master' => UploadedFile::fake()->image('icon.png', 256, 128),
            'icon_background' => '#123456',
        ];
        $this->post($base.'/admin/theme/branding/icon', $data)->assertSessionHasErrors('icon_master');
        $this->post($base.'/admin/theme/branding/icon', array_replace($data, ['icon_background' => 'transparent']))->assertSessionHasErrors('icon_background');
        $this->assertNull(app(NetworkSettings::class)->state()->draft_id);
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
