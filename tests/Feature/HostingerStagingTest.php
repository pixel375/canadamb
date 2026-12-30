<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HostingerStagingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_staging_keeps_both_public_portals_out_of_search_and_shared_caches(): void
    {
        config([
            'network.staging' => true,
            'network.prelaunch' => false,
            'network.prelaunch_password_hash' => password_hash('sandbox-fixture-password', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);

        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get("https://{$host}/")->assertForbidden()->assertSee('Preview password');
            $unlock = $this->post("https://{$host}/prelaunch-access", ['preview_password' => 'sandbox-fixture-password']);
            $unlock->assertRedirect('/');
            $cookie = $unlock->getCookie('__Host-canadamb-preview', false);
            $this->assertNotNull($cookie);
            $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get("https://{$host}/")
                ->assertOk()
                ->assertDontSee('rel="manifest"', false)
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->get("https://{$host}/robots.txt")
                ->assertOk()
                ->assertDontSee('Sitemap:', false);
            $this->get("https://{$host}/sitemap.xml")->assertNotFound()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_deployment_check_rejects_unmarked_and_high_privilege_databases(): void
    {
        $originalDriver = config('database.default');
        config(['network.staging' => false, 'database.default' => 'mariadb']);
        DB::shouldReceive('getConnections')->andReturn([]);
        DB::shouldReceive('selectOne')->never();

        $this->artisan('network:deployment-check', ['--staging-database' => 'canadamb_staging'])
            ->expectsOutput('Staging requires a staging-marked environment and an explicitly named MariaDB staging database.')
            ->assertFailed();

        config(['network.staging' => true]);
        DB::shouldReceive('selectOne')->once()->with('SELECT DATABASE() AS name')->andReturn((object) ['name' => 'canadamb_staging']);
        DB::shouldReceive('select')->once()->with('SHOW GRANTS')->andReturn([(object) ['grants' => 'GRANT ALL PRIVILEGES ON *.* TO `runtime`@`localhost`']]);

        $this->artisan('network:deployment-check', ['--staging-database' => 'canadamb_staging'])
            ->expectsOutput('Use a database user with grants restricted to the selected deployment database.')
            ->assertFailed();

        config(['database.default' => $originalDriver]);
    }
}
