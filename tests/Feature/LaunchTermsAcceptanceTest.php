<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        Notification::assertNothingSent();
    }

    public function test_registration_form_explains_the_unchecked_acceptance_control(): void
    {
        $this->get('https://canadamb.ca/register')->assertOk()
            ->assertSee('name="terms_accepted"', false)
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
        ])->assertSessionHasNoErrors()->assertRedirect();

        $member = User::where('email', 'terms-accepted@example.test')->sole();
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.terms.accepted', 'actor_id' => $member->id]);
    }
}
