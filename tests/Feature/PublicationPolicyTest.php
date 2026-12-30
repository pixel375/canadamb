<?php

namespace Tests\Feature;

use App\Models\CommunityReply;
use App\Models\CommunityThread;
use App\Models\Listing;
use App\Models\Site;
use App\Models\User;
use App\Support\NetworkSettings;
use App\Support\PublicationPolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicationPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public static function policyActions(): iterable
    {
        foreach (PublicationPolicy::DEFAULTS as $type => $defaults) {
            foreach (array_keys(PublicationPolicy::ACTIONS) as $index => $action) {
                if ($defaults[$index] !== null) {
                    yield "$type $action" => [$type, $action];
                }
            }
        }
    }

    #[DataProvider('policyActions')]
    public function test_each_action_uses_its_own_policy_and_respects_eligibility_and_local_review(string $type, string $action): void
    {
        $site = Site::where('code', 'brandon')->sole();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $member = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $key = PublicationPolicy::key($type, $action);
        $settings = app(NetworkSettings::class);
        foreach (['manual' => false, 'verified' => true] as $mode => $allowed) {
            $settings->savePublished($admin->id, function (array $current) use ($type, $action, $key, $mode) {
                $current['publication_policy'][$type] = $mode === 'manual' ? 'verified' : 'manual';
                $current['publication_policy'][$key] = $mode;

                return $current;
            });
            request()->attributes->remove('published_network_settings');
            $this->assertSame($allowed, PublicationPolicy::allows($type, $member, $site->location_id, $action));
            $this->assertFalse(PublicationPolicy::allows($type, $unverified, $site->location_id, $action));
            if ($action !== 'create') {
                $this->assertSame(! $allowed, PublicationPolicy::allows($type, $member, $site->location_id));
            }
        }
        $site->update(['overrides' => ['manual_publication' => [$key => true]]]);
        $this->assertFalse(PublicationPolicy::allows($type, $member, $site->location_id, $action));
        $this->assertTrue(PublicationPolicy::allows($type, $member, null, $action));
    }

    public function test_property_policy_defaults_to_verified_and_supports_manual_overrides(): void
    {
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $member = User::factory()->withLaunchTerms()->create();
        $unverified = User::factory()->withLaunchTerms()->unverified()->create();
        $settings = app(NetworkSettings::class);
        $site = Site::where('code', 'brandon')->sole();
        $this->assertSame('verified', PublicationPolicy::mode([], 'properties'));
        $this->assertTrue(PublicationPolicy::allows('properties', $member, $site->location_id));
        $this->assertFalse(PublicationPolicy::allows('properties', $unverified, $site->location_id));
        $this->assertFalse(config('network.real_estate_public_listings'));
        $this->assertFalse(config('network.property_publication_lifecycle'));
        $url = 'https://canadamb.ca/admin/publication-policy';
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Real Estate');
        $this->post($url, ['configuration_version' => NetworkSettings::stateVersion($settings->state()), 'confirm_policy' => 1,
            'policy' => ['listings' => 'manual', 'discussions' => 'manual', 'replies' => 'manual', 'properties' => 'manual']])->assertRedirect()->assertSessionHasNoErrors();
        $state = $settings->state();
        $this->assertNull($state->draft_id);
        $this->assertSame('manual', PublicationPolicy::mode($settings->revision($state->published_id), 'properties'));
        request()->attributes->remove('published_network_settings');
        $this->assertFalse(PublicationPolicy::allows('properties', $member, $site->location_id));
        $settings->saveDraft($admin->id, function (array $current) {
            $current['publication_policy']['properties'] = 'verified';

            return $current;
        });
        $settings->publish($admin->id);
        request()->attributes->remove('published_network_settings');
        $this->assertTrue(PublicationPolicy::allows('properties', $member, $site->location_id));
        $this->post('https://canadamb.ca/admin/communities/'.$site->id.'/publication-policy', [
            'version' => $site->configurationVersion(), 'confirm_policy' => 1,
            'manual' => ['listings' => 0, 'discussions' => 0, 'replies' => 0, 'properties' => 1],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse(PublicationPolicy::allows('properties', $member, $site->location_id));
        $this->assertTrue(PublicationPolicy::allows('properties', $member, null));
    }

    public function test_explicit_published_policy_applies_only_to_eligible_new_content(): void
    {
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $member = User::factory()->withLaunchTerms()->create(['created_at' => now()->subDays(8)]);
        $fresh = User::factory()->withLaunchTerms()->create();
        $settings = app(NetworkSettings::class);
        $url = 'https://canadamb.ca/admin/publication-policy';
        $data = ['configuration_version' => NetworkSettings::stateVersion($settings->state()), 'confirm_policy' => '1',
            'policy' => ['listings' => 'established', 'discussions' => 'verified', 'replies' => 'verified']];
        $this->actingAs($member)->post($url, $data)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Manual approval');
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('established', $settings->revision($settings->state()->published_id)['publication_policy']['listings']);
        $listing = ['title' => 'Policy test desk', 'description' => 'A useful wooden desk.', 'price' => 25, 'category' => 'furniture', 'condition' => 'good'];
        $this->actingAs($fresh)->post('https://brandonmb.ca/marketplace', $listing)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('pending', Listing::sole()->status);
        $this->actingAs($member)->post('https://brandonmb.ca/marketplace', array_replace($listing, ['title' => 'Established member desk']))->assertRedirect()->assertSessionHasNoErrors();
        $active = Listing::where('title', 'Established member desk')->sole();
        $this->assertSame('active', $active->status);
        $this->assertNotNull($active->expires_at);
        $active->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->post('https://brandonmb.ca/account/listings/'.$active->id.'/status', ['status' => 'pending', 'version' => $active->reviewVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $active->refresh();
        $this->assertSame('active', $active->status);
        $this->assertTrue($active->expires_at->isFuture());
        $this->post('https://brandonmb.ca/community', ['title' => 'Garden discussion', 'body' => 'A community gardening discussion.', 'category' => 'general'])->assertRedirect();
        $thread = CommunityThread::sole();
        $this->assertSame('approved', $thread->status);
        $this->post('https://brandonmb.ca/community/'.$thread->id.'/follow')->assertRedirect();
        $this->actingAs($fresh)->post('https://brandonmb.ca/community/'.$thread->id.'/replies', ['body' => 'I can help with planting.'])->assertRedirect();
        $this->assertSame('approved', CommunityReply::sole()->status);
        $this->assertDatabaseHas('community_notifications', ['user_id' => $member->id, 'reply_id' => CommunityReply::sole()->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'community.reply.auto-approved', 'actor_id' => null]);
        $reply = CommunityReply::sole();
        $editor = 'https://brandonmb.ca/account/replies/'.$reply->id;
        $this->get($editor.'/edit')->assertOk()->assertDontSee('approval before');
        $this->put($editor, ['body' => 'I can help with planting on Saturday.', 'version' => $reply->contentVersion()])
            ->assertRedirect('/account/replies')->assertSessionHas('status', 'Reply updated.');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/community/'.$thread->id)->assertOk()->assertSee('I can help with planting on Saturday.');
        }
        $this->actingAs($member)->put('https://brandonmb.ca/account/listings/'.$active->id, array_replace($listing, ['title' => 'Edited established desk', 'version' => $active->reviewVersion()]))->assertRedirect();
        $this->assertSame('pending', $active->fresh()->status);
        $this->actingAs($admin)->post($url, ['configuration_version' => NetworkSettings::stateVersion($settings->state()), 'confirm_policy' => '1',
            'policy' => ['listings' => 'manual', 'discussions' => 'manual', 'replies' => 'manual']])->assertRedirect();
        $this->actingAs($fresh)->post('https://brandonmb.ca/community/'.$thread->id.'/replies', ['body' => 'This later reply requires review.'])->assertRedirect();
        $this->assertDatabaseHas('community_replies', ['body' => 'This later reply requires review.', 'status' => 'pending']);
        $this->assertDatabaseHas('community_replies', ['body' => 'I can help with planting on Saturday.', 'status' => 'approved']);
    }

    public function test_community_restrictions_cannot_be_bypassed_by_the_provincial_portal_or_ordinary_site_edits(): void
    {
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $member = User::factory()->withLaunchTerms()->create();
        $operator = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $settings = app(NetworkSettings::class);
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, ['publication_policy' => [
            'listings' => 'verified', 'discussions' => 'verified', 'replies' => 'verified',
        ]]));
        $settings->publish($admin->id);
        $site = Site::where('code', 'brandon')->sole();
        $base = 'https://canadamb.ca/admin/communities/'.$site->id;
        $data = ['version' => $site->configurationVersion(), 'confirm_policy' => '1', 'manual' => ['listings' => '1', 'discussions' => '1', 'replies' => '1']];
        $this->actingAs($operator)->post($base.'/publication-policy', $data)->assertForbidden();
        $this->actingAs($admin)->get($base)->assertOk()->assertSee('Community moderation restrictions');
        $this->post($base.'/publication-policy', $data)->assertRedirect($base)->assertSessionHasNoErrors();
        $this->post($base.'/publication-policy', $data)->assertSessionHasErrors('version');
        $this->actingAs($operator)->put($base, [
            'version' => $site->fresh()->configurationVersion(), 'name' => $site->name, 'description' => $site->description,
            'accent_type' => 'solid', 'accent_colors' => '#228855', 'accent_thickness' => 4, 'accent_direction' => 90,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($site->fresh()->overrides['manual_publication']['listings']);
        $this->actingAs($member)->post('https://canadamb.ca/marketplace', [
            'title' => 'Restricted location desk', 'description' => 'A useful desk.', 'price' => 20,
            'category' => 'furniture', 'condition' => 'good', 'location_id' => $site->location_id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('pending', Listing::sole()->status);
        $this->post('https://brandonmb.ca/community', ['title' => 'Restricted city thread', 'body' => 'A local discussion for the community.', 'category' => 'general'])->assertRedirect();
        $thread = CommunityThread::sole();
        $this->assertSame('pending', $thread->status);
        $thread->forceFill(['status' => 'approved'])->save();
        $this->post('https://canadamb.ca/community/'.$thread->id.'/replies', ['body' => 'This local reply requires review.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('pending', CommunityReply::sole()->status);
        $this->post('https://canadamb.ca/community', ['title' => 'Province-wide topic', 'body' => 'This topic is for the whole province.', 'category' => 'general'])->assertRedirect();
        $this->assertDatabaseHas('community_threads', ['title' => 'Province-wide topic', 'status' => 'approved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'site.publication-policy', 'site_id' => $site->id]);
    }
}
