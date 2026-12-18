<?php

namespace Tests\Feature;

use App\Models\CommunityEvent;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EventEditingTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_event_pagination_preserves_explicit_province_scope_and_validated_filters(): void
    {
        $this->travelTo('2026-02-25 12:00:00');
        $owner = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        for ($i = 1; $i <= 25; $i++) {
            $event = CommunityEvent::create(['author_id' => $owner->id, 'location_id' => $i === 25 ? $winnipeg : $brandon,
                'title' => 'Pagination event '.$i, 'body' => 'A local community meeting.', 'category' => 'community',
                'organizer' => 'Local club', 'venue' => 'Club hall', 'starts_at' => '2026-03-01 16:00:00']);
            $event->forceFill(['status' => 'approved'])->save();
        }

        $page = $this->withCookie('canadamb_community', 'brandon')
            ->get('https://canadamb.ca/events?location=&q=Pagination&extra=discard')->assertOk();
        $next = $page->viewData('items')->nextPageUrl();
        $this->assertNotNull($next);
        $this->assertStringContainsString('location=', $next);
        $this->assertStringContainsString('q=Pagination', $next);
        $this->assertStringNotContainsString('extra=', $next);
        $this->get($next)->assertOk()->assertSee('Pagination event 25');
        $this->get('https://brandonmb.ca/events?location=winnipeg&q=Pagination')->assertOk()->assertDontSee('Pagination event 25');
    }

    public function test_selected_day_opens_its_own_calendar_month_and_local_scope_ignores_foreign_filters(): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $owner = User::factory()->withLaunchTerms()->create();
        foreach (['brandon', 'winnipeg'] as $slug) {
            CommunityEvent::create(['author_id' => $owner->id, 'location_id' => Location::where('slug', $slug)->sole()->id,
                'title' => ucfirst($slug).' future calendar fixture', 'body' => 'A local event on a future date.',
                'category' => 'community', 'organizer' => 'Local club', 'venue' => 'Club hall', 'starts_at' => '2026-12-15 16:00:00'])
                ->forceFill(['status' => 'approved'])->save();
        }
        $local = 'https://brandonmb.ca/events';
        $this->get($local.'?day=2026-12-15&location%5B%5D=invalid')->assertOk()
            ->assertSee('href="/events?day=2026-12-15&amp;month=2026-12"', false)
            ->assertSee('Brandon future calendar fixture')->assertDontSee('Winnipeg future calendar fixture');
        $this->get($local.'?day=2026-12-15&month=2026-12')->assertOk()
            ->assertSee('December 2026')->assertSee('Brandon future calendar fixture')->assertDontSee('Winnipeg future calendar fixture');
        $this->get($local.'/calendar?day=2026-12-15&location=invalid')->assertOk()
            ->assertSee('Brandon future calendar fixture')->assertDontSee('Winnipeg future calendar fixture');
        $this->getJson('https://canadamb.ca/events?location=invalid')->assertUnprocessable()->assertJsonValidationErrors('location');
    }

    public function test_cancellation_matches_calendar_end_boundary_and_batch_is_atomic(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 16:00:00', 'UTC'));
        $owner = User::factory()->withLaunchTerms()->create();
        $place = Location::where('slug', 'brandon')->sole();
        $ended = CommunityEvent::create(['author_id' => $owner->id, 'location_id' => $place->id,
            'title' => 'Ended boundary fixture', 'body' => 'A finished community meeting.', 'category' => 'community',
            'organizer' => 'Local club', 'venue' => 'Club hall', 'starts_at' => '2026-03-01 15:00:00', 'ends_at' => '2026-03-01 16:00:00']);
        $ended->forceFill(['status' => 'approved'])->save();
        $ongoing = $ended->replicate();
        $ongoing->forceFill(['title' => 'Ongoing boundary fixture', 'ends_at' => '2026-03-01 17:00:00'])->save();
        $instant = $ended->replicate();
        $instant->forceFill(['title' => 'Instant boundary fixture', 'starts_at' => '2026-03-01 16:00:00', 'ends_at' => null])->save();
        $base = 'https://brandonmb.ca';
        $this->actingAs($owner)->get($base.'/events/calendar')->assertOk()
            ->assertDontSee('Ended boundary fixture')->assertSee('Ongoing boundary fixture')->assertSee('Instant boundary fixture');
        $this->get($base.'/account/events')->assertOk()
            ->assertDontSee('action="/account/events/'.$ended->id.'/cancel"', false)
            ->assertSee('action="/account/events/'.$ongoing->id.'/cancel"', false);
        $this->post($base.'/account/events/'.$ended->id.'/cancel', ['version' => $ended->contentVersion()])->assertConflict();
        $this->post($base.'/account/events/cancel-selected', ['events' => [$ongoing->id, $ended->id],
            'versions' => [$ongoing->id => $ongoing->contentVersion(), $ended->id => $ended->contentVersion()], 'confirm_cancel' => '1'])->assertConflict();
        $this->assertSame('approved', $ongoing->fresh()->status);
        $this->post($base.'/account/events/cancel-selected', ['events' => [$ongoing->id, $instant->id],
            'versions' => [$ongoing->id => $ongoing->contentVersion(), $instant->id => $instant->contentVersion()], 'confirm_cancel' => '1'])->assertRedirect();
        $this->assertSame('cancelled', $ongoing->fresh()->status);
        $this->assertSame('cancelled', $instant->fresh()->status);
        $this->assertSame('approved', $ended->fresh()->status);
        $this->get($base.'/events/calendar')->assertOk()->assertDontSee('BEGIN:VEVENT');
    }

    public function test_calendar_export_caps_results_and_excludes_unpublished_and_foreign_events(): void
    {
        $this->travelTo('2026-02-25 12:00:00');
        $owner = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $base = 'https://brandonmb.ca/events';
        for ($i = 1; $i <= 53; $i++) {
            $event = CommunityEvent::create(['author_id' => $owner->id, 'location_id' => $brandon,
                'title' => 'Export fixture '.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'body' => 'A public calendar export fixture.',
                'category' => 'community', 'organizer' => 'Local club', 'venue' => 'Club hall', 'starts_at' => '2026-03-01 16:00:00']);
            $event->forceFill(['status' => 'approved'])->save();
        }
        foreach (['pending' => $brandon, 'cancelled' => $brandon, 'approved' => $winnipeg] as $status => $place) {
            CommunityEvent::create(['author_id' => $owner->id, 'location_id' => $place,
                'title' => 'Excluded fixture '.$status, 'body' => 'A separate calendar fixture.',
                'category' => 'community', 'organizer' => 'Local club', 'venue' => 'Club hall', 'starts_at' => '2026-03-01 15:00:00'])
                ->forceFill(['status' => $status])->save();
        }
        $response = $this->get($base.'/calendar?month=2026-03')->assertOk()
            ->assertSee('Export fixture 01')->assertSee('Export fixture 50')->assertDontSee('Export fixture 51')->assertDontSee('Excluded fixture');
        $this->assertSame(50, substr_count($response->getContent(), 'BEGIN:VEVENT'));
        $this->get($base.'?month=2026-03')->assertOk()->assertSee('50 of 53 events, earliest first');
    }

    public function test_event_corrections_preserve_identity_and_require_fresh_moderation(): void
    {
        $this->travelTo('2026-02-25 12:00:00');
        $owner = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $event = CommunityEvent::create(['author_id' => $owner->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Community meetup', 'body' => 'A local community meeting.', 'category' => 'community',
            'organizer' => 'Local club', 'venue' => 'Club hall', 'starts_at' => '2026-03-01 16:00:00']);
        $event->forceFill(['status' => 'approved'])->save();
        $path = 'https://brandonmb.ca/account/events/'.$event->id;
        $review = 'https://canadamb.ca/admin/community/events/'.$event->id;
        $public = 'https://brandonmb.ca/events/'.$event->id;
        $data = ['title' => $event->title, 'body' => $event->body, 'category' => $event->category,
            'organizer' => $event->organizer, 'venue' => $event->venue, 'starts_at' => '2026-03-01T10:00', 'version' => $event->contentVersion()];
        $this->actingAs(User::factory()->withLaunchTerms()->create())->get($path.'/edit')->assertNotFound();
        $this->post($path.'/cancel')->assertNotFound();
        $this->put($path, [])->assertNotFound();
        $this->actingAs($owner)->get($path.'/edit?return_filters%5Bq%5D=0&return_filters%5Bsort%5D=upcoming')->assertOk()->assertSee('Community meetup')
            ->assertSee('href="/account/events?q=0&amp;sort=upcoming"', false)
            ->assertSee('name="return_filters[q]" value="0"', false);
        $this->put($path, $data + ['return_filters' => ['q' => '0', 'sort' => 'upcoming']])->assertRedirect('/account/events?q=0&sort=upcoming')->assertSessionHasNoErrors()->assertSessionHas('status', 'No changes. Your event status is unchanged.');
        $network = 'https://canadamb.ca/account/events';
        $this->withCookie('canadamb_community', 'winnipeg')->get($network.'?browse=elkhorn')->assertOk()
            ->assertSee('Community meetup')->assertSee('name="browse" value="elkhorn"', false)
            ->assertSee('href="/account/events/'.$event->id.'/edit?browse=elkhorn"', false);
        $this->put($network.'/'.$event->id.'?browse=elkhorn', $data + ['return_filters' => ['q' => '0', 'sort' => 'upcoming']])
            ->assertRedirect('/account/events?q=0&sort=upcoming&browse=elkhorn')->assertSessionHas('status', 'No changes. Your event status is unchanged.');
        $this->assertSame('approved', $event->fresh()->status);
        $changed = array_replace($data, ['venue' => 'New venue']);
        $this->put($path, $changed)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('pending', $event->fresh()->status);
        $this->get($public)->assertNotFound();
        $this->put($path, $changed)->assertSessionHasErrors('version');
        $this->get($path.'/edit')->assertOk()->assertSee('This event or its linked discussion changed.')
            ->assertSee('href="/account/events/'.$event->id.'/edit"', false);
        $this->actingAs($admin)->post($review, ['action' => 'approve', 'version' => $data['version']])->assertSessionHasErrors('version');
        $this->post($review, ['action' => 'approve', 'version' => $event->fresh()->contentVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($public)->assertOk()->assertSee('New venue');
        $this->assertDatabaseCount('community_events', 1);
        $this->actingAs($owner)->post($path.'/cancel', ['version' => $data['version']])->assertSessionHasErrors('version');
        $this->assertSame('approved', $event->fresh()->status);
        $past = $event->replicate();
        $past->forceFill(['title' => 'Past community meetup', 'starts_at' => '2026-02-01 16:00:00'])->save();
        $this->get('https://brandonmb.ca/account/events')->assertOk()->assertSee('Past community meetup');
        $this->get('https://brandonmb.ca/account/events?sort=upcoming')->assertOk()->assertSee('Community meetup')->assertDontSee('Past community meetup');
        $this->post('https://brandonmb.ca/account/events/'.$past->id.'/cancel')->assertConflict();
        $this->put('https://brandonmb.ca/account/events/'.$past->id, [])->assertConflict();
    }
}
