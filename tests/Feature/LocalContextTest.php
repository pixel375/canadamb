<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\LocalWeather;
use App\Support\NetworkSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LocalContextTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_weather_recovers_only_missing_coordinates_for_the_two_verified_seeded_cities(): void
    {
        Http::preventStrayRequests();
        $weather = app(LocalWeather::class);
        $settings = ['weather_enabled' => true, 'weather_key_encrypted' => Crypt::encryptString('fixture-weather-coordinates-key')];
        Http::fake(['https://api.weatherapi.com/v1/current.json*' => Http::response(['current' => [
            'temp_c' => -5,
            'condition' => ['text' => 'Cloudy'],
            'last_updated_epoch' => now()->timestamp,
        ]])]);
        foreach (['brandon' => '49.847,-99.952', 'winnipeg' => '49.884,-97.146'] as $slug => $coordinates) {
            $city = Location::where('slug', $slug)->sole();
            $city->update(['latitude' => null, 'longitude' => null]);
            $this->assertTrue(LocalWeather::supported($city));
            $this->assertSame(-5.0, $weather->current($city, $settings)['temperature_c']);
            Http::assertSent(fn ($request) => $request['q'] === $coordinates);
            $this->assertNull($city->fresh()->latitude);
            $this->assertNull($city->fresh()->longitude);
            $city->latitude = 48.2;
            $this->assertFalse(LocalWeather::supported($city));
        }
        Http::assertSentCount(2);
    }

    public function test_signed_out_canadamb_uses_winnipeg_and_keeps_the_weather_panel_short(): void
    {
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $owner = User::factory()->create(['role' => 'super_admin']);
        $settings = app(NetworkSettings::class);
        $settings->saveDraft($owner->id, fn (array $current) => array_replace($current, [
            'weather_enabled' => true,
            'weather_key_encrypted' => Crypt::encryptString('fixture-weather-sidebar-key'),
        ]));
        $this->actingAs($owner)->post('https://canadamb.ca/admin/settings/publish', [
            'configuration_version' => NetworkSettings::stateVersion($settings->state()),
        ])->assertRedirect();
        auth()->logout();

        $this->get('https://canadamb.ca/?location=brandon')->assertOk()
            ->assertSee('data-local-weather="/local-weather/'.$winnipeg->id.'"', false)
            ->assertDontSee('data-local-weather="/local-weather/'.$brandon->id.'"', false)
            ->assertSee('data-manitoba-clock', false)
            ->assertDontSee('Manitoba time')
            ->assertDontSee('data-weather-observed', false)
            ->assertSee('class="weather-credit" href="https://www.weatherapi.com/"', false)
            ->assertDontSee('Informational only');
        $this->get('https://brandonmb.ca/?location=winnipeg')->assertOk()
            ->assertSee('data-local-weather="/local-weather/'.$brandon->id.'"', false);
    }

    public function test_weather_is_opt_in_encrypted_scoped_cached_and_never_exposes_credentials(): void
    {
        Http::preventStrayRequests();
        $place = Location::where('slug', 'brandon')->sole();
        $place->update(['latitude' => 49.84, 'longitude' => -99.95]);
        $path = '/local-weather/'.$place->id;
        $base = 'https://canadamb.ca';
        $key = 'fixture-weather-key-123456789';
        $this->getJson('https://brandonmb.ca'.$path)->assertNotFound();
        $settings = app(NetworkSettings::class);
        $data = ['configuration_version' => NetworkSettings::stateVersion($settings->state()), 'local_clock_enabled' => '1',
            'clock_format' => '24', 'weather_enabled' => '1', 'credential_action' => 'replace', 'weather_api_key' => $key];
        $this->actingAs(User::factory()->create())->post($base.'/admin/local-context', $data)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->post($base.'/admin/local-context', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->get($base.'/admin/local-context')->assertOk()->assertSee('Configured (hidden)')->assertDontSee($key);
        $revision = DB::table('configuration_revisions')->where('id', $settings->state()->draft_id)->value('settings');
        $this->assertStringNotContainsString($key, $revision);
        $this->assertArrayHasKey('weather_key_encrypted', json_decode($revision, true));
        $this->post($base.'/admin/local-context', array_replace($data, ['weather_api_key' => 'invalid']))->assertSessionHasErrors('weather_api_key');
        $this->assertNull(session()->getOldInput('weather_api_key'));
        $this->getJson('https://brandonmb.ca'.$path)->assertNotFound();
        $this->post($base.'/admin/settings/publish', ['configuration_version' => NetworkSettings::stateVersion($settings->state())])->assertRedirect();
        $this->get('https://brandonmb.ca/')->assertOk()->assertSee($path)->assertDontSee($key);
        $other = Location::where('slug', 'winnipeg')->sole();
        $this->getJson('https://brandonmb.ca/local-weather/'.$other->id)->assertNotFound();
        Http::fakeSequence('https://api.weatherapi.com/v1/current.json*')
            ->push(['current' => ['temp_c' => -12.3, 'condition' => ['text' => 'Cloudy'], 'last_updated_epoch' => now()->timestamp]])
            ->push(['error' => ['message' => 'Provider unavailable']], 503);
        $this->getJson('https://brandonmb.ca'.$path)->assertOk()->assertJsonPath('weather.temperature_c', -12)->assertDontSee($key);
        $this->getJson($base.$path)->assertOk()->assertJsonPath('weather.condition', 'Cloudy');
        Http::assertSentCount(1);
        $this->travel(46)->minutes();
        $this->getJson($base.$path)->assertStatus(503)->assertJsonPath('weather', null)->assertDontSee($key);
        $this->getJson($base.$path)->assertStatus(503)->assertJsonPath('weather', null);
        Http::assertSentCount(2);
    }

    public function test_provider_rejection_cools_down_all_locations_and_corrupt_keys_do_not_consume_budget(): void
    {
        Http::preventStrayRequests();
        $weather = app(LocalWeather::class);
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $brandon->update(['latitude' => 49.84, 'longitude' => -99.95]);
        $winnipeg->update(['latitude' => 49.89, 'longitude' => -97.14]);
        $settings = ['weather_enabled' => true, 'weather_key_encrypted' => Crypt::encryptString('fixture-rejected-key-123456789')];
        $before = $weather->dailyUsage();
        $this->assertNull($weather->current($brandon, array_replace($settings, ['weather_key_encrypted' => 'corrupt'])));
        $this->assertSame($before, $weather->dailyUsage());
        Http::fakeSequence('https://api.weatherapi.com/v1/current.json*')->push([], 429)
            ->push(['current' => ['temp_c' => -7, 'condition' => ['text' => 'Clear'], 'last_updated_epoch' => now()->timestamp]]);
        $this->assertNull($weather->current($brandon, $settings));
        $sameKey = array_replace($settings, ['weather_key_encrypted' => Crypt::encryptString('fixture-rejected-key-123456789')]);
        $this->assertNotSame($settings['weather_key_encrypted'], $sameKey['weather_key_encrypted']);
        $this->assertNull($weather->current($winnipeg, $sameKey, diagnostic: true));
        Http::assertSentCount(1);
        $this->travel(31)->minutes();
        $this->assertSame(-7.0, $weather->current($winnipeg, $settings)['temperature_c']);
        Http::assertSentCount(2);
        $winnipeg->province = 'SK';
        $this->assertFalse(LocalWeather::supported($winnipeg));
    }

    public function test_weather_rejects_exactly_expired_observation_and_malformed_payload(): void
    {
        Http::preventStrayRequests();
        $this->freezeTime();
        $place = Location::where('slug', 'brandon')->sole();
        $place->update(['latitude' => 49.84, 'longitude' => -99.95]);
        $weather = app(LocalWeather::class);
        $settings = ['weather_enabled' => true, 'weather_key_encrypted' => Crypt::encryptString('fixture-expired-key-123456789')];
        Http::fakeSequence('https://api.weatherapi.com/v1/current.json*')
            ->push(['current' => ['temp_c' => 2, 'condition' => ['text' => 'Clear'], 'last_updated_epoch' => now()->subHours(2)->timestamp]])
            ->push(['current' => ['temp_c' => 2, 'condition' => ['text' => ['malformed']], 'last_updated_epoch' => now()->timestamp]])
            ->push(['current' => ['temp_c' => 2, 'condition' => ['text' => 'Clear'], 'last_updated_epoch' => now()->timestamp]]);
        $this->assertNull($weather->current($place, $settings));
        $this->assertNull($weather->current($place, $settings));
        Http::assertSentCount(1);
        $place->latitude = 49.85;
        $this->assertNull($weather->current($place, $settings));
        $place->latitude = 49.86;
        $this->assertNotNull($weather->current($place, $settings));
        Http::assertSentCount(3);
    }

    public function test_weather_burst_limit_is_shared_without_consuming_daily_budget_on_rejection(): void
    {
        Http::preventStrayRequests();
        $this->freezeTime();
        $place = Location::where('slug', 'brandon')->sole();
        $place->update(['latitude' => 49.84, 'longitude' => -99.95]);
        $weather = app(LocalWeather::class);
        $settings = ['weather_enabled' => true, 'weather_key_encrypted' => Crypt::encryptString('fixture-burst-key-123456789')];
        Http::fake(['https://api.weatherapi.com/v1/current.json*' => Http::response(['current' => ['temp_c' => -5, 'condition' => ['text' => 'Clear'], 'last_updated_epoch' => now()->timestamp]])]);
        $before = $weather->dailyUsage();
        for ($index = 0; $index < LocalWeather::SECOND_LIMIT; $index++) {
            $place->latitude = 49.84 + $index / 100;
            $this->assertNotNull($weather->current($place, $settings, diagnostic: $index % 2 === 0));
        }
        $place->latitude = 49.95;
        $this->assertNull($weather->current($place, $settings));
        $this->assertSame($before + LocalWeather::SECOND_LIMIT, $weather->dailyUsage());
        Http::assertSentCount(LocalWeather::SECOND_LIMIT);
        $this->travel(2)->seconds();
        $this->assertNotNull($weather->current($place, $settings));
        Http::assertSentCount(LocalWeather::SECOND_LIMIT + 1);
    }

    public function test_weather_cache_is_coordinate_bound_and_expires_with_observation_age(): void
    {
        Http::preventStrayRequests();
        $place = Location::where('slug', 'brandon')->sole();
        $place->update(['latitude' => 49.84, 'longitude' => -99.95]);
        $settings = app(NetworkSettings::class);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, [
            'weather_enabled' => true, 'weather_key_encrypted' => Crypt::encryptString('fixture-weather-key-123456789'),
        ]));
        $settings->publish($admin->id);
        Http::fakeSequence('https://api.weatherapi.com/v1/current.json*')
            ->push(['current' => ['temp_c' => -10, 'condition' => ['text' => 'Cloudy'], 'last_updated_epoch' => now()->subMinutes(115)->timestamp]])
            ->push(['current' => ['temp_c' => -5, 'condition' => ['text' => 'Clear'], 'last_updated_epoch' => now()->timestamp]])
            ->push(['current' => ['temp_c' => 2, 'condition' => ['text' => 'Sunny'], 'last_updated_epoch' => now()->timestamp]]);
        $url = 'https://brandonmb.ca/local-weather/'.$place->id;
        $this->getJson($url)->assertOk()->assertJsonPath('weather.temperature_c', -10);
        $this->getJson($url)->assertOk()->assertJsonPath('weather.temperature_c', -10);
        Http::assertSentCount(1);
        $this->travel(6)->minutes();
        $this->getJson($url)->assertOk()->assertJsonPath('weather.temperature_c', -5);
        $place->update(['latitude' => 49.86]);
        $this->getJson($url)->assertOk()->assertJsonPath('weather.temperature_c', 2);
        Http::assertSentCount(3);
    }

    public function test_community_experience_overrides_are_role_protected_local_and_cannot_enable_disabled_utilities(): void
    {
        Http::preventStrayRequests();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $operator = User::factory()->create(['role' => 'network_admin']);
        $site = Site::where('code', 'brandon')->sole();
        $site->location->update(['latitude' => 49.84, 'longitude' => -99.95]);
        $settings = app(NetworkSettings::class);
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, [
            'weather_enabled' => true, 'weather_key_encrypted' => Crypt::encryptString('fixture-weather-key-123456789'),
        ]));
        $settings->publish($admin->id);
        $base = 'https://canadamb.ca/admin/communities/'.$site->id;
        $data = ['version' => $site->configurationVersion(), 'preset' => 'forest', 'clock' => 'inherit', 'clock_format' => '24', 'weather' => 'hide'];
        $this->actingAs($operator)->post($base.'/experience', $data)->assertForbidden();
        $this->actingAs($admin)->get($base)->assertOk()->assertSee('Community appearance and utilities');
        $this->post($base.'/experience', $data)->assertRedirect($base)->assertSessionHasNoErrors();
        $this->post($base.'/experience', $data)->assertSessionHasErrors('version');
        $this->get('https://brandonmb.ca/')->assertOk()->assertSee('#166534')->assertSee('data-clock-format="24"', false)->assertDontSee('data-local-weather=', false);
        $this->get('https://canadamb.ca/?location=brandon')->assertOk()->assertDontSee('#166534')->assertSee('data-clock-format="12"', false)->assertSee('data-local-weather=', false);
        $this->getJson('https://brandonmb.ca/local-weather/'.$site->location_id)->assertNotFound();
        Http::assertNothingSent();
        $this->post($base.'/experience', array_replace($data, ['version' => $site->fresh()->configurationVersion(), 'weather' => 'show']))->assertSessionHasErrors('weather');
        $this->actingAs($operator)->put($base, [
            'version' => $site->fresh()->configurationVersion(), 'name' => $site->name, 'description' => $site->description,
            'accent_type' => 'solid', 'accent_colors' => '#228855', 'accent_thickness' => 4, 'accent_direction' => 90,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('forest', $site->fresh()->overrides['experience']['preset']);
        $this->actingAs($admin)->post($base.'/experience', array_replace($data, [
            'version' => $site->fresh()->configurationVersion(), 'preset' => 'inherit', 'clock' => 'inherit', 'clock_format' => 'inherit', 'weather' => 'inherit',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, ['local_clock_enabled' => false, 'weather_enabled' => false]));
        $settings->publish($admin->id);
        $this->get('https://brandonmb.ca/')->assertOk()->assertDontSee('#166534')->assertDontSee('data-manitoba-clock', false)->assertDontSee('data-local-weather=', false);
        $this->getJson('https://brandonmb.ca/local-weather/'.$site->location_id)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'site.experience', 'site_id' => $site->id]);
    }

    public function test_admin_can_check_saved_weather_credential_without_publishing_or_exposing_it(): void
    {
        Http::preventStrayRequests();
        $place = Location::where('slug', 'brandon')->sole();
        $place->update(['latitude' => 49.84, 'longitude' => -99.95]);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $settings = app(NetworkSettings::class);
        $key = 'fixture-diagnostic-key-123456789';
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, [
            'weather_enabled' => false, 'weather_key_encrypted' => Crypt::encryptString($key),
        ]));
        $state = $settings->state();
        $base = 'https://canadamb.ca/admin/local-context';
        $data = ['configuration_version' => NetworkSettings::stateVersion($state), 'location_id' => $place->id, 'confirm_test' => '1'];
        $this->actingAs(User::factory()->create(['role' => 'network_admin']))->post($base.'/diagnostic', $data)->assertForbidden();
        $this->actingAs($admin)->get($base)->assertOk()->assertSee('Weather diagnostics')->assertSee('Check saved weather credential')->assertDontSee($key);
        Http::assertNothingSent();
        $this->post($base.'/diagnostic', array_replace($data, ['configuration_version' => str_repeat('0', 64)]))->assertSessionHasErrors('configuration_version');
        Http::assertNothingSent();
        Http::fakeSequence('https://api.weatherapi.com/v1/current.json*')
            ->push(['current' => ['temp_c' => -10, 'condition' => ['text' => 'Cloudy'], 'last_updated_epoch' => now()->timestamp]]);
        $this->post($base.'/diagnostic', $data)->assertRedirect($base)->assertSessionHasNoErrors();
        $this->get($base)->assertSee('A valid diagnostic weather observation is available')->assertSee('1 / 2,000')->assertDontSee($key);
        $this->assertEquals($state->published_id, $settings->state()->published_id);
        $this->assertEquals($state->draft_id, $settings->state()->draft_id);
        $this->getJson('https://brandonmb.ca/local-weather/'.$place->id)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'configuration.weather-diagnostic', 'actor_id' => $admin->id]);
        $this->post($base.'/diagnostic', $data)->assertRedirect($base);
        Http::assertSentCount(1);
        $this->travel(46)->minutes();
        RateLimiter::increment('local-weather:budget:'.now('UTC')->toDateString(), 86400, 2000);
        $this->post($base.'/diagnostic', $data)->assertRedirect($base);
        $this->get($base)->assertSee('No valid diagnostic weather observation is available')->assertDontSee($key);
        Http::assertSentCount(1);
    }
}
