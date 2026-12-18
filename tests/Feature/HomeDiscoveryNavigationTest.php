<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessUpdate;
use App\Models\CommunityEvent;
use App\Models\CommunityThread;
use App\Models\Listing;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeDiscoveryNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_home_hydrates_only_displayed_listing_media_and_preserves_diverse_cards(): void
    {
        $location = Location::where('slug', 'brandon')->sole();
        $owners = User::factory()->count(6)->create();
        $listings = collect();
        foreach (range(0, 11) as $index) {
            $owner = $owners[$index < 6 ? $index : 0];
            $listing = Listing::create(['user_id' => $owner->id, 'location_id' => $location->id,
                'category' => 'furniture', 'title' => 'Homepage listing '.$index, 'description' => 'A local fixture.',
                'condition' => 'good', 'price_cents' => 100]);
            $listing->forceFill(['status' => 'active', 'published_at' => now()->subMinutes(20 - $index), 'expires_at' => now()->addWeek()])->save();
            DB::table('listing_media')->insert(['listing_id' => $listing->id, 'position' => 0,
                'image_path' => 'fixture-'.$index, 'thumbnail_path' => 'thumb-'.$index]);
            $listings->push($listing);
        }
        $business = Business::create(['name' => 'Homepage employer', 'slug' => 'homepage-employer', 'category' => 'retail', 'status' => 'active']);
        $branch = $business->locations()->create(['location_id' => $location->id, 'address' => '1 Fixture Road']);
        foreach (range(0, 6) as $index) {
            BusinessUpdate::create(['business_location_id' => $branch->id, 'author_id' => $owners[0]->id,
                'title' => 'Homepage update '.$index, 'body' => 'A local business fixture.', 'type' => 'announcement',
                'status' => 'approved', 'published_at' => now()->subMinutes(20 - $index)]);
        }
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca/?location=brandon', 'https://brandonmb.ca/'] as $url) {
                DB::flushQueryLog();
                $response = $this->get($url)->assertOk();
                $expected = [$listings[11]->id, $listings[5]->id, $listings[4]->id, $listings[3]->id, $listings[2]->id];
                $response->assertViewHas('latest', fn ($items) => array_values($items->modelKeys()) === $expected && $items->every(fn ($item) => $item->relationLoaded('media') && $item->relationLoaded('location')));
                $response->assertViewHas('businessUpdates', fn ($items) => $items->pluck('title')->values()->all() === ['Homepage update 6', 'Homepage update 5', 'Homepage update 4', 'Homepage update 3', 'Homepage update 2']);
                $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains(strtolower(str_replace(['"', chr(96)], '', $query['query'])), 'from listing_media'));
                $this->assertCount(1, $queries);
                $sql = $queries->first()['query'];
                preg_match('/\\bin\\s*\\(([^)]+)\\)/i', $sql, $matches);
                $ids = isset($matches[1]) ? array_map('intval', explode(',', $matches[1])) : [];
                sort($ids);
                sort($expected);
                $this->assertSame($expected, $ids, 'Only displayed card media may be queried.');
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_provincial_home_has_real_module_aware_shortcuts(): void
    {
        $this->get('https://canadamb.ca/')->assertOk()
            ->assertSee('Explore Manitoba')
            ->assertSee('href="/marketplace"', false)
            ->assertSee('href="/real-estate"', false)
            ->assertSee('href="/businesses"', false)
            ->assertSee('href="/community"', false)
            ->assertSee('href="/events"', false)
            ->assertSee('href="/jobs"', false)
            ->assertSee('href="/communities"', false);
    }

    public function test_active_community_portals_are_discovered_dynamically_and_drafts_remain_hidden(): void
    {
        $virden = Location::where('slug', 'virden')->sole();
        $prototype = Site::where('code', 'brandon')->sole();
        $portal = Site::create(['code' => 'virden', 'location_id' => $virden->id, 'name' => 'VirdenMB', 'description' => 'Community fixture.',
            'subtitle' => 'Manitoba network', 'tagline' => 'Local community', 'status' => 'active', 'accent' => $prototype->accent, 'overrides' => []]);
        $portal->domain()->create(['host' => 'virdenmb.ca']);
        Site::where('code', 'winnipeg')->sole()->update(['name' => 'Winnipeg draft portal', 'status' => 'draft']);
        $this->get('https://canadamb.ca/?location=virden')->assertOk()->assertSee('Dedicated community websites')
            ->assertSee('class="panel home-portal-link" href="https://virdenmb.ca/"', false)
            ->assertSee('class="panel home-portal-link" href="https://brandonmb.ca/"', false)->assertSee('VirdenMB')->assertDontSee('wpgmb.ca')->assertDontSee('Winnipeg draft portal')
            ->assertSee('href="/marketplace?view=all&amp;location=virden"', false);
        $this->get('https://canadamb.ca/communities?portal=dedicated')->assertOk()->assertSee('Visit VirdenMB')->assertSee('Visit BrandonMB')->assertDontSee('wpgmb.ca');
        $this->get('https://canadamb.ca/communities')->assertOk()->assertSee('Set location')->assertDontSee('Find a community');
        $this->get('https://brandonmb.ca/communities')->assertOk()->assertSee('You are browsing BrandonMB')
            ->assertSee('Visit VirdenMB')->assertDontSee('Visit BrandonMB')->assertDontSee('Set location')->assertDontSee('wpgmb.ca');
        $this->getJson('https://canadamb.ca/api/v1/locations?portal=dedicated')->assertOk()->assertJsonFragment(['slug' => 'virden'])->assertJsonMissing(['slug' => 'winnipeg']);
        $this->get('https://canadamb.ca/marketplace?location=virden')->assertOk()->assertSee('href="/marketplace/new?location=virden"', false);
    }

    public function test_brandon_home_links_to_its_current_portal_and_keeps_module_scope(): void
    {
        $this->get('https://brandonmb.ca/')->assertOk()
            ->assertSee('Explore Brandon')
            ->assertSee('href="/marketplace"', false)
            ->assertSee('href="/real-estate"', false)
            ->assertSee('href="/businesses"', false)
            ->assertSee('href="/community"', false)
            ->assertSee('href="/events"', false)
            ->assertSee('href="/jobs"', false)
            ->assertSee('href="/communities"', false)->assertSee('aria-label="Community location"', false)
            ->assertDontSee('CanadaMB network</span>', false);
    }

    public function test_empty_homepage_still_shows_all_enabled_community_sections_and_real_actions(): void
    {
        foreach (['https://canadamb.ca/', 'https://brandonmb.ca/'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('Community activity')
                ->assertSee($url === 'https://canadamb.ca/' ? 'Around Manitoba' : 'Around Brandon')
                ->assertSee('class="community-activity home-community-grid"', false)
                ->assertSee('Start a local conversation')
                ->assertSee('Have an event to share?')
                ->assertSee('Find work nearby')
                ->assertSee('href="/community/new"', false)
                ->assertSee('href="/community/new?type=event"', false)
                ->assertSee('href="/jobs"', false)
                ->assertSee('Browse the directory')
                ->assertSee('Browse categories')
                ->assertSee('No published news here yet');
        }
    }

    public function test_empty_local_home_can_broaden_without_changing_saved_location(): void
    {
        $this->withCookie('canadamb_community', 'winnipeg')->get('https://canadamb.ca/?location=virden')->assertOk()
            ->assertSee('href="/marketplace?view=all&amp;location="', false)
            ->assertSee('href="/businesses?location="', false)
            ->assertSee('href="/community?location="', false)
            ->assertSee('href="/events?location="', false)
            ->assertSee('href="/jobs?location="', false)
            ->assertCookieMissing('canadamb_community');
        $this->get('https://brandonmb.ca/')->assertOk()
            ->assertDontSee('All Manitoba listings')
            ->assertDontSee('All Manitoba discussions')
            ->assertDontSee('All Manitoba jobs');
    }

    public function test_location_only_empty_browse_pages_distinguish_empty_content_from_filtered_searches(): void
    {
        $this->get('https://canadamb.ca/community?location=brandon')->assertOk()->assertSee('Start the conversation')
            ->assertSee('Search all Manitoba')->assertDontSee('Clear search filters');
        $this->get('https://canadamb.ca/events?location=brandon')->assertOk()->assertSee('No upcoming events yet')
            ->assertSee('Search all Manitoba');
        $this->get('https://canadamb.ca/jobs?location=Brandon')->assertOk()->assertSee('No active jobs posted yet')
            ->assertSee('Search all Manitoba');
        $this->get('https://brandonmb.ca/events')->assertOk()->assertSee('No upcoming events yet')->assertDontSee('Search all Manitoba');
    }

    public function test_community_activity_uses_real_approved_posts_events_and_location_scope(): void
    {
        $this->travelTo('2026-11-24 12:00:00');
        $author = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();

        $local = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => $brandon->id,
            'title' => 'Brandon neighbourhood cleanup',
            'category' => 'general', 'body' => 'Planning a local cleanup with our neighbours.',
        ]);
        $local->forceFill(['status' => 'approved'])->save();

        $hidden = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => $brandon->id,
            'title' => 'Unapproved discussion must stay private',
            'category' => 'general', 'body' => 'Not yet reviewed by a moderator.',
        ]);
        $hidden->forceFill(['status' => 'pending'])->save();

        $remote = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => $winnipeg->id,
            'title' => 'Winnipeg neighbourhood news',
            'category' => 'general', 'body' => 'A discussion in a different community.',
        ]);
        $remote->forceFill(['status' => 'approved'])->save();

        $event = CommunityEvent::create([
            'author_id' => $author->id, 'location_id' => $brandon->id,
            'title' => 'Brandon winter food drive',
            'body' => 'We are collecting donations for local families.',
            'category' => 'community', 'venue' => 'Community centre',
            'organizer' => 'Local volunteers', 'starts_at' => now()->addDays(3)->utc()->format('Y-m-d H:i:s'),
        ]);
        $event->forceFill(['status' => 'approved'])->save();

        $this->get('https://brandonmb.ca/')
            ->assertOk()
            ->assertSee('Brandon neighbourhood cleanup')
            ->assertSee('Brandon winter food drive')
            ->assertSee('href="/community/'.$local->id.'"', false)
            ->assertSee('href="/events/'.$event->id.'"', false)
            ->assertDontSee('Winnipeg neighbourhood news')
            ->assertDontSee('Unapproved discussion must stay private')
            ->assertDontSee('Start a local conversation')
            ->assertDontSee('Have an event to share?');

        $this->get('https://canadamb.ca/?location=brandon')
            ->assertOk()
            ->assertSee('Around Brandon')
            ->assertSee('Brandon neighbourhood cleanup')
            ->assertSee('Brandon winter food drive')
            ->assertDontSee('Winnipeg neighbourhood news');

        $this->get('https://canadamb.ca/')
            ->assertOk()
            ->assertSee('Winnipeg neighbourhood news')
            ->assertSee('Brandon neighbourhood cleanup');

        $this->get('https://canadamb.ca/community?location=brandon&page=2')->assertOk()->assertSee('No discussions on this page')
            ->assertSee('First page of discussions')->assertSee('location=brandon&amp;page=1', false);
        $this->get('https://canadamb.ca/events?location=brandon&page=2')->assertOk()->assertSee('No events on this page')
            ->assertSee('First page of events')->assertSee('location=brandon&amp;page=1', false);
        $this->get('https://brandonmb.ca/events?page=2')->assertOk()->assertSee('No events on this page')
            ->assertSee('First page of events')->assertDontSee('Search all Manitoba');
    }

    public function test_detail_location_does_not_replace_the_browsing_location(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $thread = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => $brandon->id,
            'title' => 'Brandon discussion scope fixture', 'category' => 'general',
            'body' => 'A discussion that must not change the browsing location.',
        ]);
        $thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
        $url = 'https://canadamb.ca/community/'.$thread->id;
        $this->get($url)->assertOk()
            ->assertSee('All Manitoba')
            ->assertSee('href="/community"', false)
            ->assertDontSee('href="/community?location=brandon"', false)
            ->assertDontSee('Visit BrandonMB —')
            ->assertSee('Brandon discussion scope fixture | Discussions in Brandon | CanadaMB Manitoba Community');
        $this->withCookie('canadamb_community', 'winnipeg')->get($url)->assertOk()
            ->assertSee('href="/community?location=winnipeg"', false)
            ->assertDontSee('href="/community?location=brandon"', false)
            ->assertDontSee('Visit BrandonMB —');
        $this->get('https://canadamb.ca/community')->assertRedirect('/community?location=winnipeg');
        $this->get('https://brandonmb.ca/community/'.$thread->id)->assertOk()
            ->assertSee('BrandonMB Brandon Community')
            ->assertSee('href="/community"', false);
        $event = CommunityEvent::create([
            'author_id' => $author->id, 'location_id' => $brandon->id,
            'title' => 'Brandon event scope fixture', 'body' => 'Opening an event should preserve the browsing location.',
            'category' => 'community', 'venue' => 'Community hall',
            'organizer' => 'Local club', 'starts_at' => now()->addDays(5)->utc()->format('Y-m-d H:i:s'),
        ]);
        $event->forceFill(['status' => 'approved'])->save();
        $this->get('https://canadamb.ca/events/'.$event->id)->assertOk()
            ->assertSee('href="/events?location=winnipeg"', false)
            ->assertDontSee('href="/events?location=brandon"', false)
            ->assertSee('Brandon event scope fixture | Events in Brandon | CanadaMB Manitoba Community');
    }

    public function test_home_search_uses_real_site_scoped_get_routes_without_javascript(): void
    {
        $page = $this->get('https://canadamb.ca/?location=brandon')
            ->assertOk()
            ->assertSee('Search Brandon')
            ->assertSee('Visit BrandonMB — your CanadaMB account works there too.')
            ->assertDontSee('Explore by location')->assertDontSee('Browse once')
            ->assertSee('aria-label="Search your community"', false)
            ->assertSee('data-home-search-section="marketplace" action="/marketplace" method="get"', false)
            ->assertSee('data-home-search-section="businesses" action="/businesses" method="get"', false)
            ->assertSee('data-home-search-section="community" action="/community" method="get"', false)
            ->assertSee('data-home-search-section="jobs" action="/jobs" method="get"', false)
            ->assertSee('data-home-search-section="news" action="/news" method="get"', false)
            ->assertSee('data-home-search-section="events" action="/events" method="get"', false)
            ->assertSee('name="location" value="brandon"', false)
            ->assertSee('name="location" value="Brandon"', false)
            ->assertDontSee('data-home-search-section="real-estate"', false);
        $this->assertSame(4, substr_count($page->getContent(), 'name="radius"'));
        $this->get('https://canadamb.ca/?location=')->assertOk()->assertDontSee('name="radius"', false);

        $this->get('https://brandonmb.ca/')
            ->assertOk()
            ->assertSee('Search Brandon')
            ->assertSee('action="/marketplace" method="get"', false)
            ->assertSee('action="/community" method="get"', false)
            ->assertDontSee('name="location" value="brandon"', false)
            ->assertDontSee('name="radius"', false);
    }

    public function test_remembered_community_is_explicit_and_never_overrides_city_portal(): void
    {
        $this->post('https://canadamb.ca/communities/preference', ['location' => 'brandon'])
            ->assertRedirect('/?location=brandon')->assertCookie('canadamb_community', 'brandon');
        $this->withCookie('canadamb_community', 'brandon')
            ->get('https://canadamb.ca/')->assertRedirect('/?location=brandon');
        $this->get('https://canadamb.ca/?location=')->assertOk()->assertSee('Explore Manitoba');
        $this->get('https://canadamb.ca/?location=winnipeg')->assertOk()->assertSee('Explore Winnipeg');
        $this->get('https://canadamb.ca/communities?q=Brandon')->assertOk()
            ->assertSee('value="brandon" selected', false)->assertSee('Set location');
        $this->get('https://canadamb.ca/?location=winnipeg')->assertOk()->assertSee('href="/communities?browse=winnipeg"', false);
        $this->get('https://canadamb.ca/communities?browse=winnipeg')->assertOk()
            ->assertSee('value="winnipeg" selected', false)->assertSee('Saved location: Brandon')
            ->assertSee('href="/marketplace?location=winnipeg"', false)->assertCookieMissing('canadamb_community')
            ->assertSee('aria-label="Browse selected community"', false)
            ->assertSee('class="button button-outline" href="/jobs?location=Winnipeg">Jobs</a>', false)
            ->assertSee('class="button button-outline" href="/events?location=winnipeg">Events</a>', false);
        $this->get('https://canadamb.ca/communities?browse=')->assertOk()
            ->assertSee('value="" selected', false)->assertSee('Saved location: Brandon')
            ->assertSee('href="/marketplace?location="', false)->assertCookieMissing('canadamb_community')
            ->assertSee('class="button button-outline" href="/community?location=">Discussions</a>', false);
        $this->get('https://canadamb.ca/communities')->assertOk()->assertSee('value="brandon" selected', false)->assertDontSee('Saved location:');
        foreach (['marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'events', 'news'] as $module) {
            $this->get('https://canadamb.ca/'.$module.'?q=local')->assertRedirect('/'.$module.'?q=local&location=brandon');
            $this->get('https://canadamb.ca/'.$module.'?location=')->assertOk();
        }
        $this->get('https://canadamb.ca/jobs?q=local')->assertRedirect('/jobs?q=local&location=Brandon');
        $this->get('https://canadamb.ca/jobs?location=Winnipeg')->assertOk();

        $this->withCookie('canadamb_community', 'winnipeg')
            ->get('https://brandonmb.ca/')->assertOk()->assertSee('Explore Brandon');
        $this->get('https://brandonmb.ca/communities?browse=winnipeg')->assertOk()->assertSee('You are browsing BrandonMB')->assertDontSee('Saved location:')
            ->assertSee('href="/communities"', false)
            ->assertSee('class="button button-outline" href="/jobs">Jobs</a>', false)
            ->assertSee('class="button button-outline" href="/events">Events</a>', false)
            ->assertDontSee('class="button button-outline" href="/jobs?location=Winnipeg">Jobs</a>', false);
        $this->post('https://brandonmb.ca/communities/preference', ['location' => 'winnipeg'])->assertNotFound();

        $this->postJson('https://canadamb.ca/communities/preference', ['location' => 'not-a-real-community'])
            ->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->post('https://canadamb.ca/communities/preference', ['location' => ''])
            ->assertRedirect('/')->assertCookieExpired('canadamb_community');
    }

    public function test_quick_search_targets_the_current_enabled_section_and_keeps_community(): void
    {
        $this->get('https://canadamb.ca/jobs?location=Brandon&q=mechanic')
            ->assertOk()->assertSee('class="header-search" action="/jobs"', false)
            ->assertSee('class="site-drawer-search" action="/jobs"', false)
            ->assertSee('select name="location"', false)->assertSee('value="Brandon" selected', false)->assertSee('value="mechanic"', false);
        $this->get('https://canadamb.ca/news?location=brandon&q=council')
            ->assertOk()->assertSee('class="header-search" action="/news"', false)
            ->assertSee('class="site-drawer-search" action="/news"', false)
            ->assertSee('name="location" value="brandon"', false);
        $this->get('https://brandonmb.ca/business-updates')->assertOk()
            ->assertSee('class="header-search" action="/business-updates"', false);
    }

    public function test_community_search_escapes_wildcards_and_combines_words(): void
    {
        $this->getJson('https://canadamb.ca/api/v1/locations?q=BRAN%20DON')->assertOk()
            ->assertJsonFragment(['slug' => 'brandon']);
        $this->getJson('https://canadamb.ca/api/v1/locations?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('https://canadamb.ca/api/v1/locations?q=_')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('https://canadamb.ca/api/v1/locations?q=brandon%20notarealplace')->assertOk()->assertJsonCount(0, 'data');
        $this->get('https://canadamb.ca/communities?q=brandon')->assertOk()->assertSee('Browse CanadaMB by location')->assertDontSee('Find a community');
    }

    public function test_category_discovery_search_is_real_submission_not_a_dummy_button(): void
    {
        $this->get('https://canadamb.ca/marketplace')->assertOk()
            ->assertSee('class="market-quick-search" action="/marketplace" method="get"', false)
            ->assertSee('name="q"', false)
            ->assertSee('Search listings')
            ->assertSee('Real Estate')
            ->assertSee('href="/real-estate"', false)
            ->assertSee('Coming later');
    }

    public function test_temporary_province_wide_scope_survives_detail_navigation_without_changing_preference(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $thread = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Province-wide browsing fixture', 'category' => 'general',
            'body' => 'An approved discussion outside the remembered community.',
        ]);
        $thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
        $base = 'https://canadamb.ca';
        $url = '/community/'.$thread->id;
        $this->withCookie('canadamb_community', 'winnipeg')->get($base.'/community?location=')->assertOk()
            ->assertSee('href="'.$url.'?from_discussions%5Blocation%5D=&amp;browse="', false)->assertSee('href="/marketplace?location="', false)
            ->assertSee('name="location" value=""', false);
        $this->get($base.$url.'?browse=')->assertOk()->assertSee('href="/community?location="', false)
            ->assertSee('href="/community?category=general&amp;location="', false)->assertSee('href="/jobs?location="', false);
        $this->get($base.'/community?location=brandon')->assertOk()->assertSee('href="'.$url.'?from_discussions%5Blocation%5D=brandon&amp;browse=brandon"', false);
        $this->get($base.$url.'?from_discussions%5Blocation%5D=&browse=')->assertOk()->assertViewHas('browseReturn', '/community?location=')
            ->assertSee('href="/community?location="', false);
        $this->get($base.$url.'?from_discussions%5Blocation%5D=brandon&browse=brandon')->assertOk()->assertViewHas('browseReturn', '/community?location=brandon');
        $this->get($base.$url.'?browse=brandon')->assertOk()->assertSee('href="/jobs?location=Brandon"', false);
        $this->actingAs($author)->post($base.$url.'/follow?browse=')->assertRedirect($url.'?browse=');
        $this->delete($base.$url.'/follow?browse=brandon')->assertRedirect($url.'?browse=brandon');
        $reply = $thread->replies()->create(['author_id' => $author->id, 'body' => 'Approved scoped comment.']);
        $reply->forceFill(['status' => 'approved'])->save();
        $this->get($base.$url.'/replies/'.$reply->id.'?browse=')->assertRedirect($base.$url.'?browse=#reply-'.$reply->id);
        $this->get($base.'/account/replies/'.$reply->id.'/edit?from=discussion&browse=')->assertOk()
            ->assertSee('href="'.$url.'?browse=#discussion-replies"', false);
        $this->post($base.$url.'/replies?browse=', ['body' => 'A new scoped discussion reply.'])->assertRedirect($url.'?browse=');
        $this->get($base.'/community')->assertRedirect('/community?location=winnipeg');
        $this->get('https://brandonmb.ca'.$url.'?browse=winnipeg')->assertOk()->assertSee('href="/community"', false)
            ->assertDontSee('href="/community?location=winnipeg"', false);
    }
}
