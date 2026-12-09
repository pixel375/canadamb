<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LaunchTerms;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LaunchTermsAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_signup_without_affirmative_terms_and_age_acceptance_does_not_create_an_account(): void
    {
        Notification::fake();
        $email = 'terms-missing@example.test';

        $this->post('https://canadamb.ca/register', [
            'name' => 'Policy Fixture',
            'email' => $email,
            'password' => 'Fixture4567',
            'password_confirmation' => 'Fixture4567',
        ])->assertSessionHasErrors('terms_accepted');

        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertDatabaseMissing('audit_logs', ['action' => LaunchTerms::ACCEPTED_ACTION]);
        Notification::assertNothingSent();
    }

    public function test_registration_form_explains_the_unchecked_acceptance_control(): void
    {
        $this->get('https://canadamb.ca/register')->assertOk()
            ->assertSee('name="terms_accepted"', false)
            ->assertDontSee('name="terms_accepted" value="1" required checked', false)
            ->assertSee(LaunchTerms::PATH)
            ->assertSee('18 or older')
            ->assertSee('Terms of Service');
    }

    public function test_affirmative_signup_records_the_accepted_version_without_collecting_birthdate(): void
    {
        Notification::fake();
        $this->get('https://canadamb.ca/register')->assertOk();
        $this->post('https://canadamb.ca/register', [
            'name' => 'Policy Fixture',
            'email' => 'terms-accepted@example.test',
            'password' => 'Fixture4567',
            'password_confirmation' => 'Fixture4567',
            'terms_accepted' => '1',
            'terms_version' => LaunchTerms::VERSION,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $member = User::where('email', 'terms-accepted@example.test')->sole();
        $this->assertDatabaseHas('audit_logs', ['action' => LaunchTerms::ACCEPTED_ACTION, 'actor_id' => $member->id]);
        $acceptance = DB::table('audit_logs')->where('action', LaunchTerms::ACCEPTED_ACTION)->where('actor_id', $member->id)->sole();
        $this->assertSame(['version' => LaunchTerms::VERSION], json_decode($acceptance->context, true, 512, JSON_THROW_ON_ERROR));
        $this->assertNotNull($acceptance->created_at);
    }

    public function test_stale_terms_cannot_be_accepted_and_both_sites_show_the_same_edition(): void
    {
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $site) {
            $this->get($site.LaunchTerms::PATH)->assertOk()->assertSee('Terms of Service')->assertSee(LaunchTerms::VERSION);
        }

        Notification::fake();
        $this->post('https://canadamb.ca/register', [
            'name' => 'Policy Fixture',
            'email' => 'terms-stale@example.test',
            'password' => 'Fixture4567',
            'password_confirmation' => 'Fixture4567',
            'terms_accepted' => '1',
            'terms_version' => 'not-the-current-edition',
        ])->assertSessionHasErrors('terms_version');

        $this->assertDatabaseMissing('users', ['email' => 'terms-stale@example.test']);
        Notification::assertNothingSent();
    }
}
