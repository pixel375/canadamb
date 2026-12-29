<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DiscussionEditingTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_reply_lifecycle_preserves_scope_and_requires_fresh_moderation(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $follower = User::factory()->withLaunchTerms()->create();
        $stranger = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = CommunityThread::create([
            'author_id' => $follower->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'general', 'title' => 'Reply lifecycle discussion', 'body' => 'A local community discussion.',
        ]);
        $thread->forceFill(['status' => 'approved'])->save();
        DB::table('community_thread_follows')->insert(['thread_id' => $thread->id, 'user_id' => $follower->id]);
        $reply = $thread->replies()->create(['author_id' => $owner->id, 'body' => 'Original reply text.']);
        $base = 'https://brandonmb.ca/account/replies/'.$reply->id;
        $public = 'https://brandonmb.ca/community/'.$thread->id;
        $review = 'https://canadamb.ca/admin/community/replies/'.$reply->id;
        $this->actingAs($admin)->post($review, ['action' => 'approve', 'version' => $reply->contentVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $version = $reply->fresh()->contentVersion();
        $this->assertDatabaseCount('community_notifications', 1);
        $this->actingAs($stranger)->get($base.'/edit')->assertNotFound();
        $this->put($base, ['body' => 'Unauthorized change.', 'version' => $version])->assertNotFound();
        $this->put($base)->assertNotFound();
        $this->post($base.'/withdraw')->assertNotFound();
        $this->actingAs($owner)->get($public)->assertSee('Edit my reply')->assertDontSee('Link to this reply');
        $this->get($base.'/edit?from=discussion&page=2')->assertOk()
            ->assertSee('href="/community/'.$thread->id.'?page=2#discussion-replies"', false);
        $this->put($base, ['body' => 'Original reply text.', 'version' => $version, 'from' => 'discussion', 'page' => 2])
            ->assertRedirect('/community/'.$thread->id.'?page=2#discussion-replies');
        $this->put($base, ['body' => 'Original reply text.', 'version' => $version, 'from' => 'https://example.test'])->assertSessionHasErrors('from');
        $context = ['q' => 'Original', 'thread' => (string) $thread->id, 'reference' => (string) $reply->id];
        $contextQuery = http_build_query(['return_filters' => $context], '', '&', PHP_QUERY_RFC3986);
        $workspace = '/account/replies?'.http_build_query($context, '', '&', PHP_QUERY_RFC3986);
        $this->get('https://brandonmb.ca'.$workspace)->assertOk()->assertSee('Reference #'.$reply->id)
            ->assertSee('href="'.e('/account/replies/'.$reply->id.'/edit?'.$contextQuery).'"', false);
        $this->get($base.'/edit?return_filters[sort]=replies')->assertRedirect('/account/replies/'.$reply->id.'/edit')
            ->assertSessionHasErrors('return_filters.sort');
        $this->get($base.'/edit?'.$contextQuery)->assertOk()->assertViewHas('returnFilters', $context)
            ->assertSee('href="'.e($workspace).'"', false)->assertSee('name="return_filters[reference]" value="'.$reply->id.'"', false);
        $this->put($base, ['body' => 'Unauthorized filter change.', 'version' => $version, 'return_filters' => ['sort' => 'replies']])
            ->assertSessionHasErrors('return_filters.sort');
        $this->assertSame('Original reply text.', $reply->fresh()->body);
        $this->put($base, ['body' => 'Original reply text.', 'version' => $version, 'return_filters' => $context + ['redirect' => 'https://example.test']])
            ->assertRedirect($workspace)->assertSessionHasNoErrors();
        $this->get($base.'/edit')->assertOk()->assertSee('Original reply text.')->assertSee('Delete comment?')
            ->assertSee('Changes need approval before they appear.');
        $this->put($base, ['body' => 'Original reply text.', 'version' => $version])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'No changes. Your reply status is unchanged.');
        $this->assertSame('approved', $reply->fresh()->status);
        $this->put($base, ['body' => 'Edited reply text.', 'version' => $version])->assertRedirect('/account/replies')->assertSessionHasNoErrors();
        $this->assertSame('pending', $reply->fresh()->status);
        $this->get($public)->assertOk()->assertDontSee('Edited reply text.')->assertDontSee('Original reply text.');
        $this->get('https://brandonmb.ca/account/replies?status=pending')->assertSee('Edited reply text.');
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                foreach (['' => 1, '?status=pending' => 1, '?status=approved' => 0, '?q=unmatched' => 0, '?page=2' => 1,
                    '?thread='.$thread->id.'&sort=oldest' => 1] as $suffix => $expected) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/account/replies'.$suffix)->assertOk();
                    $this->assertSame($expected, $page->viewData('items')->total());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from community_replies')));
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'status, count(*) as total') && str_contains($sql, 'from community_replies')));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get('https://brandonmb.ca/account/replies?thread='.$thread->id.'&sort=oldest')->assertOk()->assertSee('Edited reply text.');
        $this->get('https://brandonmb.ca/account/replies?thread='.($thread->id + 1000))->assertOk()->assertDontSee('Edited reply text.')
            ->assertViewHas('counts', fn ($counts) => $counts->isEmpty());
        $this->actingAs($stranger)->get('https://brandonmb.ca/account/replies')->assertDontSee('Edited reply text.');
        $this->actingAs($admin)->post($review, ['action' => 'approve', 'version' => $version])->assertSessionHasErrors('version');
        $this->post($review, ['action' => 'approve'])->assertSessionHasErrors('version');
        $this->post($review, ['action' => 'approve', 'version' => $reply->fresh()->contentVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('community_notifications', 1);
        $this->get($public)->assertSee('Edited reply text.');
        $thread->forceFill(['locked' => true])->save();
        $this->actingAs($owner)->get($base.'/edit')->assertConflict();
        $thread->forceFill(['locked' => false])->save();
        $this->post($base.'/withdraw', ['version' => $reply->fresh()->contentVersion(), 'from' => 'discussion', 'page' => 1])->assertRedirect('/community/'.$thread->id.'#discussion-replies')->assertSessionHasNoErrors();
        $this->assertSame('removed', $reply->fresh()->status);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $discussion = $host.'/community/'.$thread->id;
            $page = $this->get($discussion)->assertOk()->assertDontSee('Edited reply text.')
                ->assertSee('id="reply-'.$reply->id.'"', false)->assertSee('<em>Comment removed.</em>', false)
                ->assertDontSee('/account/replies/'.$reply->id.'/edit', false);
            $this->assertNull($page->viewData('replies')->firstWhere('id', $reply->id)->body);
            $this->get($discussion.'/replies/'.$reply->id)->assertRedirect($discussion.'#reply-'.$reply->id);
            $workspace = $this->get($host.'/account/replies?status=removed')->assertOk()
                ->assertSee('Reference #'.$reply->id)->assertSee('<em>Comment removed.</em>', false)->assertDontSee('Edited reply text.');
            $this->assertNull($workspace->viewData('items')->firstWhere('id', $reply->id)->body);
            $this->get($host.'/account/replies?status=removed&q=Edited')->assertOk()
                ->assertViewHas('items', fn ($items) => $items->total() === 0);
        }
        $this->get($base.'/edit')->assertConflict();
        $this->put($base, ['body' => 'Attempt to restore a removed reply.', 'version' => $reply->fresh()->contentVersion()])->assertConflict();
        $this->post($base.'/withdraw', ['version' => $reply->fresh()->contentVersion()])->assertConflict();
        $this->get('https://canadamb.ca/admin/community?status=removed&kind=replies&reference='.$reply->id)->assertForbidden();
        $this->actingAs($admin)->get('https://canadamb.ca/admin/community?status=removed&kind=replies&reference='.$reply->id)
            ->assertOk()->assertSee('Edited reply text.')->assertSee('Historical record');
        $this->post($review, ['action' => 'approve', 'version' => $reply->fresh()->contentVersion()])->assertConflict();
        $this->assertDatabaseHas('audit_logs', ['action' => 'community.reply.removed', 'actor_id' => $owner->id]);

        $second = $thread->replies()->create(['author_id' => $owner->id, 'body' => 'Another member reply.']);
        $this->actingAs($owner)->post('https://brandonmb.ca/account/replies/'.$second->id.'/withdraw', [
            'version' => $second->contentVersion(), 'return_filters' => ['reference' => $second->id, 'redirect' => 'https://example.test'],
        ])->assertRedirect('/account/replies?reference='.$second->id);
        $this->assertSame('withdrawn', $second->fresh()->status);
        $this->get($public)->assertOk()->assertDontSee('id="reply-'.$second->id.'"', false);
        $this->get($public.'/replies/'.$second->id)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'community.reply.withdrawn', 'actor_id' => $owner->id]);
    }

    public function test_owner_changes_return_to_moderation_and_withdrawal_hides_replies(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $stranger = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = CommunityThread::create([
            'author_id' => $owner->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'general', 'title' => 'Original discussion', 'body' => 'An original discussion body.',
        ]);
        $thread->forceFill(['status' => 'approved', 'pinned' => true, 'last_activity_at' => now()])->save();
        $reply = $thread->replies()->create(['author_id' => $stranger->id, 'body' => 'A published reply.']);
        $reply->forceFill(['status' => 'approved'])->save();
        $url = 'https://brandonmb.ca/account/discussions/'.$thread->id;
        $public = 'https://brandonmb.ca/community/'.$thread->id;
        $data = ['title' => 'Edited discussion', 'body' => 'The updated discussion content.', 'category' => 'help', 'version' => $thread->contentVersion()];
        $this->actingAs($stranger)->put($url, $data)->assertNotFound();
        $this->put($url)->assertNotFound();
        $this->actingAs($owner)->get($url.'/edit')->assertOk()->assertSee('Original discussion');
        $context = ['q' => 'Original', 'category' => 'general', 'reference' => (string) $thread->id];
        $contextQuery = http_build_query(['return_filters' => $context], '', '&', PHP_QUERY_RFC3986);
        $workspace = '/account/discussions?'.http_build_query($context, '', '&', PHP_QUERY_RFC3986);
        $this->get('https://brandonmb.ca'.$workspace)->assertOk()->assertSee('Reference #'.$thread->id)
            ->assertSee('href="'.e('/account/discussions/'.$thread->id.'/edit?'.$contextQuery).'"', false);
        $this->get($url.'/edit?'.$contextQuery)->assertOk()->assertViewHas('returnFilters', $context)
            ->assertSee('href="'.e($workspace).'"', false)->assertSee('name="return_filters[reference]" value="'.$thread->id.'"', false);
        $this->put($url, $data + ['return_filters' => ['reference' => 0]])->assertSessionHasErrors('return_filters.reference');
        $this->assertSame('Original discussion', $thread->fresh()->title);
        $network = 'https://canadamb.ca/account/discussions';
        $this->withCookie('canadamb_community', 'winnipeg')->get($network.'/'.$thread->id.'/edit?return_filters[reference]=0&browse=elkhorn')
            ->assertRedirect('/account/discussions/'.$thread->id.'/edit?browse=elkhorn')->assertSessionHasErrors('return_filters.reference');
        $this->get($network.'?browse=elkhorn')->assertOk()
            ->assertSee('Original discussion')->assertSee('name="browse" value="elkhorn"', false)
            ->assertSee('href="/account/discussions/'.$thread->id.'/edit?browse=elkhorn"', false);
        $this->put($network.'/'.$thread->id.'?browse=elkhorn', ['title' => $thread->title, 'body' => $thread->body, 'category' => $thread->category, 'version' => $thread->contentVersion()])
            ->assertRedirect('/account/discussions?browse=elkhorn')->assertSessionHas('status', 'No changes. Your discussion status is unchanged.');
        $this->assertSame('approved', $thread->fresh()->status);
        $this->put($url, $data + ['return_filters' => $context + ['redirect' => 'https://example.test']])
            ->assertRedirect($workspace)->assertSessionHasNoErrors();
        $this->assertSame('pending', $thread->fresh()->status);
        $this->assertFalse($thread->fresh()->pinned);
        $this->get('https://brandonmb.ca/account/discussions?category=help&sort=replies')->assertOk()->assertSee('Edited discussion');
        $this->get('https://brandonmb.ca/account/discussions?category=general')->assertOk()->assertDontSee('Edited discussion')
            ->assertViewHas('counts', fn ($counts) => $counts->isEmpty());
        $this->get($public)->assertNotFound();
        $this->from($url.'/edit')->put($url, $data)->assertSessionHasErrors('version');
        $this->get($url.'/edit')->assertOk()->assertSee('name="version" value="'.$data['version'].'"', false)->assertSee('Reload editor');
        $this->from($url.'/edit')->put($url, $data)->assertSessionHasErrors('version');
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/threads/'.$thread->id, ['action' => 'approve', 'version' => $data['version']])->assertSessionHasErrors('version');
        $this->post('https://canadamb.ca/admin/community/threads/'.$thread->id, ['action' => 'approve', 'version' => $thread->fresh()->contentVersion()])->assertRedirect();
        $this->get($public)->assertOk()->assertSee('Edited discussion')->assertSee('A published reply.');
        $thread->refresh()->forceFill(['locked' => true])->save();
        $this->actingAs($owner)->get($url.'/edit')->assertConflict();
        $this->post($url.'/withdraw')->assertConflict();
        $thread->forceFill(['locked' => false])->save();
        $this->post($url.'/withdraw')->assertSessionHasErrors('version');
        $this->post($url.'/withdraw', ['version' => $data['version']])->assertSessionHasErrors('version');
        $this->post($url.'/withdraw', ['version' => $thread->fresh()->contentVersion(), 'return_filters' => ['reference' => $thread->id]])
            ->assertRedirect('/account/discussions?reference='.$thread->id);
        $this->get($public)->assertNotFound();
        $this->get('https://brandonmb.ca/account/discussions?status=withdrawn')->assertOk()->assertSee('Edited discussion');
        $this->assertDatabaseHas('audit_logs', ['action' => 'community.thread.withdrawn', 'actor_id' => $owner->id]);
    }
}
