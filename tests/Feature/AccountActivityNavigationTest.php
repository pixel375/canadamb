<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountActivityNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_account_shortcuts_keep_core_actions_without_redundant_descriptions(): void
    {
        $member = User::factory()->create();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->actingAs($member)->get($host.'/account/profile')->assertOk()
                ->assertSee('class="account-shortcut-grid"', false)
                ->assertSee('href="/account/listings"', false)
                ->assertSee('href="/account/messages"', false)
                ->assertSee('href="/account/saved-jobs"', false)
                ->assertSee('href="/account/notifications"', false)
                ->assertSee('href="/account/settings"', false)
                ->assertDontSee('Manage your Marketplace posts')
                ->assertDontSee('Items you bookmarked');
        }
    }

    public function test_notifications_hub_requires_login_and_shows_empty_state_for_member(): void
    {
        $this->get('https://canadamb.ca/account/notifications')->assertRedirect();
        $this->getJson('https://canadamb.ca/account/activity-counts')->assertUnauthorized();
        $member = User::factory()->create();
        $this->actingAs($member)->get('https://canadamb.ca/account/notifications')
            ->assertOk()->assertSee('No notifications yet.')
            ->assertDontSee('activity-overview', false)
            ->assertSee('href="/account/messages"', false);
        $this->get('https://brandonmb.ca/account/notifications')->assertOk();
        $this->getJson('https://canadamb.ca/account/activity-counts')->assertOk()->assertExactJson(['messages' => 0, 'notifications' => 0]);
    }

    public function test_notification_pagination_recovers_from_invalid_and_oversized_values(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $url = $host.'/account/notifications';
            foreach (['page=9223372036854775807' => 'page', 'page%5B%5D=2' => 'page', 'page=-1' => 'page',
                'updates=99999999' => 'updates', 'announcements=99999999' => 'announcements'] as $query => $field) {
                $this->get($url.'?'.$query)->assertRedirect('/account/notifications')->assertSessionHasErrors($field);
                $this->getJson($url.'?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
            }
            $this->get($url.'?page=2&view=unread')->assertOk();
            $this->get($url.'?updates=2&submission_view=unread')->assertOk();
        }
    }

    public function test_notifications_layout_reuses_only_the_current_member_and_portal_counts(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'furniture', 'title' => 'Count reuse fixture', 'description' => 'A local table.', 'condition' => 'good', 'price_cents' => 100]);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $message = $thread->messages()->create(['sender_id' => $buyer->id, 'body' => 'One unread message.']);
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                DB::flushQueryLog();
                $this->actingAs($seller)->get($host.'/account/notifications')->assertOk()
                    ->assertSee('aria-label="1 unread messages"', false);
                $queries = collect(DB::getQueryLog())->filter(function (array $query) {
                    $sql = strtolower(str_replace(['"', chr(96)], '', $query['query']));

                    return str_contains($sql, 'count(') && str_contains($sql, 'from messages as message');
                });
                $this->assertCount(1, $queries, 'Notification page must not recount the same private activity in its layout.');
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->actingAs($buyer)->get('https://canadamb.ca/account/notifications')->assertOk()
            ->assertDontSee('aria-label="1 unread messages"', false);
        $thread->forceFill(['seller_last_read_id' => $message->id])->save();
        $this->actingAs($seller)->get('https://brandonmb.ca/account/notifications')->assertOk()
            ->assertDontSee('aria-label="1 unread messages"', false);
        $this->getJson('https://canadamb.ca/account/activity-counts')->assertOk()->assertJsonPath('messages', 0);
    }

    public function test_only_message_participants_receive_unread_counts_and_read_markers_clear_them(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $stranger = User::factory()->create();
        $listing = Listing::create([
            'user_id' => $seller->id,
            'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'furniture',
            'title' => 'Small table',
            'description' => 'A table for sale in Brandon',
            'condition' => 'good',
            'price_cents' => 2500,
        ]);
        $conversation = Conversation::create([
            'listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id,
        ]);
        $conversation->messages()->create(['sender_id' => $buyer->id, 'body' => 'Is this table still available?']);

        $this->actingAs($seller)->get('https://canadamb.ca/')
            ->assertOk()->assertSee('aria-label="1 unread messages"', false);
        $this->get('https://brandonmb.ca/account/notifications')
            ->assertOk()->assertSee('aria-label="1 unread messages"', false)->assertSee('No notifications yet.');
        $this->getJson('https://brandonmb.ca/account/activity-counts')->assertOk()->assertJsonPath('messages', 1);
        $this->actingAs($stranger)->get('https://canadamb.ca/')
            ->assertOk()->assertDontSee('aria-label="1 unread messages"', false);
        $this->get('https://canadamb.ca/account/notifications')
            ->assertOk()->assertSee('No notifications yet.');
        $this->getJson('https://canadamb.ca/account/activity-counts')->assertOk()->assertExactJson(['messages' => 0, 'notifications' => 0]);

        $this->actingAs($seller)->get('https://canadamb.ca/account/messages/'.$conversation->id)->assertOk();
        $this->get('https://canadamb.ca/')->assertOk()->assertDontSee('aria-label="1 unread messages"', false);
        $this->actingAs($buyer)->get('https://brandonmb.ca/')->assertOk()->assertDontSee('aria-label="1 unread messages"', false);
    }

    public function test_chat_has_no_history_search_and_only_participants_can_open_it_and_inbox_role_is_scoped(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $stranger = User::factory()->create();
        $location = Location::where('slug', 'brandon')->sole()->id;
        $listing = Listing::create(['user_id' => $other->id, 'location_id' => $location, 'category' => 'furniture',
            'title' => 'Private search fixture', 'description' => 'A local listing.', 'condition' => 'good', 'price_cents' => 100]);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $member->id, 'seller_id' => $other->id]);
        $thread->messages()->create(['sender_id' => $other->id, 'body' => 'Delivery on Saturday']);
        $thread->messages()->create(['sender_id' => $member->id, 'body' => 'Saturday works for me']);
        $thread->messages()->create(['sender_id' => $other->id, 'body' => 'Bring a trailer']);
        $base = 'https://canadamb.ca/account/messages';
        $url = $base.'/'.$thread->id;
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->actingAs($member)->get($url)->assertOk()->assertSee('Delivery on Saturday')->assertSee('Bring a trailer')
            ->assertDontSee('Search this conversation')->assertDontSee('Jump to latest message')
            ->assertDontSee('class="site-footer"', false)->assertDontSee('class="chat-context-card"', false)
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post($url.'/search', ['q' => 'Saturday'])->assertNotFound();
        $this->get($base.'?role=sent')->assertOk()->assertSee('Private search fixture');
        $this->get($base.'?role=sent&q=Private&sort=oldest')->assertOk()
            ->assertSee('aria-label="Remove Search: Private filter"', false)
            ->assertSee('href="/account/messages?role=sent&amp;sort=oldest"', false)
            ->assertSee('href="/account/messages?q=Private&amp;sort=oldest"', false);
        $this->get($base.'?role=received')->assertOk()->assertDontSee('Private search fixture');
        $this->actingAs($other)->get($base.'?role=received')->assertOk()->assertSee('Private search fixture');
        $listing->forceFill(['status' => 'active', 'published_at' => now(), 'expires_at' => now()->addDays(10)])->save();
        $this->get($url)->assertOk()->assertSee('class="chat-context-card"', false)
            ->assertSee('href="/marketplace/'.$listing->id.'"', false);
    }

    public function test_bulk_message_read_keeps_later_messages_and_other_members_unread(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $stranger = User::factory()->create();
        $listing = Listing::create(['user_id' => $other->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'furniture', 'title' => 'Bulk read fixture', 'description' => 'A table for sale.', 'condition' => 'good', 'price_cents' => 100]);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $member->id, 'seller_id' => $other->id]);
        $unrelated = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $stranger->id, 'seller_id' => $other->id]);
        $first = $thread->messages()->create(['sender_id' => $other->id, 'body' => 'First incoming message']);
        $unrelated->messages()->create(['sender_id' => $other->id, 'body' => 'Other member message']);
        $url = 'https://canadamb.ca/account/messages';
        $this->actingAs($member)->get($url)->assertOk()->assertSee('Mark all messages as read')->assertSee('name="cutoff" value="'.$first->id.'"', false);
        $later = $thread->messages()->create(['sender_id' => $other->id, 'body' => 'Later incoming message']);
        $this->post($url.'/read-all', ['cutoff' => $first->id])->assertSessionHasErrors('confirm_read');
        $this->post($url.'/read-all', ['cutoff' => $first->id, 'confirm_read' => '1', 'q' => '0', 'role' => 'sent'])->assertRedirect('/account/messages?view=unread&q=0&role=sent');
        $this->assertSame($first->id, $thread->fresh()->buyer_last_read_id);
        $this->assertSame(0, $unrelated->fresh()->buyer_last_read_id);
        $this->getJson('https://brandonmb.ca/account/activity-counts')->assertJsonPath('messages', 1);
        $this->post($url.'/read-all', ['cutoff' => $later->id, 'confirm_read' => '1'])->assertRedirect();
        $this->getJson('https://brandonmb.ca/account/activity-counts')->assertJsonPath('messages', 0);
        $this->assertDatabaseCount('messages', 3);
    }

    public function test_discussion_unread_counts_respect_site_visibility_and_read_actions(): void
    {
        $member = User::factory()->create();
        $author = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;

        $brandonId = $this->notification($member, $author, $brandon, 'Brandon neighbourhood news');
        $this->notification($member, $author, $winnipeg, 'Winnipeg neighbourhood news');
        $this->notification($member, $author, $brandon, 'Unapproved reply hidden', false);

        $this->actingAs($member)->get('https://canadamb.ca/')
            ->assertOk()->assertSee('aria-label="2 unread notifications"', false);
        $this->get('https://brandonmb.ca/')
            ->assertOk()->assertSee('aria-label="1 unread notifications"', false);
        $this->getJson('https://canadamb.ca/account/activity-counts')->assertOk()->assertJsonPath('notifications', 2);
        $this->getJson('https://brandonmb.ca/account/activity-counts')->assertOk()->assertJsonPath('notifications', 1);
        $this->get('https://canadamb.ca/account/community-notifications?q=NEWS%20Brandon&period=7')->assertOk()->assertSee('Brandon neighbourhood news')->assertDontSee('Winnipeg neighbourhood news');
        $this->get('https://brandonmb.ca/account/community-notifications?q=Winnipeg')->assertOk()->assertSee('No notifications match these filters')->assertDontSee('Winnipeg neighbourhood news');
        $this->get('https://canadamb.ca/account/community-notifications?q=Unapproved')->assertOk()->assertDontSee('Unapproved reply hidden');
        $this->get('https://brandonmb.ca/account/notifications')
            ->assertOk()->assertSee('Brandon neighbourhood news')
            ->assertDontSee('Winnipeg neighbourhood news')
            ->assertDontSee('Unapproved reply hidden');

        $other = User::factory()->create();
        $this->actingAs($other)->post('https://canadamb.ca/account/community-notifications/'.$brandonId.'/read')
            ->assertNotFound();

        $this->actingAs($member)->post('https://canadamb.ca/account/community-notifications/'.$brandonId.'/read')
            ->assertRedirect('/account/notifications');
        $this->get('https://brandonmb.ca/')->assertOk()->assertDontSee('aria-label="1 unread notifications"', false);
        $this->get('https://canadamb.ca/')->assertOk()->assertSee('aria-label="1 unread notifications"', false);
    }

    public function test_discussion_bulk_read_preserves_new_notifications_and_other_portals(): void
    {
        $member = User::factory()->create();
        $author = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $first = $this->notification($member, $author, $brandon, 'First local notification');
        $other = $this->notification($member, $author, $winnipeg, 'Other portal notification');
        $url = 'https://brandonmb.ca/account/community-notifications';
        $this->actingAs($member)->get($url)->assertOk()->assertSee('name="cutoff" value="'.$first.'"', false);
        $later = $this->notification($member, $author, $brandon, 'Later local notification');
        $this->post($url.'/read-all', ['cutoff' => $first])->assertRedirect('/account/community-notifications');
        $this->assertNotNull(DB::table('community_notifications')->where('id', $first)->value('read_at'));
        $this->assertNull(DB::table('community_notifications')->where('id', $later)->value('read_at'));
        $this->assertNull(DB::table('community_notifications')->where('id', $other)->value('read_at'));
        $this->getJson('https://brandonmb.ca/account/activity-counts')->assertJsonPath('notifications', 1);
    }

    public function test_selected_notification_changes_are_atomic_owned_and_portal_scoped(): void
    {
        $member = User::factory()->create();
        $author = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $first = $this->notification($member, $author, $brandon, 'Local first fixture');
        $second = $this->notification($member, $author, $brandon, 'Local second fixture');
        $remote = $this->notification($member, $author, $winnipeg, 'Remote fixture');
        $foreign = $this->notification($author, $member, $brandon, 'Foreign fixture');
        $hidden = $this->notification($member, $author, $brandon, 'Hidden fixture', false);
        $url = 'https://brandonmb.ca/account/community-notifications';
        $this->actingAs($member)->get($url)->assertOk()->assertSee('Manage selected notifications');
        foreach ([$remote, $foreign, $hidden] as $id) {
            $this->post($url.'/selected', ['notifications' => [$first, $id], 'action' => 'read'])->assertNotFound();
            $this->assertNull(DB::table('community_notifications')->where('id', $first)->value('read_at'));
        }
        $this->post($url.'/selected', ['notifications' => [$first, $second], 'action' => 'read'])->assertRedirect();
        $this->get($url.'?view=read')->assertOk()->assertSee('Local first fixture')->assertSee('Local second fixture')->assertDontSee('Remote fixture');
        $this->post($url.'/selected', ['notifications' => [$first], 'action' => 'unread'])->assertRedirect();
        $this->get($url.'?view=unread')->assertOk()->assertSee('Local first fixture')->assertDontSee('Local second fixture');
        $this->getJson('https://brandonmb.ca/account/activity-counts')->assertJsonPath('notifications', 1);
        $this->assertNull(DB::table('community_notifications')->where('id', $remote)->value('read_at'));
    }

    public function test_discussion_notification_actions_preserve_and_clamp_filtered_page(): void
    {
        $member = User::factory()->create();
        $author = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $ids = [];
        for ($i = 1; $i <= 22; $i++) {
            $ids[] = $this->notification($member, $author, $brandon, 'Page fixture '.$i);
        }
        $this->notification($member, $author, $brandon, 'Unmatched topic');
        $url = 'https://brandonmb.ca/account/community-notifications';
        $page = $this->actingAs($member)->get($url.'?view=unread&q=fixture&page=2')->assertOk();
        $this->assertCount(2, $page->viewData('notifications')->items());
        $this->post($url.'/'.$ids[0].'/read', ['return_to' => 'unread', 'q' => 'fixture', 'page' => 2])
            ->assertRedirect('/account/community-notifications?view=unread&q=fixture&page=2');
        $this->post($url.'/selected', ['notifications' => [$ids[1]], 'action' => 'read', 'view' => 'unread', 'q' => 'fixture', 'page' => 2])
            ->assertRedirect('/account/community-notifications?view=unread&q=fixture');
        $page = $this->get($url.'?view=unread&q=fixture')->assertOk();
        $this->assertCount(20, $page->viewData('notifications')->items());
    }

    public function test_unified_mark_page_read_clamps_the_filtered_unread_page(): void
    {
        $member = User::factory()->create();
        $author = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $first = $this->notification($member, $author, $brandon, 'Oldest reply');
        for ($i = 1; $i <= 15; $i++) {
            $this->notification($member, $author, $brandon, 'Newer reply '.$i);
        }
        $url = 'https://brandonmb.ca/account/notifications';
        $this->actingAs($member)->get($url.'?view=unread&source=reply&page=2')->assertOk()->assertSee('Oldest reply')->assertSee('Mark page read (1)');
        $this->post($url.'/read-selected', ['view' => 'unread', 'source' => 'reply', 'page' => 2, 'notices' => ['reply:'.$first]])
            ->assertRedirect('/account/notifications?view=unread&source=reply');
        $this->get($url.'?view=unread&source=reply')->assertViewHas('feed', fn ($feed) => $feed->total() === 15);
    }

    private function notification(User $member, User $author, int $location, string $title, bool $approved = true): int
    {
        $thread = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => $location, 'title' => $title,
            'body' => 'Local community discussion details', 'category' => 'general',
        ]);
        $thread->status = 'approved';
        $thread->save();
        $reply = $thread->replies()->create(['author_id' => $author->id, 'body' => 'A new neighbourhood update is available.']);
        if ($approved) {
            $reply->status = 'approved';
            $reply->save();
        }

        return DB::table('community_notifications')->insertGetId([
            'user_id' => $member->id, 'reply_id' => $reply->id, 'created_at' => now(),
        ]);
    }
}
