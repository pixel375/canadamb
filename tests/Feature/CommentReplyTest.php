<?php

namespace Tests\Feature;

use App\Models\CommunityReply;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use App\Support\Audit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommentReplyTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_comment_replies_preserve_scope_moderation_and_direct_notification_privacy(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = $this->thread($author, 'brandon');
        $other = $this->thread($author, 'winnipeg');
        $parent = $thread->replies()->create(['author_id' => $author->id, 'body' => 'Original visible comment fixture.']);
        $parent->forceFill(['status' => 'approved'])->save();
        $hidden = $thread->replies()->create(['author_id' => $author->id, 'body' => 'Hidden parent fixture.']);
        $foreign = $other->replies()->create(['author_id' => $author->id, 'body' => 'Other thread fixture.']);
        $foreign->forceFill(['status' => 'approved'])->save();
        $url = 'https://canadamb.ca/community/'.$thread->id;
        $local = 'https://brandonmb.ca/community/'.$thread->id;
        $data = ['body' => 'A direct comment reply.', 'parent_reply_id' => $parent->id];
        $this->actingAs($member)->get($url)->assertOk()->assertDontSee('Reply to comment');
        $this->post($url.'/replies', $data)->assertNotFound();
        config(['network.reply_links' => true, 'network.notification_preferences' => true]);
        $this->get($url.'?reply_to='.$parent->id)->assertOk()->assertSee('Replying to '.$author->name)
            ->assertSee('name="parent_reply_id" value="'.$parent->id.'"', false)->assertSee('Cancel comment reply');
        $this->get($url.'?reply_to='.$hidden->id)->assertNotFound();
        $this->get($url.'?reply_to='.$foreign->id)->assertNotFound();
        foreach ([$hidden, $foreign] as $target) {
            $this->post($url.'/replies', ['parent_reply_id' => $target->id, 'body' => ''])->assertNotFound();
        }
        $this->post($local.'/replies', $data)->assertRedirect()->assertSessionHasNoErrors();
        $child = CommunityReply::where('body', $data['body'])->sole();
        $this->assertDatabaseHas('community_reply_links', ['reply_id' => $child->id, 'parent_reply_id' => $parent->id]);
        $this->get($url)->assertOk()->assertDontSee($child->body);
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $author->id, 'reply_id' => $child->id]);
        DB::table('community_thread_follows')->insert(['thread_id' => $thread->id, 'user_id' => $author->id]);
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/replies/'.$child->id, ['action' => 'approve', 'version' => $child->contentVersion()])->assertRedirect();
        $this->assertSame(1, DB::table('community_notifications')->where(['user_id' => $author->id, 'reply_id' => $child->id])->count());
        foreach ([$url, $local] as $portal) {
            $this->get($portal)->assertOk()->assertSee($child->body)->assertSee('Replying to '.$author->name)
                ->assertSee('href="/community/'.$thread->id.'/replies/'.$parent->id.'"', false);
        }
        $this->actingAs($author)->get('https://canadamb.ca/account/community-notifications')->assertOk()
            ->assertSee('replied to your comment.');
        $this->post($url.'/replies', ['body' => 'Reply to my own comment.', 'parent_reply_id' => $parent->id])->assertRedirect()->assertSessionHasNoErrors();
        $own = CommunityReply::where('body', 'Reply to my own comment.')->sole();
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/replies/'.$own->id, ['action' => 'approve', 'version' => $own->contentVersion()])->assertRedirect();
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $author->id, 'reply_id' => $own->id]);
        $this->post('https://canadamb.ca/admin/community/replies/'.$parent->id, ['action' => 'reject', 'reason' => 'Parent removed after review.', 'version' => $parent->fresh()->contentVersion()])->assertRedirect();
        $this->get($url)->assertOk()->assertSee($child->body)->assertSee('Comment removed')->assertDontSee($parent->body)->assertDontSee('Replying to '.$author->name);
        $this->get($url.'/replies/'.$parent->id)->assertNotFound();
        $this->actingAs($author)->get('https://canadamb.ca/account/community-notifications')->assertOk()->assertDontSee('replied to your comment.');

        config(['network.content_reports' => true]);
        $removedAuthor = User::factory()->withLaunchTerms()->create(['name' => 'Delia North']);
        $removed = $thread->replies()->create(['author_id' => $removedAuthor->id, 'body' => 'Private removed parent fixture.']);
        $removed->forceFill(['status' => 'approved'])->save();
        $surviving = $thread->replies()->create(['author_id' => $member->id, 'body' => 'Visible reply after owner removal.']);
        $surviving->forceFill(['status' => 'approved'])->save();
        DB::table('community_reply_links')->insert(['reply_id' => $surviving->id, 'parent_reply_id' => $removed->id]);
        $report = '/account/report/reply/'.$removed->id;
        $this->actingAs($member)->get('https://canadamb.ca'.$report)->assertOk();
        $this->actingAs($removedAuthor)->post('https://brandonmb.ca/account/replies/'.$removed->id.'/withdraw', [
            'version' => $removed->contentVersion(), 'from' => 'discussion',
        ])->assertRedirect('/community/'.$thread->id.'#discussion-replies');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $portal = $host.'/community/'.$thread->id;
            $this->actingAs($member)->get($portal)->assertOk()->assertSeeInOrder([
                'id="reply-'.$removed->id.'"', 'discussion-reply-avatar', 'Delia North',
                'datetime="'.$removed->created_at->toIso8601String().'"', '<em>Comment removed.</em>',
                'id="reply-'.$surviving->id.'"', 'Replying to Delia North', '<em>Comment removed.</em>', $surviving->body,
            ], false)->assertDontSee($removed->body)
                ->assertDontSee('data-reply-to="'.$removed->id.'"', false)
                ->assertDontSee($report, false);
            $this->get($portal.'?reply_to='.$removed->id)->assertNotFound();
            $this->post($portal.'/replies', ['parent_reply_id' => $removed->id, 'body' => 'Reply to a removed comment.'])->assertNotFound();
            $this->get($host.$report)->assertNotFound();
            $this->post($host.$report, ['reason' => 'spam'])->assertNotFound();
        }

        $removedAuthor->delete();
        $this->assertNull($removed->fresh()->author_id);
        foreach ([$url, $local] as $portal) {
            $this->get($portal)->assertOk()->assertSeeInOrder([
                'id="reply-'.$removed->id.'"', 'Former member', '<em>Comment removed.</em>',
                'id="reply-'.$surviving->id.'"', 'Replying to Former member', '<em>Comment removed.</em>', $surviving->body,
            ], false)->assertDontSee('Delia North')->assertDontSee($removed->body)
                ->assertDontSee('href="/users/'.$removedAuthor->id.'"', false)
                ->assertDontSee('src="/users/'.$removedAuthor->id.'/avatar"', false);
        }
    }

    public function test_legacy_author_withdrawals_preserve_only_proven_public_comment_tombstones(): void
    {
        config(['network.reply_links' => true]);
        $threadAuthor = User::factory()->create();
        $owner = User::factory()->create(['name' => 'Legacy Manitoba Author']);
        $hiddenAuthor = User::factory()->create(['name' => 'Never Public Author']);
        $formerAuthor = User::factory()->create(['name' => 'Anonymized Legacy Author']);
        $thread = $this->thread($threadAuthor, 'brandon');

        $legacy = $thread->replies()->create(['author_id' => $owner->id, 'body' => 'Formerly published reply text.']);
        $legacy->forceFill(['status' => 'withdrawn'])->save();
        Audit::record('community.reply.auto-approved', null, context: ['reply' => $legacy->id]);
        Audit::record('community.reply.withdrawn', $owner->id, context: ['reply' => $legacy->id]);

        $parent = $thread->replies()->create(['author_id' => $owner->id, 'body' => 'Formerly visible parent text.']);
        $parent->forceFill(['status' => 'withdrawn'])->save();
        $child = $thread->replies()->create(['author_id' => $threadAuthor->id, 'body' => 'Still published child reply.']);
        $child->forceFill(['status' => 'approved'])->save();
        DB::table('community_reply_links')->insert(['reply_id' => $child->id, 'parent_reply_id' => $parent->id]);
        Audit::record('community.reply.withdrawn', $owner->id, context: ['reply' => $parent->id]);

        $hidden = $thread->replies()->create(['author_id' => $hiddenAuthor->id, 'body' => 'Never published reply text.']);
        $hidden->forceFill(['status' => 'withdrawn'])->save();
        Audit::record('community.reply.withdrawn', $hiddenAuthor->id, context: ['reply' => $hidden->id]);
        Audit::record('community.reply.approve', null, context: ['reply' => $hidden->id]);

        $former = $thread->replies()->create(['author_id' => $formerAuthor->id, 'body' => 'Anonymized formerly visible text.']);
        $former->forceFill(['status' => 'withdrawn'])->save();
        Audit::record('community.reply.auto-approved', null, context: ['reply' => $former->id]);
        Audit::record('community.reply.withdrawn', $formerAuthor->id, context: ['reply' => $former->id]);
        $formerAuthor->delete();

        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $url = $host.'/community/'.$thread->id;
            $this->get($url)->assertOk()->assertSeeInOrder([
                'id="reply-'.$legacy->id.'"', 'discussion-reply-avatar', $owner->name,
                'datetime="'.$legacy->created_at->toIso8601String().'"', '<em>Comment removed.</em>',
                'id="reply-'.$parent->id.'"', $owner->name, '<em>Comment removed.</em>',
                'id="reply-'.$child->id.'"', '<em>Comment removed.</em>', $child->body,
                'id="reply-'.$former->id.'"', 'Former member', '<em>Comment removed.</em>',
            ], false)
                ->assertDontSee('id="reply-'.$hidden->id.'"', false)
                ->assertDontSee($hiddenAuthor->name)->assertDontSee($formerAuthor->name)
                ->assertDontSee($legacy->body)->assertDontSee($parent->body)->assertDontSee($hidden->body)->assertDontSee($former->body)
                ->assertDontSee('data-reply-to="'.$legacy->id.'"', false);
            $this->get($url.'/replies/'.$legacy->id)->assertRedirect($url.'#reply-'.$legacy->id);
            $this->get($url.'/replies/'.$hidden->id)->assertNotFound();
        }
    }

    public function test_unfollowed_parent_author_is_notified_only_when_preferences_allow_it(): void
    {
        config(['network.reply_links' => true, 'network.notification_preferences' => true]);
        $author = User::factory()->withLaunchTerms()->create();
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = $this->thread($author, 'brandon');
        $parent = $thread->replies()->create(['author_id' => $author->id, 'body' => 'A parent without a follow.']);
        $parent->forceFill(['status' => 'approved'])->save();
        $url = 'https://canadamb.ca/community/'.$thread->id.'/replies';
        $this->actingAs($member)->post($url, ['body' => 'Notify this member directly.', 'parent_reply_id' => $parent->id])->assertRedirect();
        $reply = CommunityReply::where('body', 'Notify this member directly.')->sole();
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/replies/'.$reply->id, ['action' => 'approve', 'version' => $reply->contentVersion()])->assertRedirect();
        $this->assertDatabaseHas('community_notifications', ['user_id' => $author->id, 'reply_id' => $reply->id]);
        DB::table('notification_preferences')->insert(['user_id' => $author->id, 'discussion_replies' => false, 'job_summary' => true, 'updated_at' => now()]);
        $this->actingAs($member)->post($url, ['body' => 'Respect paused notifications.', 'parent_reply_id' => $parent->id])->assertRedirect();
        $paused = CommunityReply::where('body', 'Respect paused notifications.')->sole();
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/replies/'.$paused->id, ['action' => 'approve', 'version' => $paused->contentVersion()])->assertRedirect();
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $author->id, 'reply_id' => $paused->id]);
    }

    public function test_invalid_comment_reply_recovers_parent_page_and_browsing_scope(): void
    {
        config(['network.reply_links' => true]);
        $author = User::factory()->withLaunchTerms()->create();
        $member = User::factory()->withLaunchTerms()->create();
        $thread = $this->thread($author, 'brandon');
        for ($i = 1; $i <= 26; $i++) {
            $parent = $thread->replies()->create(['author_id' => $author->id, 'body' => 'Visible comment '.$i]);
            $parent->forceFill(['status' => 'approved'])->save();
        }
        $url = 'https://canadamb.ca/community/'.$thread->id;
        $target = '/community/'.$thread->id;
        $data = ['parent_reply_id' => $parent->id, 'reply_page' => 2, 'body' => 'abc'];
        $this->actingAs($member)->post($url.'/replies?browse=winnipeg', $data)
            ->assertRedirect($target.'?page=2&reply_to='.$parent->id.'&browse=winnipeg#reply-composer')
            ->assertSessionHasErrors('body')->assertSessionHasInput('body', 'abc');
        $this->get($url.'?page=2&reply_to='.$parent->id.'&browse=winnipeg')->assertOk()
            ->assertSee('name="parent_reply_id" value="'.$parent->id.'"', false)
            ->assertSee('name="reply_page" value="2"', false);
        $this->post($url.'/replies?browse=winnipeg', array_replace($data, ['body' => 'Corrected reply for moderation.']))
            ->assertRedirect($target.'?page=2&browse=winnipeg#discussion-replies')->assertSessionHasNoErrors();
        $reply = CommunityReply::where('body', 'Corrected reply for moderation.')->sole();
        $this->assertSame('pending', $reply->status);
        $this->assertDatabaseHas('community_reply_links', ['reply_id' => $reply->id, 'parent_reply_id' => $parent->id]);
    }

    public function test_duplicate_comment_replies_are_scoped_to_their_parent_and_author(): void
    {
        config(['network.reply_links' => true]);
        $author = User::factory()->withLaunchTerms()->create();
        $member = User::factory()->withLaunchTerms()->create();
        $thread = $this->thread($author, 'brandon');
        $parents = collect(['First visible parent', 'Second visible parent'])->map(function ($body) use ($thread, $author) {
            $reply = $thread->replies()->create(['body' => $body, 'author_id' => $author->id]);
            $reply->forceFill(['status' => 'approved'])->save();

            return $reply;
        });
        $main = 'https://canadamb.ca/community/'.$thread->id.'/replies';
        $local = 'https://brandonmb.ca/community/'.$thread->id.'/replies';
        $data = ['body' => 'Thanks for sharing!', 'parent_reply_id' => $parents[0]->id];
        $this->actingAs($member)->post($local, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($main.'?browse=winnipeg', $data)->assertRedirect('/community/'.$thread->id.'?reply_to='.$parents[0]->id.'&browse=winnipeg#reply-composer')
            ->assertSessionHasErrors('body');
        $this->post($main, array_replace($data, ['parent_reply_id' => $parents[1]->id]))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($main, ['body' => $data['body']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3, $thread->replies()->where('author_id', $member->id)->count());
        $this->actingAs($author)->post($main, $data)->assertRedirect()->assertSessionHasNoErrors();
    }

    private function thread(User $author, string $location): CommunityThread
    {
        $thread = CommunityThread::create(['author_id' => $author->id, 'location_id' => Location::where('slug', $location)->sole()->id,
            'title' => 'Comment fixture '.$location, 'category' => 'general', 'body' => 'A community discussion for comment reply testing.']);
        $thread->forceFill(['status' => 'approved'])->save();

        return $thread;
    }
}
