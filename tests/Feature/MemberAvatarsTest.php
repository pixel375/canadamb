<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\MemberAvatars;
use App\Support\MemberProfiles;
use App\Support\NetworkSettings;
use App\Support\PropertyMediaInventory;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberAvatarsTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-profile-migrations'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-avatar-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('member_avatars')->delete();
            DB::table('member_profile_preferences')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-avatar-migrations'])->assertSuccessful();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-profile-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_new_photo_and_biography_require_independent_review_when_configured(): void
    {
        Storage::fake('local');
        config(['network.member_profiles' => true, 'network.member_avatars' => true]);
        $member = User::factory()->create();
        $reviewer = User::factory()->create(['role' => 'super_admin']);
        $settings = app(NetworkSettings::class);
        $settings->savePublished($reviewer->id, function (array $values) {
            $values['publication_policy']['member_avatars'] = 'manual';
            $values['publication_policy']['member_profiles'] = 'manual';

            return $values;
        });
        $this->actingAs($member)->post('https://brandonmb.ca/account/settings/avatar', [
            'avatar_version' => MemberAvatars::version(null), 'photo' => UploadedFile::fake()->image('pending.jpg'),
        ])->assertSessionHas('status', 'Profile picture submitted for review.');
        $this->post('https://canadamb.ca/account/settings/public-profile', [
            'profile_version' => MemberProfiles::version(MemberProfiles::preferences($member->id)),
            'biography' => 'An initially private biography.', 'hide_all' => true,
        ])->assertSessionHas('status', 'Biography submitted for review.');
        $records = DB::table('profile_publication_reviews')->pluck('id', 'kind');
        $route = 'https://canadamb.ca/admin/publication-policy/profiles/';
        $this->get('https://canadamb.ca/users/'.$member->id.'/avatar')->assertNotFound();
        $this->get($route.$records['avatar'].'/photo')->assertForbidden();
        $this->assertTrue(MemberProfiles::preferences($member->id)['hide_all']);
        $this->assertNull(MemberProfiles::preferences($member->id)['biography']);
        $this->actingAs($reviewer)->get($route.$records['avatar'].'/photo')->assertOk();
        foreach ($records as $id) {
            $this->post($route.$id, ['decision' => 'approved'])->assertRedirect('/admin/publication-policy#profile-reviews');
        }
        $this->assertDatabaseCount('profile_publication_reviews', 0);
        $this->assertSame('An initially private biography.', MemberProfiles::preferences($member->id)['biography']);
        $this->get('https://brandonmb.ca/users/'.$member->id.'/avatar')->assertOk();
    }

    public function test_inbox_and_conversation_render_the_other_members_picture_on_both_portals(): void
    {
        Storage::fake('local');
        config(['network.member_profiles' => true, 'network.member_avatars' => true]);
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $this->actingAs($seller)->post('https://canadamb.ca/account/settings/avatar', [
            'avatar_version' => MemberAvatars::version(null), 'photo' => UploadedFile::fake()->image('test.png', 640, 320),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Avatar fixture', 'description' => 'A listing for the conversation.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100]);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $thread->messages()->create(['sender_id' => $seller->id, 'body' => 'Hello']);
        $avatar = 'src="/users/'.$seller->id.'/avatar"';
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->actingAs($buyer)->get($host.'/account/messages')->assertOk()->assertSee($avatar, false)
                ->assertSee('data-member-avatar-image', false);
            $this->get($host.'/account/messages/'.$thread->id)->assertOk()->assertSee($avatar, false);
            $this->get($host.'/users/'.$seller->id.'/avatar')->assertOk()->assertHeader('Content-Type', 'image/webp');
            $this->actingAs($seller)->get($host.'/account/messages')->assertOk()->assertDontSee($avatar, false);
            $this->get($host.'/account/messages/'.$thread->id)->assertOk()->assertDontSee($avatar, false);
        }
    }

    public function test_profile_picture_replacement_removal_and_cross_host_read(): void
    {
        Storage::fake('local');
        $member = User::factory()->create();
        $url = 'https://canadamb.ca/account/settings/avatar';
        $public = '/users/'.$member->id.'/avatar';
        $initial = MemberAvatars::version(null);
        $this->actingAs($member)->post($url, ['avatar_version' => $initial, 'photo' => UploadedFile::fake()->image('test.png')])->assertNotFound();
        config(['network.member_profiles' => true, 'network.member_avatars' => true]);
        $this->post($url, ['avatar_version' => $initial, 'photo' => UploadedFile::fake()->image('test.png', 640, 320)])->assertRedirect()->assertSessionHasNoErrors();
        $first = MemberAvatars::record($member->id);
        $this->assertNotNull($first);
        $this->get('https://brandonmb.ca'.$public)->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('https://brandonmb.ca/users/'.$member->id)->assertOk()->assertSee('src="'.$public.'"', false);
        $this->postJson($url, ['avatar_version' => $initial, 'photo' => UploadedFile::fake()->image('stale.png')])->assertStatus(409);
        $this->assertCount(2, Storage::disk('local')->allFiles('member-avatars'));
        $this->post($url, ['avatar_version' => MemberAvatars::version($first), 'photo' => UploadedFile::fake()->image('replacement.png')])->assertRedirect()->assertSessionHasNoErrors();
        $second = MemberAvatars::record($member->id);
        Storage::disk('local')->assertMissing([$first->image_path, $first->thumbnail_path]);
        $scan = app(PropertyMediaInventory::class)->inspect(20)['member_avatars'];
        $this->assertSame(1, $scan['rows_examined']);
        $this->assertSame(0, $scan['missing_files']);
        Storage::disk('local')->put($second->thumbnail_path, 'tampered');
        $this->get('https://brandonmb.ca'.$public)->assertNotFound();
        $this->actingAs(User::factory()->create())->post($url.'/remove', ['avatar_version' => MemberAvatars::version($second)])->assertStatus(409);
        $this->actingAs($member)->post($url.'/remove', ['avatar_version' => MemberAvatars::version($second)])->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing([$second->image_path, $second->thumbnail_path]);
        $this->get('https://canadamb.ca'.$public)->assertNotFound();
        $this->assertSame(0, app(PropertyMediaInventory::class)->inspect(20)['member_avatars']['rows_examined']);
    }
}
