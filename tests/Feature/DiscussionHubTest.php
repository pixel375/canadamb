<?php

namespace Tests\Feature;

use App\Models\CommunityEvent;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DiscussionHubTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_discussions_show_only_approved_local_upcoming_events_grouped_by_day(): void
    {
        $this->travelTo('2026-11-23 12:00:00');
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;

        $first = $this->event($brandon, 'Brandon winter market', '2026-12-04 19:00:00');
        $this->event($brandon, 'Brandon evening concert', '2026-12-04 22:00:00');
        $this->event($winnipeg, 'Winnipeg music night', '2026-12-05 19:00:00');
        $this->event($brandon, 'Event awaiting moderation', '2026-12-04 20:00:00', 'pending');
        $this->event($brandon, 'Brandon event outside 60-day window', '2027-03-01 18:00:00');
        $this->event($brandon, 'Brandon past event', '2026-11-20 18:00:00');

        $this->get('https://canadamb.ca/community')
            ->assertOk()
            ->assertSee('Browse discussions')
            ->assertSee('Upcoming events')
            ->assertSee('2 events')
            ->assertSee('Brandon winter market')
            ->assertSee('Winnipeg music night')
            ->assertSee('href="/events/'.$first->id.'"', false)
            ->assertDontSee('Event awaiting moderation')
            ->assertDontSee('Brandon past event')
            ->assertDontSee('Brandon event outside 60-day window');

        $this->get('https://brandonmb.ca/community')
            ->assertOk()
            ->assertSee('Brandon winter market')
            ->assertSee('Brandon evening concert')
            ->assertDontSee('Winnipeg music night')
            ->assertSee('href="/community/new?type=event"', false);
    }

    public function test_event_date_shortcuts_and_calendar_exports_share_local_time_and_public_scope(): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $today = $this->event($brandon, 'Thursday date fixture', '2026-11-26 20:00:00');
        $weekend = $this->event($brandon, 'Weekend date fixture', '2026-11-28 20:00:00');
        $this->event($brandon, 'Next week fixture', '2026-12-03 20:00:00');
        $this->event($brandon, 'Hidden weekend fixture', '2026-11-28 20:00:00', 'pending');
        $this->event($winnipeg, 'Remote weekend fixture', '2026-11-28 20:00:00');
        $base = 'https://brandonmb.ca/events';
        $this->get($base.'?period=today')->assertOk()->assertSee('Thursday date fixture')->assertDontSee('Weekend date fixture');
        $this->get($base.'?period=weekend')->assertOk()->assertSee('Weekend date fixture')->assertDontSee('Thursday date fixture')
            ->assertDontSee('Remote weekend fixture')->assertDontSee('Hidden weekend fixture');
        $this->get($base.'/calendar?period=weekend')->assertOk()->assertSee('Weekend date fixture')->assertDontSee('Thursday date fixture');
        $this->get($base.'?period=week')->assertOk()->assertSee('Thursday date fixture')->assertSee('Weekend date fixture')->assertDontSee('Next week fixture');
        $this->get($base.'/'.$today->id)->assertOk()->assertSee('More upcoming events in Brandon')->assertSee('Weekend date fixture')->assertDontSee('Hidden weekend fixture');
        $this->travelTo(CarbonImmutable::parse('2026-11-29 16:00:00', 'UTC'));
        $this->event($brandon, 'Sunday date fixture', '2026-11-29 20:00:00');
        $this->get($base.'?period=weekend')->assertOk()->assertSee('Sunday date fixture')->assertDontSee('Next week fixture');
        $this->getJson($base.'?period=invalid')->assertUnprocessable();
    }

    public function test_discussion_filter_links_and_empty_calendar_remain_usable(): void
    {
        $this->get('https://canadamb.ca/community?category=help')
            ->assertOk()
            ->assertSee('id="forum-topic"', false)
            ->assertSee('value="help" selected', false)
            ->assertSee('No upcoming events posted yet.')
            ->assertSee('class="search-disclosure"', false)
            ->assertDontSee('class="search-disclosure" open', false);

        $this->get('https://brandonmb.ca/community')
            ->assertOk()
            ->assertSee('Full events calendar')
            ->assertSee('Start the conversation')
            ->assertSee('class="discussion-empty-actions"', false);
    }

    public function test_provincial_discussion_search_preserves_location_in_filters_and_never_leaks_other_towns(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        foreach ([$brandon, $winnipeg] as $place) {
            $thread = CommunityThread::create([
                'author_id' => $author->id,
                'location_id' => $place->id,
                'title' => 'Community search cleanup in '.$place->name,
                'body' => 'Local community discussion search results.',
                'category' => 'general',
            ]);
            $thread->forceFill(['status' => 'approved'])->save();
        }
        $this->get('https://canadamb.ca/community?q=cleanup&location=brandon')
            ->assertOk()
            ->assertSee('Community search cleanup in Brandon')
            ->assertDontSee('Community search cleanup in Winnipeg')
            ->assertSee('name="location"', false)
            ->assertSee('value="brandon" selected', false)
            ->assertSee('type="hidden" name="q" value="cleanup"', false)
            ->assertSee('type="hidden" name="location" value="brandon"', false);

        $this->get('https://canadamb.ca/community?location=winnipeg')
            ->assertOk()->assertSee('Community search cleanup in Winnipeg')
            ->assertDontSee('Community search cleanup in Brandon');

        $this->get('https://canadamb.ca/community?location=not-a-real-place')
            ->assertSessionHasErrors('location');

        $this->get('https://brandonmb.ca/community?location=winnipeg')
            ->assertOk()->assertSee('Community search cleanup in Brandon')
            ->assertDontSee('Community search cleanup in Winnipeg');
    }

    public function test_topic_status_and_following_filters_preserve_public_scope_and_approved_reply_counts(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $threads = collect();
        foreach ([[$brandon, 'Open unanswered fixture', 'approved', false], [$brandon, 'Answered fixture', 'approved', false],
            [$brandon, 'Locked fixture', 'approved', true], [$brandon, 'Private followed fixture', 'pending', false],
            [$winnipeg, 'Remote followed fixture', 'approved', false]] as [$place, $title, $status, $locked]) {
            $thread = CommunityThread::create(['author_id' => $other->id, 'location_id' => $place->id, 'title' => $title,
                'body' => 'A discussion fixture.', 'category' => 'help']);
            $thread->forceFill(['status' => $status, 'locked' => $locked, 'last_activity_at' => now()->subDays(2)])->save();
            $threads->push($thread);
        }
        $threads[0]->replies()->create(['author_id' => $other->id, 'body' => 'Unapproved response']);
        $threads[1]->replies()->create(['author_id' => $other->id, 'body' => 'Approved response'])->forceFill(['status' => 'approved'])->save();
        $threads[1]->forceFill(['last_activity_at' => now()->subDays(10)])->save();
        foreach ([0, 3, 4] as $index) {
            DB::table('community_thread_follows')->insert(['user_id' => $member->id, 'thread_id' => $threads[$index]->id, 'created_at' => now()]);
        }
        $base = 'https://brandonmb.ca/community';
        $this->get($base)->assertOk()->assertSee('class="more-filters" data-expanded="false"', false)->assertSee('More filters');
        $this->get($base.'?topics=unanswered')->assertOk()->assertSee('class="more-filters" data-expanded="true"', false)->assertSee('Open unanswered fixture')->assertDontSee('Answered fixture')->assertDontSee('Locked fixture');
        $this->get($base.'?topics=open&activity=7')->assertOk()->assertSee('Open unanswered fixture')->assertDontSee('Answered fixture');
        $this->get($base.'?topics=following')->assertForbidden();
        $this->actingAs($member)->get($base.'?topics=following')->assertOk()->assertSee('Open unanswered fixture')->assertDontSee('Private followed fixture')->assertDontSee('Remote followed fixture');
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca' => 2, 'https://brandonmb.ca' => 1] as $host => $total) {
                foreach (['', '&category=help', '&category=general', '&page=2'] as $suffix) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/community?topics=following&sort=trending'.$suffix)->assertOk()
                        ->assertDontSee('Private followed fixture');
                    $this->assertSame($total, (int) $page->viewData('categoryCounts')->sum());
                    $this->assertSame($suffix === '&category=general' ? 0 : $total, $page->viewData('threads')->total());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from community_threads')));
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'category, count(*) as total') && str_contains($sql, 'from community_threads')));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->actingAs($other)->get($base.'?topics=following')->assertOk()->assertDontSee('Open unanswered fixture');
    }

    public function test_trending_discussions_rank_recent_public_replies_and_preserve_pins_and_portal_scope(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $threads = collect();
        foreach ([
            ['Pinned fixture topic', $brandon, 'approved', true],
            ['Recent active fixture', $brandon, 'approved', false],
            ['Older active fixture', $brandon, 'approved', false],
            ['Hidden fixture topic', $brandon, 'pending', false],
            ['Remote fixture topic', $winnipeg, 'approved', false],
        ] as [$title, $location, $status, $pinned]) {
            $thread = CommunityThread::create(['author_id' => $author->id, 'location_id' => $location,
                'title' => $title, 'category' => 'general', 'body' => 'A public community discussion fixture.']);
            $thread->forceFill(['status' => $status, 'pinned' => $pinned, 'last_activity_at' => now()])->save();
            $threads->push($thread);
        }
        foreach ([[1, 'approved', 2], [1, 'approved', 3], [2, 'approved', 8], [2, 'approved', 9],
            [2, 'approved', 10], [2, 'pending', 1], [2, 'rejected', 1], [2, 'approved', -1], [3, 'approved', 1], [4, 'approved', 1]] as [$index, $status, $age]) {
            $reply = $threads[$index]->replies()->create(['author_id' => $author->id, 'body' => 'Discussion response fixture.']);
            $reply->forceFill(['status' => $status, 'created_at' => now()->subDays($age)])->save();
        }
        $url = 'https://brandonmb.ca/community?sort=trending';
        $this->get($url)->assertOk()
            ->assertSeeInOrder(['Pinned fixture topic', 'Recent active fixture', 'Older active fixture'])
            ->assertSee('2 replies in the past 7 days')
            ->assertDontSee('Hidden fixture topic')->assertDontSee('Remote fixture topic')
            ->assertViewHas('threads', fn ($items) => (int) $items->firstWhere('id', $threads[1]->id)->recent_replies_count === 2
                && (int) $items->firstWhere('id', $threads[2]->id)->recent_replies_count === 0);
        $this->get('https://canadamb.ca/community?location=brandon&sort=trending')->assertOk()
            ->assertDontSee('Remote fixture topic')->assertSee('type="hidden" name="sort" value="trending"', false)
            ->assertSee('href="/community?location=brandon"', false);
        $this->get('https://canadamb.ca/community?sort=trending')->assertOk()->assertSee('Remote fixture topic');
        $context = ['from_discussions' => ['location' => 'brandon', 'sort' => 'trending', 'category' => 'general']];
        $page = $this->get('https://canadamb.ca/community?'.http_build_query($context['from_discussions']))->assertOk();
        $this->assertEquals($context, $page->viewData('browseContext'));
        $page->assertSee('from_discussions%5B', false);
        $thread = '/community/'.$threads[1]->id;
        $query = '?'.http_build_query($context);
        $detail = $this->get('https://canadamb.ca'.$thread.$query)->assertOk()->assertSee('Back to results');
        parse_str(parse_url($detail->viewData('browseReturn'), PHP_URL_QUERY), $returned);
        $this->assertEquals($context['from_discussions'], $returned);
        $this->get('https://canadamb.ca'.$thread.'?from_discussions%5Btopics%5D=following')->assertOk()->assertViewHas('browseReturn', null);
        $member = User::factory()->withLaunchTerms()->create();
        $follow = $this->actingAs($member)->post('https://canadamb.ca'.$thread.'/follow'.$query)->assertRedirect();
        $this->assertStringContainsString('from_discussions', $follow->headers->get('Location'));
        $this->delete('https://canadamb.ca'.$thread.'/follow'.$query)->assertRedirect();
        foreach (['q=nonexistent&location=brandon', 'q=fixture&location=brandon'] as $query) {
            $response = $this->get('https://canadamb.ca/community?'.$query)->assertOk()
                ->assertSee('href="/community?location=brandon"', false);
            $this->assertSame(1, substr_count($response->getContent(), '>Clear search filters</a>'));
        }
    }

    public function test_shared_post_composer_uses_existing_moderated_discussion_and_event_endpoints(): void
    {
        $this->get('https://canadamb.ca/community/new?type=event')->assertRedirect();
        $this->actingAs(User::factory()->withLaunchTerms()->create());
        $this->get('https://canadamb.ca/community/new')
            ->assertOk()
            ->assertSee('Choose post type')
            ->assertSee('action="/community"', false)
            ->assertDontSee('name="starts_at"', false);
        $this->get('https://canadamb.ca/community/new?type=event')
            ->assertOk()
            ->assertSee('Submit an event')
            ->assertSee('action="/events"', false)
            ->assertSee('name="starts_at"', false)
            ->assertSee('name="organizer"', false)
            ->assertSee('name="event_url"', false);
        $this->get('https://brandonmb.ca/community/new?type=event')
            ->assertOk()->assertSee('Choose post type')->assertSee('Submit event');
        $this->get('https://canadamb.ca/events/new')->assertRedirect('/community/new?type=event');
        $this->get('https://canadamb.ca/events')->assertOk()
            ->assertSee('href="/community"', false)
            ->assertSee('href="/community/new?type=event"', false);
    }

    public function test_discussion_owner_dashboard_is_private_and_composer_preserves_scope(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $place = Location::where('slug', 'brandon')->sole();
        foreach ([$member, $other] as $author) {
            CommunityThread::create(['author_id' => $author->id, 'location_id' => $place->id,
                'title' => $author->is($member) ? 'My pending topic' : 'Other private topic',
                'category' => 'help', 'body' => 'A useful local community question.']);
        }
        $this->get('https://canadamb.ca/account/discussions')->assertRedirect();
        $this->actingAs($member)->get('https://canadamb.ca/account/discussions?status=pending')
            ->assertOk()->assertSee('My pending topic')->assertDontSee('Other private topic');
        $this->assertPrivateDashboardTotals('discussions', 'community_threads', 'Other private topic');
        $this->get('https://canadamb.ca/community?location=brandon&sort=replies')->assertOk()
            ->assertDontSee('My pending topic')->assertDontSee('Other private topic');
        $this->get('https://canadamb.ca/community/new?location=brandon&category=help')->assertOk()
            ->assertSee('value="'.$place->id.'" selected', false)->assertSee('value="help" selected', false);
    }

    public function test_explicit_all_manitoba_browsing_does_not_preselect_remembered_community_in_composer(): void
    {
        $this->actingAs(User::factory()->withLaunchTerms()->create())->withCookie('canadamb_community', 'brandon');
        $place = Location::where('slug', 'brandon')->sole();
        $base = 'https://canadamb.ca';
        $this->get($base.'/community?location=')->assertOk()
            ->assertSee('href="/community/new?location="', false)
            ->assertSee('href="/community/new?type=event&amp;location="', false);
        $this->get($base.'/events?location=&q=0')->assertOk()
            ->assertSee('href="/community/new?type=event&amp;location="', false)
            ->assertSee('href="/events?q=0&amp;month=', false);
        $this->get($base.'/events/new?location=')->assertRedirect('/community/new?type=event&location=');
        $this->get($base.'/community/new?type=event&location=')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location === null)
            ->assertSee('class="text-link mb-4" href="/community?location="', false)
            ->assertSee('href="/community/new?location="', false)
            ->assertDontSee('value="'.$place->id.'" selected', false);
        $this->get($base.'/community/new?location=')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location === null);
    }

    public function test_event_owner_dashboard_and_scope_respect_private_submissions(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $place = Location::where('slug', 'brandon')->sole();
        $event = $this->event($place->id, 'My private event', now()->addWeek()->format('Y-m-d H:i:s'), 'pending');
        $event->forceFill(['author_id' => $member->id])->save();
        $this->event($place->id, 'Other private event', now()->addWeek()->format('Y-m-d H:i:s'), 'pending');
        $this->actingAs($member)->get('https://canadamb.ca/account/events?status=pending&q=private')
            ->assertOk()->assertSee('My private event')->assertDontSee('Other private event');
        $this->assertPrivateDashboardTotals('events', 'community_events', 'Other private event');
        $this->get('https://brandonmb.ca/account/events?location%5B%5D=invalid')->assertOk()->assertSee('My private event')->assertDontSee('Other private event');
        $this->get('https://brandonmb.ca/account/events?q=unmatched')->assertOk()->assertDontSee('Cancel selected events');
        $this->get('https://canadamb.ca/events/new?location=brandon')->assertRedirect('/community/new?type=event&location=brandon');
        $this->get('https://canadamb.ca/community/new?type=event&location=brandon')->assertOk()
            ->assertSee('value="'.$place->id.'" selected', false);
        $this->get('https://canadamb.ca/events?location=brandon')->assertOk()->assertDontSee('My private event')
            ->assertSee('href="/community/new?type=event&amp;location=brandon"', false);
    }

    private function assertPrivateDashboardTotals(string $path, string $table, string $hiddenTitle): void
    {
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                foreach (['' => 1, '?status=pending' => 1, '?status=approved' => 0, '?q=unmatched' => 0, '?page=2' => 1] as $suffix => $expected) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/account/'.$path.$suffix)->assertOk()->assertDontSee($hiddenTitle);
                    $this->assertSame($expected, $page->viewData('items')->total());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from '.$table)));
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'status, count(*) as total') && str_contains($sql, 'from '.$table)));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function event(int $locationId, string $title, string $startsAt, string $status = 'approved'): CommunityEvent
    {
        $event = CommunityEvent::create([
            'author_id' => User::factory()->withLaunchTerms()->create()->id,
            'location_id' => $locationId,
            'title' => $title,
            'body' => 'All community members are welcome to attend this local event.',
            'category' => 'community',
            'organizer' => 'Community volunteers',
            'venue' => 'Local community hall',
            'starts_at' => $startsAt,
        ]);
        $event->forceFill(['status' => $status])->save();

        return $event;
    }
}
