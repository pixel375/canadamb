<?php

namespace Tests\Feature;

use App\Models\CommunityEvent;
use App\Models\CommunityReply;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommunityPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_discussion_active_filters_stay_visible_and_clear_to_selected_community(): void
    {
        $response = $this->get('https://canadamb.ca/community?location=brandon&q=unmatched&topics=unanswered&sort=newest')
            ->assertOk()
            ->assertSee('4 active filters')
            ->assertSee('No discussions match these filters')
            ->assertSee('href="/community?location=brandon"', false)
            ->assertSee('Search all Manitoba');
        $this->assertDoesNotMatchRegularExpression('/<details class="search-disclosure"\s+open\b/', $response->getContent());
        $this->assertMatchesRegularExpression('/<details class="more-filters" data-expanded="true"\s*>/', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), '>Clear search filters</a>'));
    }

    public function test_duplicate_discussion_submissions_are_blocked_across_portals_without_blocking_other_members(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $input = ['title' => 'Community duplicate fixture', 'body' => 'A useful local discussion fixture.', 'category' => 'general'];
        $local = 'https://brandonmb.ca/community';
        $main = 'https://canadamb.ca/community';

        $this->actingAs($author)->post($local, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($main, $input + ['location_id' => $brandon])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->assertDatabaseCount('community_threads', 1);
        $this->post($main, $input + ['location_id' => $winnipeg])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->withLaunchTerms()->create())->post($local, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->travel(61)->seconds();
        $this->actingAs($author)->post($local, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('community_threads', 4);
        $this->travelBack();
    }

    public function test_submission_and_event_reuse_keep_browsing_separate_from_publication(): void
    {
        $this->travelTo('2026-02-25 12:00:00');
        $author = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $main = 'https://canadamb.ca';
        $this->actingAs($author)->withCookie('canadamb_community', 'winnipeg');
        $this->get($main.'/community/new?location=elkhorn')->assertOk()
            ->assertSee('action="/community?location=elkhorn"', false);
        $this->post($main.'/community?location=elkhorn', ['title' => 'Scoped discussion fixture', 'body' => 'An independent publication location.', 'category' => 'general', 'location_id' => $brandon->id])
            ->assertRedirect('/community?location=elkhorn');
        $this->assertDatabaseHas('community_threads', ['title' => 'Scoped discussion fixture', 'location_id' => $brandon->id]);
        $event = CommunityEvent::create(['author_id' => $author->id, 'location_id' => $brandon->id,
            'title' => 'Reuse scope fixture', 'body' => 'An independently scoped event.', 'category' => 'community',
            'organizer' => 'Local club', 'venue' => 'Club hall', 'starts_at' => '2026-03-01 16:00:00']);
        $event->forceFill(['status' => 'approved'])->save();
        $this->get($main.'/account/events?browse=elkhorn')->assertOk()
            ->assertSee('href="/community/new?type=event&amp;reuse='.$event->id.'&amp;location=elkhorn"', false);
        $this->get($main.'/community/new?type=event&reuse='.$event->id.'&location=elkhorn')->assertOk()
            ->assertSee('action="/events?location=elkhorn"', false)
            ->assertSee('href="/community?location=elkhorn"', false)
            ->assertViewHas('suggestedLocation', fn ($place) => $place->id === $brandon->id);
        $this->post($main.'/events?location=', ['title' => 'New event scope fixture', 'body' => 'A different independently scoped event.',
            'category' => 'community', 'organizer' => 'Local club', 'venue' => 'Club hall', 'starts_at' => '2026-03-02T10:00', 'location_id' => $brandon->id])
            ->assertRedirect('/account/events?browse=');
        $this->assertDatabaseHas('community_events', ['title' => 'New event scope fixture', 'location_id' => $brandon->id]);
        $this->get($main.'/events/'.$event->id.'?browse=elkhorn')->assertOk()
            ->assertSee('href="/account/events?browse=elkhorn"', false)->assertSee('Future changes and cancellations are not synchronized.');
        $this->post($main.'/account/events/'.$event->id.'/cancel?browse=elkhorn', ['version' => $event->fresh()->contentVersion()])
            ->assertRedirect('/account/events?browse=elkhorn');
        $this->get($main.'/events/'.$event->id)->assertOk()->assertSee('Cancelled')->assertDontSee('Add to my calendar');
        $this->get($main.'/events/'.$event->id.'/calendar')->assertNotFound();
        $this->get($main.'/community')->assertRedirect('/community?location='.$winnipeg->slug);
    }

    public function test_brandon_discussions_and_replies_share_moderated_visibility(): void
    {
        $input = ['title' => 'Neighbourhood garden planning', 'body' => 'We are planning a shared neighbourhood garden.', 'category' => 'general'];
        $author = User::factory()->withLaunchTerms()->create();
        $reader = User::factory()->withLaunchTerms()->create();
        $moderator = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $this->actingAs($author)->post('https://brandonmb.ca/community', $input + ['location_id' => $winnipeg])->assertSessionHasErrors('location_id');
        $this->post('https://brandonmb.ca/community', $input)->assertSessionHasNoErrors()->assertRedirect();
        $thread = CommunityThread::sole();
        $this->assertSame('brandon', $thread->location->slug);
        $city = "https://brandonmb.ca/community/$thread->id";
        $main = "https://canadamb.ca/community/$thread->id";

        $this->get($city)->assertNotFound();
        $this->post("https://canadamb.ca/admin/community/threads/$thread->id", ['action' => 'approve'])->assertForbidden();
        $this->actingAs($moderator)->post("https://canadamb.ca/admin/community/threads/$thread->id", ['action' => 'approve'])->assertSessionHasErrors('version');
        $this->post("https://canadamb.ca/admin/community/threads/$thread->id", ['action' => 'approve', 'version' => $thread->fresh()->contentVersion()])->assertRedirect();
        $this->get($main)->assertOk()->assertSee($input['title'])->assertSee('<link rel="canonical" href="'.$city.'">', false);
        $this->get('https://canadamb.ca/community')->assertSee($input['title']);
        $this->get('https://canadamb.ca/')->assertSee($input['title']);

        $this->actingAs($author)->get($city)->assertOk()->assertViewHas('following', true)
            ->assertDontSee('discussion-follow-toggle', false);
        $this->assertDatabaseMissing('community_thread_follows', ['thread_id' => $thread->id, 'user_id' => $author->id]);
        $this->actingAs($reader)->post("$city/replies", ['body' => 'I can donate some vegetable seeds.'])->assertSessionHasNoErrors();
        $this->get($city)->assertDontSee('I can donate some vegetable seeds.');
        $reply = CommunityReply::sole();
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $author->id, 'reply_id' => $reply->id]);
        $this->actingAs($moderator)->post("https://canadamb.ca/admin/community/replies/$reply->id", ['action' => 'approve', 'version' => $reply->contentVersion()])->assertRedirect();
        $this->get($city)->assertSee('I can donate some vegetable seeds.');
        $this->get($main)->assertOk()->assertSee('I can donate some vegetable seeds.');
        $this->actingAs($author)->get('https://canadamb.ca/account/community-notifications')->assertSee('Neighbourhood garden planning');
        $this->actingAs($moderator)->post("https://canadamb.ca/admin/community/replies/$reply->id", [
            'action' => 'reject', 'reason' => 'Reply removed during second review.', 'version' => $reply->fresh()->contentVersion(),
        ])->assertRedirect();
        $this->get($city)->assertOk()->assertDontSee('I can donate some vegetable seeds.');
        $queue = 'https://canadamb.ca/admin/community';
        DB::enableQueryLog();
        try {
            foreach ([
                ['', 1, 1], ['?status=approved', 1, 0], ['?status=rejected', 0, 1],
                ['?status=pending', 0, 0], ['?location='.$winnipeg, 0, 0],
                ['?threads=2&replies=2&events=2', 1, 1],
            ] as [$suffix, $threadTotal, $replyTotal]) {
                DB::flushQueryLog();
                $page = $this->get($queue.$suffix)->assertOk();
                $this->assertSame($threadTotal, $page->viewData('threads')->total());
                $this->assertSame($replyTotal, $page->viewData('replies')->total());
                $this->assertSame(0, $page->viewData('events')->total());
                $this->assertSame($suffix === '?location='.$winnipeg ? 0 : 2, (int) $page->viewData('counts')->sum());
                $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                foreach (['community_threads', 'community_replies', 'community_events'] as $table) {
                    // Match the outer aggregate, not a related-table EXISTS
                    // subquery inside another moderation queue's aggregate.
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select count(*) as aggregate from '.$table.' ')), 'Redundant pagination count for '.$table);
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select status, count(*) as total from '.$table.' ')), 'Expected one grouped status query for '.$table);
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get($queue.'?status=rejected&location='.$thread->location_id)->assertOk()
            ->assertSee('I can donate some vegetable seeds.')->assertSee('Historical record')
            ->assertDontSee('action="/admin/community/replies/'.$reply->id.'"', false);
        $this->get($queue.'?status=rejected&location='.$winnipeg)->assertOk()->assertDontSee('I can donate some vegetable seeds.');
        $this->actingAs($moderator)->post("https://canadamb.ca/admin/community/threads/$thread->id", ['action' => 'lock', 'version' => $thread->fresh()->contentVersion()])->assertRedirect();
        $this->actingAs($reader)->post("$city/replies", ['body' => ''])->assertStatus(409);
    }

    public function test_pending_event_cap_applies_even_without_recurring_events(): void
    {
        config(['network.recurring_events' => false]);
        $member = User::factory()->withLaunchTerms()->create();
        $location = Location::where('slug', 'brandon')->sole()->id;
        $start = now('America/Winnipeg')->addDays(7)->startOfHour();
        $data = ['title' => 'Pending limit event', 'body' => 'A community event for moderation.',
            'category' => 'community', 'venue' => 'Community hall', 'organizer' => 'Local club'];
        for ($i = 0; $i < 24; $i++) {
            CommunityEvent::create($data + ['author_id' => $member->id, 'location_id' => $location,
                'starts_at' => $start->copy()->addDays($i)->utc()->format('Y-m-d H:i:s')]);
        }
        $input = array_replace($data, ['title' => 'New pending event', 'starts_at' => $start->format('Y-m-d\TH:i')]);
        $this->actingAs($member)->post('https://brandonmb.ca/events', $input)->assertSessionHasErrors('starts_at');
        $this->assertDatabaseCount('community_events', 24);
        $this->actingAs(User::factory()->withLaunchTerms()->create())->post('https://brandonmb.ca/events', $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('community_events', 25);
    }

    public function test_timed_event_cannot_span_more_than_one_year(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        $input = [
            'title' => 'Excessive event duration', 'body' => 'A valid description of the event.',
            'starts_at' => '2026-12-01T12:00', 'ends_at' => '2028-01-01T12:00',
            'category' => 'community', 'venue' => 'Community hall', 'organizer' => 'Local club',
        ];
        $this->actingAs(User::factory()->withLaunchTerms()->create())->post('https://brandonmb.ca/events', $input)->assertSessionHasErrors('ends_at');
        $this->assertDatabaseCount('community_events', 0);
    }

    public function test_events_validate_manitoba_local_time_and_scope_before_publication(): void
    {
        // Keep the gap test on Manitoba's last spring clock change.
        $this->travelTo('2026-03-01 12:00:00');
        $input = [
            'title' => 'Spring seed exchange', 'body' => 'Bring seeds to trade with your neighbours.',
            'starts_at' => '2026-03-08T02:30', 'ends_at' => '2026-03-08T04:30',
            'category' => 'community', 'venue' => 'Community hall', 'organizer' => 'Garden club',
        ];
        $organizer = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $this->actingAs($organizer)->post('https://brandonmb.ca/events', $input)->assertSessionHasErrors('starts_at');
        $input['starts_at'] = '2026-03-08T03:30';
        $this->post('https://brandonmb.ca/events', $input)->assertSessionHasNoErrors()->assertRedirect();
        $event = CommunityEvent::sole();
        $this->assertSame('2026-03-08 08:30:00', $event->getRawOriginal('starts_at'));
        $this->get('https://brandonmb.ca/events')->assertDontSee($input['title']);
        $this->actingAs($admin)->post("https://canadamb.ca/admin/community/events/$event->id", ['action' => 'approve'])->assertSessionHasErrors('version');
        $this->post("https://canadamb.ca/admin/community/events/$event->id", ['action' => 'approve', 'version' => $event->fresh()->contentVersion()])->assertRedirect();
        $this->get('https://brandonmb.ca/events?month=2026-03')->assertOk()->assertSee($input['title']);
        $this->get('https://canadamb.ca/events')->assertSee($input['title']);
        $this->get('https://canadamb.ca/')->assertSee($input['title']);
        $this->get("https://canadamb.ca/events/$event->id")->assertOk()->assertSee($input['title'])->assertSee('3:30 am');
        $this->get("https://brandonmb.ca/events/$event->id")->assertSee('3:30 am');

        $this->actingAs(User::factory()->withLaunchTerms()->create())->post("https://brandonmb.ca/account/events/$event->id/cancel")->assertNotFound();
        $this->actingAs($organizer)->post("https://brandonmb.ca/account/events/$event->id/cancel", ['cancellation_note' => 'Organizer-only cancellation note', 'version' => $event->fresh()->contentVersion()])->assertRedirect();
        $this->get('https://brandonmb.ca/events')->assertDontSee($input['title']);
        $this->get("https://brandonmb.ca/events/$event->id")->assertSee('Cancelled')->assertDontSee('Organizer-only cancellation note');
        $this->actingAs($admin)->post("https://canadamb.ca/admin/community/events/$event->id", ['action' => 'reject', 'version' => $event->fresh()->contentVersion(), 'reason' => 'Event detail withdrawn.'])->assertRedirect();
        $this->get("https://brandonmb.ca/events/$event->id")->assertNotFound();
    }

    public function test_calendar_export_preserves_explicit_all_and_remembered_location(): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $owner = User::factory()->withLaunchTerms()->create();
        $events = [];
        foreach (['brandon', 'winnipeg'] as $slug) {
            $events[$slug] = CommunityEvent::create([
                'author_id' => $owner->id, 'location_id' => Location::where('slug', $slug)->sole()->id,
                'title' => ucfirst($slug).' calendar scope fixture', 'body' => 'A public community event.',
                'category' => 'community', 'venue' => 'Local hall', 'organizer' => 'Local club',
                'starts_at' => '2026-12-02 16:00:00',
            ]);
            $events[$slug]->forceFill(['status' => 'approved'])->save();
        }
        $base = 'https://canadamb.ca';
        $brandon = 'UID:event-'.$events['brandon']->id.'@canadamb.ca';
        $winnipeg = 'UID:event-'.$events['winnipeg']->id.'@canadamb.ca';
        $this->withCookie('canadamb_community', 'winnipeg')->get($base.'/events?location=')
            ->assertOk()->assertSee('href="/events/calendar?location="', false);
        $this->get($base.'/events/calendar?location=')->assertOk()->assertSee($brandon)->assertSee($winnipeg);
        $this->get($base.'/events/calendar')->assertOk()->assertSee($winnipeg)->assertDontSee($brandon);
        $this->get('https://brandonmb.ca/events/calendar?location=winnipeg')->assertOk()->assertSee($brandon)->assertDontSee($winnipeg);
    }

    public function test_an_event_that_overlaps_two_months_is_listed_on_its_later_local_day(): void
    {
        $this->travelTo('2027-03-15 12:00:00');
        $this->actingAs(User::factory()->withLaunchTerms()->create())->post('https://brandonmb.ca/events', [
            'title' => 'Overnight event', 'body' => 'A community event that continues into the next day.',
            'starts_at' => '2027-03-31T21:00', 'ends_at' => '2027-04-01T02:00',
            'category' => 'community', 'venue' => 'Hall', 'organizer' => 'Local club',
        ])->assertSessionHasNoErrors();
        $id = CommunityEvent::sole()->id;
        $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'network_admin']))
            ->post("https://canadamb.ca/admin/community/events/$id", ['action' => 'approve', 'version' => CommunityEvent::findOrFail($id)->fresh()->contentVersion()])->assertRedirect();
        $this->get('https://brandonmb.ca/events?month=2027-04&day=2027-04-01')->assertOk()->assertSee('Overnight event');
        $this->get('https://brandonmb.ca/events?month=2027-04&day=2027-04-02')->assertOk()->assertDontSee('Overnight event');
    }
}
