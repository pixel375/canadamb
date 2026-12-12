<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LaunchTerms;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaunchPolicyPagesTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_both_sites_explain_operating_rules_and_privacy_without_signin(): void
    {
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $site) {
            $this->get($site.'/policies')->assertOk()
                ->assertSee(LaunchTerms::PATH)
                ->assertSee('/contact?topic=appeal')
                ->assertSee('/contact?topic=copyright')
                ->assertSee('five business days')
                ->assertSee('Food listings')
                ->assertSee('expired, recalled, unsafe or unlawfully prepared food')
                ->assertDontSee('Draft for review');
            $this->get($site.'/privacy-overview')->assertOk()
                ->assertSee('/contact?topic=privacy')
                ->assertSee('WeatherAPI')
                ->assertSee('terms agreement')
                ->assertSee('may be processed outside Canada')
                ->assertDontSee('automatically deletes');
        }
    }

    public function test_directory_and_job_submissions_require_the_same_agreement(): void
    {
        $site = 'https://canadamb.ca';
        $this->actingAs(User::factory()->create());

        foreach (['/account/businesses', '/account/businesses/1/jobs', '/account/businesses/1/updates'] as $path) {
            $this->post($site.$path, ['name' => 'must not publish'])->assertStatus(303)->assertRedirect($site.'/account/terms');
        }
        $this->get($site.'/contact?topic=appeal')->assertOk();
        $this->get($site.'/contact?topic=copyright')->assertOk();
    }
}
