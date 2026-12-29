<?php

namespace Tests\Feature;

use App\Models\CommunityEvent;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventSeriesTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_individual_rescheduling_preserves_wall_time_and_rejects_duplicates(): void
    {
        $this->travelTo('2026-02-25 12:00:00');
        config(['network.recurring_events' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $this->actingAs($member)->post('https://brandonmb.ca/events', ['title' => 'Club shift', 'body' => 'A recurring club meeting.', 'category' => 'community',
            'venue' => 'Hall', 'organizer' => 'Club', 'starts_at' => '2026-03-01T10:00', 'ends_at' => '2026-03-01T11:00', 'repeat' => 'weekly', 'occurrences' => 3])->assertRedirect()->assertSessionHasNoErrors();
        $events = CommunityEvent::orderBy('starts_at')->get();
        $this->post('https://brandonmb.ca/account/events/shift-selected')->assertNotFound();
        $data = ['title' => 'Club shift', 'body' => 'A recurring club meeting.', 'category' => 'community',
            'venue' => 'Hall', 'organizer' => 'Club', 'version' => $events[0]->contentVersion()];
        $url = 'https://brandonmb.ca/account/events/'.$events[0]->id;
        $this->put($url, $data + ['starts_at' => '2026-03-08T10:00', 'ends_at' => '2026-03-08T11:00'])
            ->assertSessionHasErrors('starts_at');
        $this->assertSame('2026-03-01', $events[0]->fresh()->localStart()->toDateString());
        $updated = $data + ['starts_at' => '2026-03-07T10:00', 'ends_at' => '2026-03-07T11:00'];
        $this->put($url, $updated)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('2026-03-07 10:00', $events[0]->fresh()->localStart()->format('Y-m-d H:i'));
        $this->assertSame('2026-03-08 11:00', $events[1]->fresh()->localEnd()->format('Y-m-d H:i'));
        $this->assertSame('2026-03-15', $events[2]->fresh()->localStart()->toDateString());
        $this->put($url, $updated)->assertSessionHasErrors('version');
        $this->get('https://canadamb.ca/account/events?category=community&reference='.$events[0]->id.'&q=Club')->assertOk()->assertSee('1 event found');
        $this->get('https://canadamb.ca/account/events?category=arts')->assertOk()->assertDontSee('Club shift');
        $this->travelTo('2026-03-08 08:00:00');
        $this->get('https://brandonmb.ca/account/events?sort=past')->assertOk()->assertSee('1 event found');
        $this->get('https://brandonmb.ca/account/events?sort=upcoming')->assertOk()->assertSee('2 events found');
    }

    public function test_bounded_repeat_preserves_local_time_and_exports_only_approved_occurrences(): void
    {
        $this->travelTo('2026-02-25 12:00:00');
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $url = 'https://brandonmb.ca/events';
        $input = ['title' => 'Weekly club, meeting', 'body' => "Agenda\nBEGIN:VEVENT", 'category' => 'community',
            'venue' => 'Club hall', 'organizer' => 'Local club', 'starts_at' => '2026-03-01T10:00',
            'ends_at' => '2026-03-01T11:00', 'repeat' => 'weekly', 'occurrences' => 3];
        $this->actingAs($member)->post($url, $input)->assertNotFound();
        config(['network.recurring_events' => true]);
        $this->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
        $events = CommunityEvent::orderBy('starts_at')->get();
        $this->assertCount(3, $events);
        $this->assertSame(['10:00', '10:00', '10:00'], $events->map(fn ($event) => $event->localStart()->format('H:i'))->all());
        $this->assertNotSame($events[0]->localStart()->offset, $events[1]->localStart()->offset);
        $this->post($url, $input)->assertSessionHasErrors('starts_at');
        $this->assertDatabaseCount('community_events', 3);
        $file = $url.'/'.$events[0]->id.'/calendar';
        $this->get($file)->assertNotFound();
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/events/'.$events[0]->id, ['action' => 'approve', 'version' => $events[0]->fresh()->contentVersion()])->assertRedirect();
        $this->get($file)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')
            ->assertSee('SUMMARY:Weekly club\\, meeting', false)->assertSee('DESCRIPTION:Agenda\\nBEGIN:VEVENT', false);
        $this->get($url.'?month=2026-03')->assertOk()->assertSee('Day-by-day agenda')->assertSee('Weekly club, meeting')->assertSee('Download matching events');
        $this->get($url.'/calendar?month=2026-03&q=Weekly')->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')
            ->assertSee('UID:event-'.$events[0]->id.'@canadamb.ca')->assertDontSee('UID:event-'.$events[1]->id.'@canadamb.ca');
        $this->get($url.'/calendar?month=2026-04')->assertOk()->assertDontSee('BEGIN:VEVENT');
        $this->get($url.'/calendar?month=2026-03&day=2026-04-01')->assertRedirect('/events')->assertSessionHasErrors('day');
        $this->getJson($url.'/calendar?month=2026-03&day=2026-04-01')->assertUnprocessable()->assertJsonValidationErrors('day');
        $this->actingAs($member)->post('https://brandonmb.ca/account/events/'.$events[0]->id.'/cancel', ['version' => $events[0]->fresh()->contentVersion()])->assertRedirect();
        $this->get($file)->assertNotFound();
        $this->get($url.'/calendar?month=2026-03')->assertOk()->assertDontSee('BEGIN:VEVENT');
        $this->get('https://brandonmb.ca/events/new?reuse='.$events[1]->id)->assertRedirect('/community/new?type=event&reuse='.$events[1]->id);
        $this->get('https://brandonmb.ca/community/new?type=event&reuse='.$events[1]->id)->assertOk()->assertSee('Weekly club, meeting')->assertSee('Choose new dates. Your original event stays unchanged.');
        $this->post($url, array_replace($input, ['title' => 'Invalid DST series', 'starts_at' => '2026-03-01T02:30', 'ends_at' => '2026-03-01T04:00']))->assertSessionHasErrors('starts_at');
        $this->assertDatabaseCount('community_events', 3);
        $other = User::factory()->withLaunchTerms()->create();
        $this->actingAs($other)->get('https://brandonmb.ca/community/new?type=event&reuse='.$events[1]->id)->assertNotFound();
        $path = 'https://brandonmb.ca/account/events/'.$events[1]->id.'/cancel';
        $version = $events[1]->fresh()->contentVersion();
        $this->post($path, ['version' => $version])->assertNotFound();
        $this->actingAs($member)->get('https://brandonmb.ca/account/events')->assertOk()
            ->assertSee('Delete event?')->assertDontSee('Update shared event details');
        $this->post($path, ['version' => str_repeat('0', 64)])->assertSessionHasErrors('version');
        $this->post($path, ['version' => $version])->assertRedirect('/account/events')->assertSessionHas('status', 'Event deleted.');
        $this->assertSame('withdrawn', $events[1]->fresh()->status);
        $this->assertSame('pending', $events[2]->fresh()->status);
        $this->assertDatabaseCount('community_events', 3);
    }
}
