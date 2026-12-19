<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Listing;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\Audit;
use App\Support\PreviewAccounts;
use App\Support\PreviewContentReview;
use App\Support\PublicOpeningReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PreviewOpeningReviewTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_owner_content_review_uses_public_visibility_and_central_or_local_scope(): void
    {
        $this->withoutVite();
        config(['network.prelaunch' => false, 'network.public_registration_enabled' => false, 'network.real_estate_public_listings' => false]);
        $seller = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $listing = $this->listing($seller, $brandon, 'Brandon visible review fixture');
        $this->listing($seller, $winnipeg, 'Winnipeg visible review fixture');
        $this->listing($seller, $brandon, 'Hidden pending review fixture', 'pending');
        $expired = $this->listing($seller, $brandon, 'Hidden expired review fixture');
        $expired->forceFill(['expires_at' => now()->subDay()])->save();
        $url = 'https://canadamb.ca/admin/readiness/content';
        $this->actingAs(User::factory()->create(['role' => 'network_admin']))->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->get($url)->assertOk()->assertSee('Brandon visible review fixture')
            ->assertSee('Winnipeg visible review fixture')->assertDontSee('Hidden pending review fixture')->assertDontSee('Hidden expired review fixture');
        $this->get($url.'?portal=brandonmb.ca&type=marketplace')->assertOk()
            ->assertSee('Brandon visible review fixture')->assertDontSee('Winnipeg visible review fixture')
            ->assertSee('https://brandonmb.ca/marketplace/'.$listing->id)
            ->assertSee('listing_reference='.$listing->id);
        $this->get($url.'?portal=brandonmb.ca&type=marketplace&reference='.$expired->id)->assertOk()->assertDontSee('Hidden expired review fixture');
        $this->get('https://canadamb.ca/admin/moderation?status=active&listing_reference='.$listing->id)
            ->assertOk()->assertSee('Brandon visible review fixture')->assertDontSee('Winnipeg visible review fixture');
        $this->get($url.'?portal=unknown.example')->assertRedirect();
        $this->assertDatabaseCount('listings', 4);

        $site = Site::with('domain')->where('code', 'network')->sole();
        foreach (array_keys(PreviewContentReview::TYPES) as $type) {
            $records = app(PreviewContentReview::class)->records($site, $type, []);
            if ($type === 'property') {
                $this->assertNull($records);
            } else {
                $this->assertNotNull($records);
            }
        }
    }

    public function test_only_public_replies_to_public_threads_are_in_the_opening_review(): void
    {
        $seller = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        foreach ([[$brandon, 'approved', 'approved', 'Public Brandon reply'], [$brandon, 'approved', 'pending', 'Hidden pending reply'],
            [$brandon, 'pending', 'approved', 'Hidden thread reply'], [$winnipeg, 'approved', 'approved', 'Public Winnipeg reply']] as [$place, $threadStatus, $replyStatus, $body]) {
            $thread = CommunityThread::create(['author_id' => $seller->id, 'location_id' => $place->id, 'title' => 'Fixture thread',
                'body' => 'Fixture body', 'category' => 'general']);
            $thread->forceFill(['status' => $threadStatus])->save();
            $reply = $thread->replies()->create(['author_id' => $seller->id, 'body' => $body]);
            $reply->forceFill(['status' => $replyStatus])->save();
        }
        $site = Site::with('domain')->where('code', 'brandon')->sole();
        $records = app(PreviewContentReview::class)->records($site, 'replies', []);
        $this->assertSame(1, $records->total());
        $this->assertSame('Public Brandon reply', $records->items()[0]['label']);
        $this->assertStringStartsWith('https://brandonmb.ca/community/', $records->items()[0]['public_url']);
        $this->assertStringContainsString('kind=replies&reference=', $records->items()[0]['review_url']);
        $this->assertDatabaseCount('community_replies', 4);
    }

    public function test_manual_legacy_verification_is_a_launch_blocker_and_can_be_reset_only_by_the_owner(): void
    {
        $this->withoutVite();
        Notification::fake();
        config(['network.prelaunch' => true, 'network.prelaunch_password_hash' => null, 'network.prelaunch_ips' => ['192.0.2.10'],
            'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false, 'mail.default' => 'array']);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $owner = User::factory()->create(['role' => 'super_admin']);
        $legacy = User::factory()->unverified()->create(['name' => 'Manual legacy fixture']);
        $ordinary = User::factory()->create(['name' => 'Genuine private fixture']);
        Audit::record('identity.prelaunch.registered', $legacy->id);
        Audit::record('identity.private.registered', $ordinary->id);
        $this->actingAs($owner)->post('https://canadamb.ca/admin/test-accounts/'.$legacy->id.'/verify',
            ['version' => $legacy->testVerificationVersion()])->assertRedirect('/admin/test-accounts');
        $legacy->refresh();
        $this->assertTrue($legacy->hasVerifiedEmail());
        $this->assertSame([$legacy->id], PreviewAccounts::manualVerificationOutstanding()->pluck('id')->all());
        $report = app(PublicOpeningReadiness::class)->inspect('signup');
        $this->assertContains('No unresolved manually verified legacy preview accounts', $report['blockers']);
        $this->get('https://canadamb.ca/admin/test-accounts?status=manual')->assertOk()
            ->assertSee('Manual legacy fixture')->assertSee('Require real email verification')->assertDontSee('Genuine private fixture');
        $path = 'https://canadamb.ca/admin/test-accounts/'.$legacy->id.'/require-verification';
        $data = ['version' => PreviewAccounts::version($legacy), 'current_password' => 'password', 'confirm_reverification' => '1'];
        $this->actingAs(User::factory()->create(['role' => 'network_admin']))->postJson($path, $data)->assertForbidden();
        $this->actingAs($owner)->postJson($path, array_replace($data, ['current_password' => 'wrong']))->assertUnprocessable();
        $this->assertTrue($legacy->fresh()->hasVerifiedEmail());
        $this->actingAs($owner)->postJson($path, array_replace($data, ['version' => str_repeat('0', 64)]))->assertUnprocessable();
        $place = Location::where('slug', 'brandon')->sole();
        $listing = $this->listing($legacy, $place, 'Preserved preview listing');
        Password::broker()->createToken($legacy);
        $version = (int) $legacy->session_version;
        $this->post($path, $data)->assertRedirect('/admin/test-accounts?status=manual');
        $legacy->refresh();
        $this->assertFalse($legacy->hasVerifiedEmail());
        $this->assertSame($version + 1, $legacy->session_version);
        $this->assertDatabaseHas('listings', ['id' => $listing->id, 'status' => 'active']);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertTrue($ordinary->fresh()->hasVerifiedEmail());
        $this->assertFalse(PreviewAccounts::manualVerificationOutstanding()->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.preview.reverification-required', 'actor_id' => $owner->id]);
        // Once a genuine verification is completed the old manual record no
        // longer blocks opening. A later manual verification is flagged again.
        $legacy->markEmailAsVerified();
        $this->assertFalse(PreviewAccounts::manualVerificationOutstanding()->exists());
        Audit::record('identity.prelaunch.verified', $owner->id, context: ['user_id' => $legacy->id]);
        $this->assertTrue(PreviewAccounts::manualVerificationOutstanding()->whereKey($legacy->id)->exists());
        Notification::assertNothingSent();
    }

    private function listing(User $seller, Location $location, string $title, string $status = 'active'): Listing
    {
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => $location->id, 'category' => 'furniture',
            'title' => $title, 'description' => 'Opening review fixture', 'price_cents' => 1000, 'condition' => 'good', 'status' => $status]);
        $listing->forceFill(['expires_at' => now()->addDay()])->save();

        return $listing;
    }
}
