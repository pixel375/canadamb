<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\HomepagePreferences;
use App\Support\NetworkSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomepagePreferencesTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_homepage_preferences_are_private_shared_and_do_not_block_browsing(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $seller = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $listing = fn (string $title) => Listing::create([
            'user_id' => $seller->id, 'location_id' => $brandon->id, 'category' => 'furniture', 'condition' => 'good',
            'title' => $title, 'description' => 'A listing used to check homepage preferences.',
            'price_cents' => 1000, 'status' => 'active',
        ])->forceFill(['published_at' => now(), 'expires_at' => now()->addDay()])->save();
        $listing('Primary listing fixture');
        $listing('Related listing fixture');
        $path = '/marketplace/'.Listing::where('title', 'Primary listing fixture')->sole()->id;
        $save = 'https://canadamb.ca/account/settings/homepage';

        $this->post($save, ['sections' => []])->assertRedirect();
        $this->actingAs($member)->get('https://brandonmb.ca/account/settings')->assertOk()->assertSee('Homepage &amp; recommendations', false);
        $this->get('https://brandonmb.ca'.$path)->assertOk()->assertSee('Related listing fixture');
        $this->post($save, ['sections' => ['unknown' => '1']])->assertSessionHasErrors('sections');
        $this->post($save, ['sections' => ['jobs' => '1']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(7, $member->fresh()->homepage_hidden_sections);

        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/')->assertOk()->assertSee('home-jobs-title')->assertSee('home-explore-link')
                ->assertDontSee('id="market-title"', false)->assertDontSee('id="news-title"', false)
                ->assertDontSee('id="business-title"', false)->assertDontSee('id="home-events-title"', false)
                ->assertDontSee('id="home-discussions-title"', false);
            $this->get($host.$path)->assertOk()->assertSee('Primary listing fixture')->assertDontSee('Related listing fixture');
        }

        $settings = app(NetworkSettings::class);
        $settings->savePublished($member->id, function (array $current) {
            $current['modules']['jobs'] = false;

            return $current;
        });
        $this->get('https://brandonmb.ca/')->assertOk()->assertDontSee('home-jobs-title');
        $this->assertTrue(HomepagePreferences::shows($member->fresh(), 'jobs'));
        $this->post('https://brandonmb.ca/account/settings/homepage', ['reset_homepage' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($member->fresh()->homepage_hidden_sections);
        $this->get('https://canadamb.ca/')->assertOk()->assertSee('id="market-title"', false)->assertDontSee('home-jobs-title');
    }
}
