<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoveToManitobaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_resource_preview_respects_existing_private_access_and_both_hosts(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])->get('https://'.$host.'/move-to-manitoba')->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
            $this->get('https://'.$host.'/')->assertOk()
                ->assertSee('href="/move-to-manitoba" class="home-explore-link"', false)
                ->assertSee('Immigration and newcomer resources')->assertDontSee('id="move-home-title"', false);
            $this->get('https://'.$host.'/move-to-manitoba')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('Move to Manitoba')->assertSee('href="/move-to-manitoba/countries/india"', false);
            $this->get('https://'.$host.'/move-to-manitoba/countries/india')->assertOk()->assertSee('Moving from India')
                ->assertSee('href="https://canadamb.ca/move-to-manitoba/countries/india"', false)
                ->assertSee('Country-specific police certificate instructions');
            foreach (['pathways', 'pathways/skilled-worker-overseas', 'contacts', 'prepare', 'settle'] as $path) {
                $this->get('https://'.$host.'/move-to-manitoba/'.$path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
        }
        config(['network.prelaunch' => false]);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/move-to-manitoba')->assertNotFound();
            $this->get('https://'.$host.'/move-to-manitoba/countries/india')->assertNotFound();
            $this->get('https://'.$host.'/')->assertOk()->assertDontSee('href="/move-to-manitoba"', false);
            $this->get('https://'.$host.'/sitemap.xml')->assertOk()->assertDontSee('/move-to-manitoba');
        }
    }

    public function test_newcomer_discussions_reuse_moderated_threads_and_preserve_portal_scope(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $main = 'https://canadamb.ca';
        $local = 'https://brandonmb.ca';
        $path = '/move-to-manitoba/discussions';
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();

        $this->get($main.'/move-to-manitoba')->assertSee('href="'.$path.'"', false);
        $this->get($local.$path)->assertOk()->assertSee('Showing newcomer discussions for Brandon');
        $this->actingAs($member)->get($main.'/community/new?category=newcomers&location=')->assertOk()
            ->assertSee('Back to newcomer discussions')->assertSee('Province-wide discussion')->assertSee('Never post passport numbers');
        $input = ['title' => 'Planning a move from abroad', 'body' => 'I am researching relocation and want to ask about everyday life.', 'category' => 'newcomers'];
        $this->post($main.'/community', $input)->assertRedirect($path);
        $thread = CommunityThread::sole();
        $this->assertNull($thread->location_id);
        $this->assertSame('pending', $thread->status);
        $this->get($main.$path)->assertDontSee($input['title']);
        $this->actingAs($admin)->post($main.'/admin/community/threads/'.$thread->id, ['action' => 'approve', 'version' => $thread->contentVersion()])->assertRedirect();

        foreach ([[$brandon->id, 'Brandon newcomer question', 'newcomers', 'approved'], [$winnipeg->id, 'Winnipeg newcomer question', 'newcomers', 'approved'], [null, 'Private pending newcomer question', 'newcomers', 'pending'], [null, 'Unrelated general discussion', 'general', 'approved']] as [$location, $title, $category, $status]) {
            CommunityThread::create(['author_id' => $member->id, 'location_id' => $location, 'title' => $title, 'body' => 'A discussion fixture with enough content.', 'category' => $category])->forceFill(['status' => $status])->save();
        }
        auth()->logout();
        $this->get($main.$path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee($input['title'])->assertSee('Brandon newcomer question')->assertSee('Winnipeg newcomer question')
            ->assertDontSee('Private pending newcomer question')->assertDontSee('Unrelated general discussion');
        $this->get($local.$path.'?location=winnipeg')->assertOk()->assertSee('Brandon newcomer question')
            ->assertDontSee('Winnipeg newcomer question')->assertDontSee($input['title']);
        $this->get($main.$path.'?q=abroad')->assertOk()->assertSee($input['title'])->assertDontSee('Brandon newcomer question');
        $this->get($main.$path.'?location=brandon')->assertOk()->assertSee('Brandon newcomer question')->assertDontSee($input['title']);
        $this->get($main.'/community/'.$thread->id)->assertOk()->assertSee('Community experiences, not official immigration advice.');
        $this->get($local.'/community/'.$thread->id)->assertNotFound();
        config(['network.prelaunch' => false]);
        $this->get($main.$path)->assertNotFound();
    }

    public function test_country_specific_sources_and_expired_office_snapshots(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travelTo('2026-11-28 18:00:00 UTC');
        $base = 'https://canadamb.ca/move-to-manitoba/countries/';
        foreach (array_keys(config('newcomers.countries')) as $slug) {
            $this->get($base.$slug)->assertOk()->assertSee('police-certificates/how/'.$slug.'.html', false)
                ->assertSee(config('newcomers.countries.'.$slug.'.office'))
                ->assertSee(config('newcomers.countries.'.$slug.'.vac_cities.0'));
        }
        $this->get($base.'nigeria')->assertOk()->assertSee('Temporary residents: Nairobi, Kenya; permanent residents: Accra, Ghana');
        $this->get('https://canadamb.ca/move-to-manitoba?q=UK')->assertOk()->assertSee('href="/move-to-manitoba/countries/united-kingdom"', false);
        $this->get($base.'russia')->assertOk()->assertSee('Service restriction:')->assertSee('do not accept passports or documents');
        $this->travelTo('2026-12-05 18:00:00 UTC');
        $this->get($base.'germany')->assertOk()->assertDontSee('Vienna, Austria')
            ->assertSee('The stored office listing is due for review')->assertSee('Check the current IRCC visa-office directory')
            ->assertDontSee('Düsseldorf')->assertSee('Stored centre information is unavailable or due for review');
        $this->get($base.'russia')->assertOk()->assertDontSee('Service restriction:')->assertSee('Find current visa application centres and service notices');
    }

    public function test_preparation_and_settlement_journeys_link_to_authorities(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/move-to-manitoba/prepare')->assertOk()
                ->assertSee('Research your options')->assertSee('Official immigration application fees')
                ->assertSee('Prepare to cross the border as a newcomer');
            $this->get('https://'.$host.'/move-to-manitoba/settle')->assertOk()
                ->assertSee('Apply for a Social Insurance Number')->assertSee('Register for a Manitoba Health Card')
                ->assertSee('Residential Tenancies Branch')->assertSee('Taxes and benefits for newcomers');
        }
        foreach (config('newcomers.journeys') as $journey) {
            foreach ($journey as $step) {
                foreach ($step['sources'] as $id) {
                    $this->assertArrayHasKey($id, config('newcomers.sources'));
                }
            }
        }
    }

    public function test_country_search_and_unverified_directory_fallback_are_explicit(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $base = 'https://canadamb.ca/move-to-manitoba';
        $this->get($base.'?q=Deutschland')->assertOk()->assertSee('href="/move-to-manitoba/countries/germany"', false)->assertDontSee('href="/move-to-manitoba/countries/india"', false);
        $this->get($base.'?q=0')->assertOk()->assertSee('No matching pilot country')->assertSee('browse the official worldwide country and territory directory');
        $this->get($base.'?q%5B%5D=bad')->assertStatus(400);
        $this->get($base.'/countries/united-states')->assertOk()->assertSee('Government of Canada offices in United States')
            ->assertSee('police-certificates/how/united-states.html', false);
        config(['newcomers.countries.united-states.mission' => null]);
        $this->get($base.'/countries/united-states')->assertOk()->assertSee('A country-specific mission link has not been verified yet');
        $this->get($base.'/countries/unknown')->assertNotFound();
        $this->get($base.'/pathways/unknown')->assertNotFound();
    }
}
