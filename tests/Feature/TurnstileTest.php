<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\NetworkSettings;
use App\Support\Turnstile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    private const MAIN = 'https://canadamb.ca';

    private const BRANDON = 'https://brandonmb.ca';

    private const SETTINGS = '/admin/settings/turnstile';

    private const TEST = '/admin/settings/turnstile/test';

    private const SITE_KEY = '1x00000000000000000000AA';

    private const SECRET_KEY = '1x0000000000000000000000000000000AA';

    protected function setUp(): void
    {
        parent::setUp();

        config(['turnstile.secret_key' => self::SECRET_KEY, 'turnstile.force_off' => false]);
        Http::preventStrayRequests();
    }

    public function test_default_disabled_and_emergency_override_skip_provider_and_widget(): void
    {
        Http::fake();
        $member = User::factory()->create();
        $this->get(self::MAIN.'/login')->assertOk()->assertDontSee('data-turnstile-sitekey', false);
        $this->post(self::MAIN.'/login', ['email' => $member->email, 'password' => 'password', 'remember' => '0'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($member);
        $this->post(self::MAIN.'/account/logout')->assertRedirect();

        $this->enableIdentity();
        config(['turnstile.force_off' => true]);
        $this->get(self::MAIN.'/login')->assertOk()->assertDontSee('data-turnstile-sitekey', false);
        $this->post(self::MAIN.'/login', ['email' => $member->email, 'password' => 'password', 'remember' => '0'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($member);
        Http::assertNothingSent();
    }

    public function test_owner_tests_both_sites_before_enabling_and_saves_versioned_configuration(): void
    {
        Http::fake(function (ClientRequest $request) {
            $this->assertSame(Turnstile::VERIFY_URL, $request->url());
            $this->assertSame(self::SECRET_KEY, $request['secret']);

            return Http::response([
                'success' => true,
                'hostname' => $request['response'] === 'probe-canada' ? 'canadamb.ca' : 'brandonmb.ca',
                'action' => Turnstile::TEST_ACTION,
            ]);
        });
        $this->actingAs(User::factory()->create(['role' => 'network_admin']))
            ->get(self::BRANDON.self::TEST)->assertForbidden();
        $this->post(self::MAIN.self::TEST)->assertForbidden();
        $this->put(self::MAIN.self::SETTINGS)->assertForbidden();

        $owner = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($owner);
        $settings = app(NetworkSettings::class);
        $settings->savePublished($owner->id, fn ($current) => array_replace($current, ['pwa_install_enabled' => false]));
        $settings->saveDraft($owner->id, fn ($current) => array_replace($current, ['pwa_install_enabled' => true]));
        $this->get(self::MAIN.self::TEST)->assertOk()->assertDontSee('data-turnstile-sitekey', false);
        $this->put(self::MAIN.self::SETTINGS, $this->settingsInput())->assertRedirect()->assertSessionHasNoErrors();
        $this->get(self::MAIN.self::TEST)->assertOk()->assertSee(self::SITE_KEY)->assertDontSee(self::SECRET_KEY);
        $this->get(self::BRANDON.self::TEST)->assertOk()->assertSee(self::SITE_KEY)->assertDontSee(self::SECRET_KEY);

        $this->post(self::MAIN.self::TEST, [Turnstile::FIELD => 'probe-canada'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->put(self::MAIN.self::SETTINGS, $this->settingsInput(true))->assertRedirect()
            ->assertSessionHasErrors(Turnstile::ERROR);
        $this->post(self::BRANDON.self::TEST, [Turnstile::FIELD => 'probe-brandon'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $input = $this->settingsInput(true);
        $this->put(self::MAIN.self::SETTINGS, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->put(self::MAIN.self::SETTINGS, $input)->assertRedirect()->assertSessionHasErrors('configuration_version');

        $state = $settings->state();
        $published = $settings->revision($state->published_id)['turnstile'];
        $draft = $settings->revision($state->draft_id);
        $this->assertTrue($draft['pwa_install_enabled']);
        $this->assertSame($published, $draft['turnstile']);
        $this->assertSame($published, $settings->revision($state->previous_id)['turnstile']);
        $this->assertTrue($published['enabled']);
        $this->assertTrue($published['groups']['identity']);
        $this->assertFalse($published['groups']['community']);
        $this->assertStringNotContainsString(self::SECRET_KEY, json_encode($published, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('probe-brandon', DB::table('audit_logs')->where('action', 'turnstile.host_verified')->pluck('context')->implode(''));
        Http::assertSentCount(2);
    }

    public function test_invalid_identity_verification_recovers_locally_and_never_flashes_token(): void
    {
        $this->enableIdentity();
        Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => false])]);
        $member = User::factory()->create();
        $input = ['email' => $member->email, 'password' => 'password', 'remember' => '0'];

        $this->get(self::MAIN.'/login')->assertOk()->assertSee('data-turnstile-action="login"', false);
        $this->post(self::MAIN.'/login', $input)->assertRedirect(self::MAIN.'/login')
            ->assertSessionHasErrors(Turnstile::ERROR)->assertSessionHasInput('email', $member->email);
        Http::assertNothingSent();

        $this->withHeader('Referer', 'https://example.test/login')->post(self::MAIN.'/login', $input + [Turnstile::FIELD => 'invalid-bot-token'])
            ->assertRedirect(self::MAIN.'/login')->assertSessionHasErrors(Turnstile::ERROR);
        $this->assertNull(session()->getOldInput(Turnstile::FIELD));
        $this->assertGuest();
        Http::assertSentCount(1);
    }

    public function test_matching_identity_verification_reaches_authentication(): void
    {
        $this->enableIdentity();
        Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => true, 'hostname' => 'canadamb.ca', 'action' => 'login'])]);
        $member = User::factory()->create();
        $this->post(self::MAIN.'/login', [
            'email' => $member->email,
            'password' => 'password',
            'remember' => '0',
            Turnstile::FIELD => 'login-token',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($member);
        Http::assertSentCount(1);
    }

    public function test_verification_rejects_provider_failure_metadata_mismatches_and_replay_across_hosts(): void
    {
        $this->enableIdentity();
        Http::fake([
            Turnstile::VERIFY_URL => Http::sequence()
                ->push(['success' => true, 'hostname' => 'example.com'])
                ->push(['success' => true, 'hostname' => 'brandonmb.ca', 'action' => 'login'])
                ->push(['success' => true, 'hostname' => 'canadamb.ca', 'action' => 'register'])
                ->push('malformed-response')
                ->push(['success' => true, 'hostname' => 'canadamb.ca', 'action' => 'login'], 503)
                ->pushFailedConnection()
                ->push(['success' => true, 'hostname' => 'canadamb.ca', 'action' => 'login'])
                ->push(['success' => true, 'hostname' => 'brandonmb.ca', 'action' => 'marketplace-create']),
        ]);
        $turnstile = app(Turnstile::class);
        $canada = $this->requestFor(self::MAIN, 'network');
        $brandon = $this->requestFor(self::BRANDON, 'brandon');
        $unresolved = Request::create(self::MAIN, 'POST');
        $this->assertFalse($turnstile->verify($unresolved, 'login', 'no-resolved-site'));
        $this->assertFalse($turnstile->verify($canada, 'login', ['bad-token']));
        $this->assertFalse($turnstile->verify($canada, 'login', str_repeat('x', 2049)));
        Http::assertNothingSent();

        foreach (['dummy-result', 'wrong-host', 'wrong-action', 'malformed-body', 'provider-503', 'timeout'] as $token) {
            $this->assertFalse($turnstile->verify($canada, 'login', $token), $token);
        }
        $this->assertTrue($turnstile->verify($canada, 'login', 'spent-token'));
        $this->assertFalse($turnstile->verify($brandon, 'marketplace-create', 'spent-token'));
        $this->assertDatabaseHas('cache', ['key' => config('cache.prefix').'turnstile:redeemed:'.hash('sha256', 'spent-token')]);
    }

    public function test_secret_rotation_fails_closed_before_provider_verification(): void
    {
        $this->enableIdentity();
        Http::fake();
        config(['turnstile.secret_key' => 'rotated-secret']);
        $this->get(self::MAIN.'/login')->assertOk()->assertSee(Turnstile::UNAVAILABLE_MESSAGE)
            ->assertDontSee('data-turnstile-sitekey', false);
        $member = User::factory()->create();
        $this->post(self::MAIN.'/login', [
            'email' => $member->email, 'password' => 'password', Turnstile::FIELD => 'still-rejected',
        ])->assertRedirect(self::MAIN.'/login')->assertSessionHasErrors(Turnstile::ERROR);
        $this->assertGuest();
        Http::assertNothingSent();
    }

    private function enableIdentity(): void
    {
        $owner = User::factory()->create(['role' => 'super_admin']);
        $turnstile = app(Turnstile::class);
        app(NetworkSettings::class)->savePublished($owner->id, fn ($current) => array_replace($current, [
            'turnstile' => [
                'site_key' => self::SITE_KEY,
                'enabled' => true,
                'groups' => ['identity' => true],
                'profile' => $turnstile->credentialProfile(self::SITE_KEY),
            ],
        ]));
    }

    private function settingsInput(bool $enabled = false): array
    {
        return [
            'configuration_version' => NetworkSettings::stateVersion(app(NetworkSettings::class)->state()),
            'turnstile_site_key' => self::SITE_KEY,
            'turnstile_enabled' => $enabled,
            'turnstile_groups' => ['identity' => '1'],
        ];
    }

    private function requestFor(string $origin, string $code): Request
    {
        $request = Request::create($origin, 'POST');
        $request->attributes->set('site', Site::with('domain')->where('code', $code)->sole());

        return $request;
    }
}
