<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use App\Support\NetworkSettings;
use App\Support\WeatherPresentation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherPreferenceTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        config(['network.signup_locations' => true]);
        (require database_path('proposed-migrations/2026_11_26_000015_create_user_signup_locations.php'))->up();
        $settings = app(NetworkSettings::class);
        $owner = User::factory()->create(['role' => 'super_admin']);
        $settings->saveDraft($owner->id, fn (array $current) => array_replace($current, [
            'weather_enabled' => true,
            'weather_key_encrypted' => Crypt::encryptString('fixture-weather-preference-key'),
        ]), NetworkSettings::stateVersion($settings->state()));
        $this->actingAs($owner)->post('https://canadamb.ca/admin/settings/publish', [
            'configuration_version' => NetworkSettings::stateVersion($settings->state()),
        ])->assertRedirect();
        Http::preventStrayRequests();
    }

    public function test_imported_community_weather_uses_its_coordinates_and_keeps_portal_scope(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        try {
            file_put_contents($file, "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\nTST01,Weather Expansion Fixture,Locality,50.123,-99.456,Manitoba\n");
            $this->artisan('locations:import-cgn', ['file' => $file, '--apply' => true, '--rehearsal-only' => true])->assertSuccessful();
        } finally {
            unlink($file);
        }
        $place = Location::where('source_key', 'TST01')->sole();
        $member = User::factory()->create();
        DB::table('user_signup_locations')->insert(['user_id' => $member->id, 'location_id' => $place->id, 'created_at' => now()]);
        Http::fake(['https://api.weatherapi.com/v1/current.json*' => Http::response(['current' => [
            'temp_c' => -8, 'condition' => ['text' => 'Clear'], 'last_updated_epoch' => now()->timestamp,
        ]])]);
        $this->actingAs($member)->getJson('https://canadamb.ca/local-weather/account?location=brandon')->assertOk()->assertJsonPath('place', $place->name);
        $this->getJson('https://canadamb.ca/local-weather/'.$place->id)->assertOk()->assertJsonPath('place', $place->name);
        $this->getJson('https://brandonmb.ca/local-weather/'.$place->id)->assertNotFound();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['q'] === '50.123,-99.456');
    }

    public function test_account_weather_does_not_follow_the_browse_filter_or_override_the_local_portal(): void
    {
        $member = User::factory()->create();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        DB::table('user_signup_locations')->insert(['user_id' => $member->id, 'location_id' => $winnipeg->id, 'created_at' => now()]);
        Http::fake(['https://api.weatherapi.com/v1/current.json*' => Http::response(['current' => [
            'temp_c' => -7, 'condition' => ['text' => 'Clear'], 'last_updated_epoch' => now()->timestamp,
        ]])]);

        $this->actingAs($member)->get('https://canadamb.ca/?location=brandon')->assertOk()
            ->assertSee('data-local-weather="/local-weather/account"', false);
        $this->getJson('https://canadamb.ca/local-weather/account')->assertOk()->assertJsonPath('place', 'Winnipeg');
        $this->getJson('https://brandonmb.ca/local-weather/account')->assertNotFound();
        $this->getJson('https://brandonmb.ca/local-weather/'.$winnipeg->id)->assertNotFound();
        $this->post('https://brandonmb.ca/account/settings/weather-location', ['action' => 'reset'])->assertNotFound();
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.weatherapi.com/v1/current.json')
            && $request['q'] === '49.884,-97.146');
    }

    public function test_account_without_signup_community_uses_winnipeg_not_device_preference(): void
    {
        $member = User::factory()->create();
        Http::fake(['https://api.weatherapi.com/v1/current.json*' => Http::response(['current' => [
            'temp_c' => -6, 'condition' => ['text' => 'Clear'], 'last_updated_epoch' => now()->timestamp,
        ]])]);
        $this->actingAs($member)->withCookie('canadamb_community', 'brandon')
            ->getJson('https://canadamb.ca/local-weather/account?location=brandon')
            ->assertOk()->assertJsonPath('place', 'Winnipeg');
        $this->get('https://canadamb.ca/account/settings')->assertOk()
            ->assertSee('Default location')->assertSee('Browsing community')
            ->assertSee('href="/local-weather/account/forecast"', false);
        Http::assertSent(fn ($request) => $request['q'] === '49.884,-97.146');
    }

    public function test_forecast_uses_same_weather_scope_and_caches_only_valid_fields(): void
    {
        $member = User::factory()->create();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $brandon = Location::where('slug', 'brandon')->sole();
        DB::table('user_signup_locations')->insert(['user_id' => $member->id, 'location_id' => $winnipeg->id, 'created_at' => now()]);
        $date = now('America/Winnipeg')->toDateString();
        Http::fake(['https://api.weatherapi.com/v1/forecast.json*' => Http::response([
            'current' => ['temp_c' => -9, 'condition' => ['text' => 'Partly Cloudy', 'icon' => 'https://unexpected.example/weather.png'], 'last_updated_epoch' => now()->timestamp,
                'is_day' => 1, 'feelslike_c' => -17, 'wind_kph' => 20, 'humidity' => 83],
            'forecast' => ['forecastday' => [[
                'date' => $date, 'day' => ['maxtemp_c' => -3, 'mintemp_c' => -15, 'condition' => ['text' => 'Fixture snow']],
                'hour' => [
                    ['time' => $date.' 12:00', 'temp_c' => -7, 'condition' => ['text' => 'Fixture hourly'], 'feelslike_c' => -12, 'chance_of_snow' => 90],
                    ['time' => $date.' 13:00', 'temp_c' => 999, 'condition' => ['text' => 'Invalid hour']],
                ],
            ]]],
            'secret' => 'never-render-provider-body',
        ])]);
        $this->actingAs($member)->get('https://canadamb.ca/?location=brandon')->assertOk()
            ->assertSee('href="/local-weather/account/forecast"', false);
        Http::assertNothingSent();
        $path = 'https://canadamb.ca/local-weather/account/forecast';
        $this->get($path.'?location=brandon')->assertOk()->assertSee('Winnipeg forecast')
            ->assertSee('Fixture snow')->assertSee('Fixture hourly')->assertSee('Feels like -12°C')
            ->assertSee('Current conditions')->assertSee('weather-symbol--partly', false)->assertSee('Updated')
            ->assertSee('weather-hero-temperature', false)->assertSee('weather-hour-list', false)->assertDontSee('unexpected.example')
            ->assertSee('href="/account/settings#weather-location-heading"', false)
            ->assertDontSee('Invalid hour')->assertDontSee('never-render-provider-body')
            ->assertDontSee('fixture-weather-preference-key')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get($path)->assertOk();
        Http::assertSentCount(1);
        $this->get('https://brandonmb.ca/local-weather/account/forecast')->assertNotFound();
        $this->get('https://brandonmb.ca/local-weather/'.$winnipeg->id.'/forecast')->assertNotFound();
        $this->get('https://brandonmb.ca/local-weather/'.$brandon->id.'/forecast')->assertOk()->assertSee('Brandon forecast')->assertDontSee('Change weather location');
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['days'] === 3 && $request['q'] === '49.884,-97.146');
    }

    public function test_forecast_without_valid_current_observation_keeps_a_labeled_outlook(): void
    {
        $brandon = Location::where('slug', 'brandon')->sole();
        $date = now('America/Winnipeg')->toDateString();
        Http::fake(['https://api.weatherapi.com/v1/forecast.json*' => Http::response([
            'current' => ['temp_c' => 999, 'condition' => ['text' => 'Invalid current'], 'last_updated_epoch' => now()->timestamp],
            'forecast' => ['forecastday' => [[
                'date' => $date, 'day' => ['maxtemp_c' => -3, 'mintemp_c' => -15, 'condition' => ['text' => 'Light freezing rain']],
            ]]],
        ])]);
        $this->get('https://brandonmb.ca/local-weather/'.$brandon->id.'/forecast')->assertOk()
            ->assertSee('Daily outlook')->assertSee('weather-symbol--mixed', false)
            ->assertDontSee('Current conditions')->assertDontSee('Invalid current');
        Http::assertSentCount(1);
        $this->assertSame('night', WeatherPresentation::icon('Clear', false));
        $this->assertSame('partly-night', WeatherPresentation::icon('Partly cloudy', false));
        $this->assertSame('neutral', WeatherPresentation::icon('Unknown'));
    }

    public function test_forecast_recovers_after_the_provider_cache_backoff(): void
    {
        $this->travelTo(now('America/Winnipeg')->setTime(12, 0));
        $brandon = Location::where('slug', 'brandon')->sole();
        $path = 'https://brandonmb.ca/local-weather/'.$brandon->id.'/forecast';
        $date = now('America/Winnipeg')->toDateString();
        Http::fake(['https://api.weatherapi.com/v1/forecast.json*' => Http::sequence()
            ->push([], 503)
            ->push(['forecast' => ['forecastday' => [[
                'date' => $date, 'day' => ['maxtemp_c' => -3, 'mintemp_c' => -15, 'condition' => ['text' => 'Clear']],
            ]]]])]);
        $this->get('https://brandonmb.ca/')->assertOk()
            ->assertSee('href="/local-weather/'.$brandon->id.'/forecast"', false);
        $this->get($path)->assertOk()->assertSee('Forecast unavailable')->assertSee('Try again');
        $this->get($path)->assertOk()->assertSee('Forecast unavailable');
        Http::assertSentCount(1);
        $this->travel(11)->minutes();
        $this->get($path)->assertOk()->assertSee('Daily outlook')->assertSee('Clear');
        Http::assertSentCount(2);
    }

    public function test_custom_lookup_saves_only_a_member_selected_verified_manitoba_match_and_can_reset(): void
    {
        $member = User::factory()->create();
        $base = 'https://canadamb.ca';
        Http::fake([
            'https://api.weatherapi.com/v1/search.json*' => Http::response([
                ['id' => 8001, 'name' => 'Oak Lake', 'region' => 'Manitoba', 'country' => 'Canada', 'lat' => 49.78, 'lon' => -100.63],
                ['id' => 8002, 'name' => 'Oak Lake', 'region' => 'Ontario', 'country' => 'Canada', 'lat' => 49.80, 'lon' => -99.3],
            ]),
            'https://api.weatherapi.com/v1/current.json*' => Http::response(['current' => [
                'temp_c' => -9, 'condition' => ['text' => 'Snow'], 'last_updated_epoch' => now()->timestamp,
            ]]),
        ]);
        $this->actingAs($member)
            ->post($base.'/account/settings/weather-location/search', ['community' => 'Oak Lake'])
            ->assertRedirect('/account/settings#weather-location-heading');
        $this->get($base.'/account/settings')->assertOk()->assertSee('Weather location')->assertSee('Oak Lake')
            ->assertSee('value="Oak Lake"', false)->assertDontSee('value="8002"', false);
        $this->from($base.'/account/settings')->post($base.'/account/settings/weather-location', ['action' => 'save', 'provider_id' => ['8001']])
            ->assertRedirect('/account/settings#weather-location-heading')->assertSessionHasErrors('provider_id');
        $this->get($base.'/account/settings')->assertOk()->assertSee('Verified Manitoba results');
        $this->post($base.'/account/settings/weather-location', ['action' => 'save', 'provider_id' => 8002])->assertSessionHasErrors('provider_id');
        $this->post($base.'/account/settings/weather-location', ['action' => 'save', 'provider_id' => 8001])->assertSessionHasNoErrors()
            ->assertRedirect('/account/settings#weather-location-heading');
        $this->assertDatabaseHas('member_weather_preferences', ['user_id' => $member->id, 'place_name' => 'Oak Lake']);
        $this->post($base.'/account/data-export', ['current_password' => 'password', 'section' => 'weather-preferences'])
            ->assertOk()->assertJsonPath('records.0.place_name', 'Oak Lake')->assertJsonMissingPath('records.0.latitude');
        $this->getJson($base.'/local-weather/account')->assertOk()->assertJsonPath('place', 'Oak Lake')
            ->assertDontSee('fixture-weather-preference-key');
        $this->post($base.'/account/settings/weather-location', ['action' => 'reset'])->assertRedirect('/account/settings#weather-location-heading');
        $this->assertDatabaseMissing('member_weather_preferences', ['user_id' => $member->id]);
        $this->from($base.'/account/settings')->post($base.'/account/settings/weather-location/search', ['community' => ['Oak Lake']])
            ->assertRedirect('/account/settings#weather-location-heading')
            ->assertSessionHasErrors(['community' => 'Enter a Manitoba community name, not an address.']);
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($base.'/account/settings')->assertOk()->assertSee('Enter a Manitoba community name, not an address.')
            ->assertSee('name="community" maxlength="80" value=""', false);
        $this->postJson($base.'/account/settings/weather-location/search', ['community' => ['Oak Lake']])
            ->assertUnprocessable()->assertJsonValidationErrors('community');
    }
}
