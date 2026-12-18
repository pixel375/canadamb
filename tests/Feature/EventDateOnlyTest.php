<?php

namespace Tests\Feature;

use App\Models\CommunityEvent;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Tests\TestCase;

class EventDateOnlyTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            CommunityEvent::where('date_only', true)->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_event_radius_applies_to_list_calendar_export_and_detail_return(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-07 02:00:00', 'UTC'));
        $author = User::factory()->withLaunchTerms()->create();
        $near = null;
        foreach ([['elkhorn', 'Radius origin', 'approved'], ['virden', 'Radius nearby', 'approved'], ['brandon', 'Radius distant', 'approved'], ['virden', 'Radius pending', 'pending']] as [$slug, $title, $status]) {
            $event = CommunityEvent::create([
                'author_id' => $author->id, 'location_id' => Location::where('slug', $slug)->sole()->id,
                'title' => $title, 'body' => 'Synthetic event radius fixture.', 'category' => 'community',
                'venue' => 'Community hall', 'organizer' => 'Local club', 'starts_at' => $title === 'Radius nearby' ? '2026-03-08 16:00:00' : '2026-03-08 18:00:00',
            ]);
            $event->forceFill(['status' => $status])->save();
            if ($title === 'Radius nearby') {
                $near = $event;
            }
        }
        $base = 'https://canadamb.ca/events';
        $filters = ['location' => 'elkhorn', 'radius' => 50, 'month' => '2026-03'];
        $query = http_build_query($filters);
        $page = $this->get($base.'?'.$query)->assertOk()->assertSee('Radius nearby')->assertSee('Radius origin')->assertDontSee('Radius distant')->assertDontSee('Radius pending');
        $this->assertSame(2, $page->viewData('items')->total());
        $this->assertSame(['Radius nearby', 'Radius origin'], $page->viewData('items')->pluck('title')->all());
        $nearest = $this->get($base.'?'.$query.'&sort=nearest')->assertOk()->assertSee('Nearest first')->assertSee('active');
        $this->assertSame(['Radius origin', 'Radius nearby'], $nearest->viewData('items')->pluck('title')->all());
        $this->assertSame(['Radius nearby', 'Radius origin'], collect($nearest->viewData('agenda')['2026-03-08'])->pluck('title')->all());
        $this->get($base.'/calendar?'.$query.'&sort=nearest')->assertOk()->assertSeeInOrder(['Radius nearby', 'Radius origin']);
        $nearestReturn = $this->get($base.'/'.$near->id.'?'.http_build_query(['from_events' => $filters + ['sort' => 'nearest']]))->assertOk()->viewData('browseReturn');
        $this->assertStringContainsString('sort=nearest', $nearestReturn);
        $this->assertSame(2, $page->viewData('calendar')['2026-03-08']);
        $this->get($base.'/calendar?'.$query)->assertOk()->assertSee('Radius nearby')->assertDontSee('Radius distant')->assertDontSee('Radius pending');
        $returned = $this->get($base.'/'.$near->id.'?'.http_build_query(['from_events' => $filters]))->assertOk()->viewData('browseReturn');
        parse_str(parse_url($returned, PHP_URL_QUERY), $actual);
        $this->assertEquals($filters, $actual);
        $this->get($base.'?location=elkhorn')->assertOk()->assertDontSee('Radius nearby');
        $this->getJson($base.'?location=&radius=50')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->get('https://brandonmb.ca/events?location=elkhorn&radius=50')->assertOk()->assertSee('Radius distant')->assertDontSee('Radius nearby')->assertDontSee('name="radius"', false);
        $this->travelBack();
    }

    public function test_date_only_events_keep_calendar_dates_across_dst_and_mirrored_domains(): void
    {
        $this->travelTo('2026-03-01 12:00:00');
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $base = 'https://brandonmb.ca';
        $data = ['title' => 'Date-only community fixture', 'body' => 'A community event without a known start time.',
            'category' => 'community', 'venue' => 'Community hall', 'organizer' => 'Local club', 'starts_on' => '2026-03-08'];
        $this->actingAs($member)->post($base.'/events', $data)->assertNotFound();
        config(['network.event_date_only' => true, 'network.recurring_events' => true]);
        $this->get($base.'/community/new?type=event')->assertOk()->assertSee('Start time (optional)');
        $this->post($base.'/events', $data + ['end_time' => '12:00'])->assertSessionHasErrors('ends_at');
        $this->post($base.'/events', $data + ['ends_on' => '2026-03-07'])->assertSessionHasErrors('ends_at');
        $this->post($base.'/events', $data + ['repeat' => 'weekly', 'occurrences' => 2])->assertRedirect()->assertSessionHasNoErrors();
        $events = CommunityEvent::orderBy('starts_at')->get();
        $this->assertCount(2, $events);
        $event = $events[0];
        $this->assertTrue($event->isDateOnly());
        $this->assertSame('2026-03-08 06:00:00', $event->starts_at);
        $this->assertSame('2026-03-09 05:00:00', $event->ends_at);
        $this->assertSame('2026-03-15', $events[1]->startInput());
        $this->assertSame('2026-03-15', $events[1]->endInput());
        $path = '/events/'.$event->id;
        $this->get($base.$path)->assertNotFound();
        $this->get($base.'/account/events/'.$event->id.'/edit')->assertOk()->assertSee('Start time (optional)');
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/events/'.$event->id, ['action' => 'approve', 'version' => $event->fresh()->contentVersion()])->assertRedirect();
        foreach ([$base, 'https://canadamb.ca'] as $host) {
            $this->get($host.$path)->assertOk()->assertSee('Time not specified')->assertDontSee('12:00 am');
            $this->get($host.$path.'/calendar')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('DTSTART;VALUE=DATE:20260308')->assertSee('DTEND;VALUE=DATE:20260309')->assertDontSee('DTSTART:');
            $this->get($host.$path.'/calendar?reminder=60')->assertOk()->assertDontSee('BEGIN:VALARM');
        }
        $this->get($base.'/events?day=2026-03-08')->assertOk()->assertSee($event->title);
        $this->get($base.'/events?day=2026-03-09')->assertOk()->assertDontSee($event->title);
        $this->travelTo('2026-03-08 20:00:00');
        $this->get($base.'/events')->assertOk()->assertSee($event->title);
        $this->travelTo('2026-03-09 05:00:01');
        $this->get($base.'/events')->assertOk()->assertDontSee($event->title);
        $this->actingAs($member)->post($base.'/account/events/shift-selected', [
            'events' => [$events[1]->id], 'versions' => [$events[1]->id => $events[1]->contentVersion()], 'days' => 1, 'confirm_shift' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-03-16', $events[1]->fresh()->startInput());
        config(['network.event_date_only' => false]);
        $this->get($base.$path)->assertOk()->assertSee('Time not specified');
        $this->get($base.$path.'/calendar')->assertOk()->assertSee('DTSTART;VALUE=DATE:20260308');
        $this->get($base.'/account/events/'.$events[1]->id.'/edit')->assertConflict();
        $this->post($base.'/account/events/revise-selected', [
            'events' => [$events[1]->id], 'versions' => [$events[1]->id => $events[1]->fresh()->contentVersion()],
            'field' => 'venue', 'value' => 'Another hall', 'confirm_update' => 1,
        ])->assertConflict();
        $this->assertSame('Community hall', $events[1]->fresh()->venue);
    }

    public function test_local_weekend_and_seven_day_discovery_preserve_filtered_return(): void
    {
        // UTC Saturday is still Friday in Manitoba, before the DST change.
        $this->travelTo(CarbonImmutable::parse('2026-03-07 02:00:00', 'UTC'));
        config(['network.event_date_only' => true]);
        $author = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $make = function (string $title, string $start, ?string $end = null, bool $dateOnly = false, ?Location $place = null) use ($author, $brandon) {
            $event = CommunityEvent::create([
                'author_id' => $author->id, 'location_id' => ($place ?? $brandon)->id,
                'title' => 'Discovery '.$title, 'body' => 'Synthetic event discovery fixture.',
                'category' => 'community', 'venue' => 'Community hall', 'organizer' => 'Local club',
                'starts_at' => $start, 'ends_at' => $end, 'date_only' => $dateOnly,
            ]);
            $event->forceFill(['status' => 'approved'])->save();

            return $event;
        };
        $friday = $make('Friday evening', '2026-03-07 03:00:00');
        $saturday = $make('Saturday date only', '2026-03-07 06:00:00', '2026-03-08 06:00:00', true);
        $sunday = $make('Sunday date only', '2026-03-08 06:00:00', '2026-03-09 05:00:00', true);
        $monday = $make('Monday midnight', '2026-03-09 05:00:00');
        $edge = $make('Seven day boundary', '2026-03-13 05:00:00');
        $other = $make('Winnipeg Saturday', '2026-03-07 18:00:00', null, false, $winnipeg);

        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $scope = $host === 'https://canadamb.ca' ? ['location' => 'brandon'] : [];
            $filters = ['period' => 'weekend', 'q' => 'Discovery', 'category' => 'community'] + $scope;
            $response = $this->get($host.'/events?'.http_build_query($filters))->assertOk();
            $this->assertEquals([$saturday->id, $sunday->id], $response->viewData('items')->pluck('id')->all());
            $response->assertSee('Date only · Time not specified');
            $detail = $host.'/events/'.$saturday->id.'?'.http_build_query(['from_events' => $filters]);
            $returned = $this->get($detail)->assertOk()->assertSee('Back to results')->viewData('browseReturn');
            parse_str(parse_url($returned, PHP_URL_QUERY), $actual);
            $this->assertEquals($filters, $actual);
            $week = $this->get($host.'/events?'.http_build_query(['period' => 'week'] + $scope))->assertOk();
            $this->assertEquals([$friday->id, $saturday->id, $sunday->id, $monday->id], $week->viewData('items')->pluck('id')->all());
            $this->get($host.'/events?'.http_build_query(['period' => 'weekend', 'q' => 'No discovery fixture matches'] + $scope))->assertOk()->assertSee('No upcoming events match these filters.');
        }
        $this->assertContains($other->id, $this->get('https://canadamb.ca/events?period=weekend&location=')->assertOk()->viewData('items')->pluck('id')->all());
        $this->assertNotContains($edge->id, $this->get('https://canadamb.ca/events?period=week')->assertOk()->viewData('items')->pluck('id')->all());
        $this->travelTo(CarbonImmutable::parse('2026-03-08 18:00:00', 'UTC'));
        $this->assertEquals([$sunday->id], $this->get('https://canadamb.ca/events?period=weekend')->assertOk()->viewData('items')->pluck('id')->all());
        $this->travelBack();
    }
}
