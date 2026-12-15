<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\MemberProfiles;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MemberProfilesTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-profile-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('member_profile_preferences')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-profile-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_visibility_is_shared_across_hosts_and_does_not_unpublish_content(): void
    {
        config(['network.member_profiles' => true]);
        $member = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        foreach ([[$brandon, 'Local public discussion', 'approved'], [$winnipeg, 'Remote public discussion', 'approved'], [$brandon, 'Private pending discussion', 'pending']] as [$location, $title, $status]) {
            $thread = CommunityThread::create(['author_id' => $member->id, 'location_id' => $location,
                'title' => $title, 'body' => 'Fixture discussion body.', 'category' => 'general']);
            $thread->forceFill(['status' => $status])->save();
        }
        $listing = Listing::create(['user_id' => $member->id, 'location_id' => $brandon, 'category' => 'other',
            'title' => 'Public profile listing', 'description' => 'Fixture listing.', 'price_cents' => 100, 'condition' => 'good', 'status' => 'active']);
        $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addDays(30)])->save();
        $path = '/users/'.$member->id;
        $this->get('https://canadamb.ca'.$path)->assertOk()->assertSee('Local public discussion')->assertSee('Remote public discussion')->assertDontSee('Private pending discussion')->assertSee('Public profile listing')->assertSee('aria-label="Visible profile sections"', false)->assertSee('href="#member-listings-heading"', false)->assertSee('href="#member-discussions-heading"', false);
        $this->get('https://brandonmb.ca'.$path)->assertOk()->assertSee('Local public discussion')->assertDontSee('Remote public discussion');
        $version = MemberProfiles::version(MemberProfiles::preferences($member->id));
        $url = 'https://brandonmb.ca/account/settings/public-profile';
        $this->actingAs($member)->post($url, ['profile_version' => $version, 'discussions' => 1, 'biography' => 'A Manitoba member.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($url, ['profile_version' => $version, 'marketplace' => 1])->assertStatus(409);
        $this->actingAs(User::factory()->create())->get('https://canadamb.ca'.$path)->assertOk()->assertSee('A Manitoba member.')->assertSee('Local public discussion')->assertDontSee('Public profile listing')->assertDontSee('Public Marketplace listings')->assertDontSee('href="#member-listings-heading"', false);
        $this->get('https://brandonmb.ca/marketplace/'.$listing->id)->assertOk()->assertSee('Public profile listing');
        $this->actingAs($member)->post($url, ['profile_version' => MemberProfiles::version(MemberProfiles::preferences($member->id)), 'hide_all' => 1, 'marketplace' => 1, 'discussions' => 1, 'biography' => 'A Manitoba member.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->create())->get('https://brandonmb.ca'.$path.'?q=Public')->assertOk()->assertDontSee('Local public discussion')->assertDontSee('Public profile listing')->assertDontSee('Public Marketplace listings');
        $member->forceFill(['email_verified_at' => null])->save();
        $this->get('https://canadamb.ca'.$path)->assertOk()->assertDontSee('A Manitoba member.');
        config(['network.member_profiles' => false]);
        $this->get('https://canadamb.ca'.$path)->assertOk()->assertDontSee('Public profile listing');
    }
}
