<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictPrelaunch;
use App\Support\PublicOpeningReadiness;
use App\Support\PublicOpeningTransition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PublicOpeningBoundaryTest extends TestCase
{
    public function test_actual_middleware_refuses_unconfirmed_writes_expired_trials_and_scope_drift_on_both_hosts(): void
    {
        $base = base_path();
        $sha = str_repeat('e', 40);
        $app = sys_get_temp_dir().'/canadamb-boundary-'.bin2hex(random_bytes(8));
        $release = $app.'/releases/'.$sha;
        mkdir($release, 0700, true);
        $path = $app.'/opening-boundary.json';
        $this->app->setBasePath($release);
        $this->app->instance('env', 'production');
        try {
            config(PublicOpeningReadiness::target('signup', true, true) + ['app.url' => 'https://canadamb.ca', 'network.staging' => false]);
            $middleware = new RestrictPrelaunch;
            $request = fn (string $host, string $method, string $path = '/', array $cookies = []) => $middleware->handle(Request::create('https://'.$host.$path, $method, [], $cookies), fn () => response('allowed'));
            foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
                PublicOpeningTransition::atomicWrite($path, json_encode(PublicOpeningTransition::boundary('blocked', $sha, '1', 'signup', true, true), JSON_THROW_ON_ERROR));
                $this->assertSame(503, $request($host, 'GET')->getStatusCode());
                PublicOpeningTransition::atomicWrite($path, json_encode(PublicOpeningTransition::boundary('trial', $sha, '1', 'signup', true, true, time() + 900), JSON_THROW_ON_ERROR));
                $this->assertSame(200, $request($host, 'GET')->getStatusCode());
                $this->assertSame(503, $request($host, 'POST')->getStatusCode());
                $this->assertSame(503, $request($host, 'GET', '/email/verify/1/signed')->getStatusCode());
                $this->assertSame(503, $request($host, 'GET', '/auth/callback')->getStatusCode());
                $this->assertSame(503, $request($host, 'GET', '/?signature=fixture')->getStatusCode());
                $this->assertSame(503, $request($host, 'GET', '/', ['session' => 'fixture'])->getStatusCode());
                PublicOpeningTransition::atomicWrite($path, json_encode(PublicOpeningTransition::boundary('trial', $sha, '1', 'signup', true, true, time() - 1), JSON_THROW_ON_ERROR));
                $this->assertSame(503, $request($host, 'GET')->getStatusCode());
                PublicOpeningTransition::atomicWrite($path, json_encode(PublicOpeningTransition::boundary('stable', $sha, '1', 'signup', true, true), JSON_THROW_ON_ERROR));
                $this->assertSame(200, $request($host, 'POST')->getStatusCode());
                config(['network.public_activity_mail' => false]);
                $this->assertSame(503, $request($host, 'GET')->getStatusCode());
                config(['network.public_activity_mail' => true]);
                PublicOpeningTransition::atomicWrite($path, 'invalid');
                $this->assertSame(503, $request($host, 'GET')->getStatusCode());
            }
        } finally {
            $this->app->setBasePath($base);
            $this->app->instance('env', 'testing');
            File::deleteDirectory($app);
        }
    }
}
