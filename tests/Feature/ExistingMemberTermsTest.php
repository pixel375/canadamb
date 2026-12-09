<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LaunchTerms;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExistingMemberTermsTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_existing_member_can_read_support_and_privacy_but_cannot_post_without_agreeing(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $host = 'https://canadamb.ca';

        $this->get($host.LaunchTerms::PATH)->assertOk();
        $this->get($host.'/contact?topic=privacy')->assertOk();
        $this->get($host.'/privacy-overview')->assertOk();
        $this->get($host.'/account/terms')->assertOk()->assertSee('18 or older')
            ->assertSee(LaunchTerms::PATH)
            ->assertSee('name="terms_accepted" value="1" required', false)
            ->assertDontSee('name="terms_accepted" value="1" required checked', false);
        foreach (['/marketplace', '/community', '/events'] as $path) {
            $this->post($host.$path, ['title' => 'Must not be submitted'])->assertStatus(303)
                ->assertRedirect($host.'/account/terms');
        }
        $this->postJson($host.'/api/v1/marketplace', ['title' => 'Must not be submitted'])->assertForbidden()
            ->assertJsonPath('agreement', '/account/terms');
        $this->get($host.'/marketplace/new')->assertOk()->assertSee('By posting')->assertSee('Accept the terms before posting');
        $this->assertDatabaseMissing('audit_logs', ['action' => LaunchTerms::ACCEPTED_ACTION, 'actor_id' => $user->id]);
    }

    public function test_existing_member_acceptance_is_affirmative_current_and_idempotent(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $path = 'https://canadamb.ca/account/terms';

        $this->post($path, ['terms_version' => LaunchTerms::VERSION])->assertSessionHasErrors('terms_accepted');
        $this->post($path, ['terms_accepted' => '1', 'terms_version' => 'stale'])->assertSessionHasErrors('terms_version');
        $this->assertDatabaseMissing('audit_logs', ['action' => LaunchTerms::ACCEPTED_ACTION, 'actor_id' => $user->id]);

        $input = ['terms_accepted' => '1', 'terms_version' => LaunchTerms::VERSION];
        $this->post($path, $input + ['return' => 'https://elsewhere.example'])->assertStatus(303)->assertRedirect('https://canadamb.ca/account/settings');
        $this->post($path, $input)->assertStatus(303);
        $receipt = DB::table('audit_logs')->where('action', LaunchTerms::ACCEPTED_ACTION)->where('actor_id', $user->id)->sole();
        $this->assertSame(['version' => LaunchTerms::VERSION], json_decode($receipt->context, true, 512, JSON_THROW_ON_ERROR));
        $this->postJson('https://canadamb.ca/api/v1/marketplace', [])->assertUnprocessable();
        $this->get('https://brandonmb.ca/account/terms')->assertOk()->assertSee('Already accepted')->assertDontSee('name="terms_accepted"', false);
    }
}
