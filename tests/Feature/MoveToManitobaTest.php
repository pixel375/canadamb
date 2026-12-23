<?php

namespace Tests\Feature;

use App\Models\CommunityReply;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\NewcomerEditorialState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
                ->assertDontSee('href="/move-to-manitoba" class="home-explore-link"', false)
                ->assertSee('href="/move-to-manitoba">Move to Manitoba</a>', false)->assertDontSee('id="move-home-title"', false);
            $this->get('https://'.$host.'/move-to-manitoba')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('Move to Manitoba')->assertSee('href="/move-to-manitoba/countries/india"', false);
            $this->get('https://'.$host.'/move-to-manitoba/countries/india')->assertOk()->assertSee('Moving from India')
                ->assertSee('href="https://canadamb.ca/move-to-manitoba/countries/india"', false)
                ->assertSee('Country-specific police certificate instructions')
                ->assertSee('href="/move-to-manitoba/discussions?q=India"', false)
                ->assertSee('Search conversations mentioning India');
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
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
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
        $reader = User::factory()->withLaunchTerms()->create();
        $this->actingAs($reader)->post($local.'/community/'.$thread->id.'/follow')->assertNotFound();
        $this->post($main.'/community/'.$thread->id.'/follow')->assertRedirect();
        $this->post($local.'/community/'.$thread->id.'/replies', ['body' => 'Cross-portal reply must be blocked.'])->assertNotFound();
        $this->post($main.'/community/'.$thread->id.'/replies', ['body' => 'An independent newcomer reply for review.'])->assertRedirect()->assertSessionHasNoErrors();
        $reply = CommunityReply::where('thread_id', $thread->id)->sole();
        $this->assertSame('pending', $reply->status);
        $this->actingAs($admin)->post($main.'/admin/community/replies/'.$reply->id, ['action' => 'approve', 'version' => $reply->contentVersion()])->assertRedirect();
        $this->actingAs($reader)->get($main.'/community/'.$thread->id)->assertSee('An independent newcomer reply for review.');
        $this->get($main.$path.'?topics=following')->assertOk()->assertSee($input['title']);
        $this->get($main.'/move-to-manitoba/pathways/skilled-worker-overseas')->assertOk()
            ->assertSee('href="/move-to-manitoba/discussions?q=Skilled%20Worker%20Overseas"', false);
        config(['network.prelaunch' => false]);
        $this->get($main.$path)->assertNotFound();
    }

    public function test_newcomer_search_shortcuts_never_expand_public_or_portal_scope(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $member = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        foreach ([
            [null, 'Province India housing', 'newcomers', 'approved'],
            [$brandon->id, 'Brandon India rent', 'newcomers', 'approved'],
            [$winnipeg->id, 'Winnipeg India apartment', 'newcomers', 'approved'],
            [$brandon->id, 'Hidden India housing', 'newcomers', 'pending'],
            [$brandon->id, 'Unrelated India housing', 'general', 'approved'],
            [$brandon->id, 'Brandon India employment', 'newcomers', 'approved'],
            [$brandon->id, 'Brandon Japan rent', 'newcomers', 'approved'],
        ] as [$location, $title, $category, $status]) {
            CommunityThread::create(['author_id' => $member->id, 'location_id' => $location, 'title' => $title, 'body' => 'Question for other members about moving.', 'category' => $category])->forceFill(['status' => $status])->save();
        }
        $path = '/move-to-manitoba/discussions?country=IN&subject=housing';
        $this->get('https://canadamb.ca'.$path)->assertOk()->assertSee('Province India housing')->assertSee('Brandon India rent')->assertSee('Winnipeg India apartment')
            ->assertDontSee('Hidden India housing')->assertDontSee('Unrelated India housing')->assertDontSee('Brandon India employment')->assertDontSee('Brandon Japan rent');
        $this->get('https://brandonmb.ca'.$path.'&scope=province&location=winnipeg')->assertOk()
            ->assertSee('Brandon India rent')->assertDontSee('Province India housing')->assertDontSee('Winnipeg India apartment');
        $this->get('https://canadamb.ca'.$path.'&scope=province')->assertOk()->assertSee('Province India housing')->assertDontSee('Brandon India rent');
        $this->getJson('https://canadamb.ca'.$path.'&scope=province&location=brandon')->assertUnprocessable();
        $this->getJson('https://canadamb.ca/move-to-manitoba/discussions?country=XX')->assertUnprocessable();
        $this->getJson('https://canadamb.ca/move-to-manitoba/discussions?subject=unknown')->assertUnprocessable();
        $this->get('https://canadamb.ca/move-to-manitoba/discussions?topics=following')->assertForbidden();
        $this->actingAs($member)->get('https://canadamb.ca'.$path.'&topics=following')->assertOk()->assertDontSee('Brandon India rent');
        $thread = CommunityThread::where('title', 'Brandon India rent')->sole();
        DB::table('community_thread_follows')->insert(['thread_id' => $thread->id, 'user_id' => $member->id, 'created_at' => now()]);
        $this->get('https://canadamb.ca'.$path.'&topics=following&activity=7')->assertOk()->assertSee('Brandon India rent')->assertDontSee('Province India housing');
    }

    public function test_country_guides_distinguish_geography_and_link_to_current_application_instructions(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            foreach (['india', 'germany', 'russia', 'united-states'] as $country) {
                $this->get('https://'.$host.'/move-to-manitoba/countries/'.$country)->assertOk()
                    ->assertSee('Citizenship, residence and application location')
                    ->assertSee('Application forms and supporting documents')
                    ->assertSee('Find an approved panel physician')
                    ->assertSee('Check if you need a visa or eTA')
                    ->assertSee('IRCC web form');
            }
        }
        foreach (config('newcomer_country_research') as $group) {
            foreach ($group['sources'] as $id) {
                $this->assertArrayHasKey($id, config('newcomers.sources'));
            }
        }
    }

    public function test_country_specific_sources_and_expired_office_snapshots(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travelTo('2026-11-28 18:00:00 UTC');
        $base = 'https://canadamb.ca/move-to-manitoba/countries/';
        foreach (array_keys(config('newcomers.countries')) as $slug) {
            $record = config('newcomers.countries.'.$slug);
            $this->travelTo(($record['contact_checked_on'] ?? config('newcomers.checked_on')).' 18:00:00 UTC');
            $this->get($base.$slug)->assertOk()->assertSee($record['police'], false)
                ->assertSee($record['office'])->assertSee($record['vac_cities'][0]);
        }
        $this->travelTo('2026-12-01 18:00:00 UTC');
        $this->get($base.'south-korea')->assertOk()->assertSee('police-certificates/how/korea-south.html', false)
            ->assertSee('Manila, Philippines')->assertSee('Seoul');
        $this->get('https://canadamb.ca/move-to-manitoba?q=Republic%20of%20Korea')->assertOk()
            ->assertSee('href="/move-to-manitoba/countries/south-korea"', false);
        $this->travelTo('2026-12-01 18:00:00 UTC');
        $this->get($base.'nigeria')->assertOk()->assertSee('Temporary residents: Nairobi, Kenya; permanent residents: Accra, Ghana');
        $this->get('https://canadamb.ca/move-to-manitoba?q=UK')->assertOk()->assertSee('href="/move-to-manitoba/countries/united-kingdom"', false);
        $this->get($base.'russia')->assertOk()->assertSee('Service restriction:')->assertSee('do not accept passports or documents');
        $this->travelTo('2026-12-08 18:00:00 UTC');
        $this->get($base.'germany')->assertOk()->assertDontSee('Vienna, Austria')
            ->assertSee('The stored office listing is due for review')->assertSee('Check the current IRCC visa-office directory')
            ->assertDontSee('Düsseldorf')->assertSee('Stored centre information is unavailable or due for review');
        $this->get($base.'russia')->assertOk()->assertDontSee('Service restriction:')->assertSee('Find current visa application centres and service notices');
    }

    public function test_independently_refreshed_office_snapshots_and_procedure_notes_expire_on_both_hosts(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $countries = array_keys(config('newcomers.countries'));
        $this->assertCount(19, $countries);
        $this->travelTo('2026-12-01 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba';
            foreach ($countries as $slug) {
                $record = config('newcomers.countries.'.$slug);
                $this->assertSame('2026-12-01', $record['contact_checked_on']);
                $this->assertSame('2026-12-08', $record['contact_review_due']);
                $this->get($base.'/countries/'.$slug)->assertOk()
                    ->assertSee($record['office'])->assertSee('City listings checked 2026-12-01')
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
            $this->get($base.'/countries/japan')->assertOk()->assertSee('Tokyo')->assertSee('Osaka');
            $this->get($base.'/countries/germany')->assertOk()->assertSee('Certificate language and overseas applications');
            $this->get($base.'/countries/france')->assertOk()->assertSee('French overseas territories and IEC');
            $this->get($base.'/countries/united-kingdom')->assertOk()->assertSee('Additional evidence for an ACRO certificate');
            $this->get($base.'/countries/russia')->assertOk()->assertSee('Service restriction:');
            $this->get($base.'/countries/united-states')->assertOk()
                ->assertSee('Biometrics collection in the United States')
                ->assertSee('https://www.canada.ca/en/immigration-refugees-citizenship/services/biometrics/where-to-give.html', false);
            $this->get($base.'/contacts')->assertOk()->assertSee('Submitting your passport to a visa application centre');
            $this->get($base.'/pathways/study-permits')->assertOk()->assertSee('Local visa office document instructions');
        }
        $this->travelTo('2026-12-08 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba';
            foreach ($countries as $slug) {
                $this->get($base.'/countries/'.$slug)->assertOk()
                    ->assertSee('The stored office listing is due for review')
                    ->assertSee('Find current visa application centres and service notices')
                    ->assertDontSee('City listings checked 2026-12-01');
            }
            $this->get($base.'/countries/japan')->assertOk()->assertDontSee('Osaka');
            $this->get($base.'/countries/germany')->assertOk()->assertDontSee('Certificate language and overseas applications');
            $this->get($base.'/countries/france')->assertOk()->assertDontSee('French overseas territories and IEC');
            $this->get($base.'/countries/united-kingdom')->assertOk()->assertDontSee('Additional evidence for an ACRO certificate');
            $this->get($base.'/countries/russia')->assertOk()->assertDontSee('Service restriction:');
            $this->get($base.'/countries/united-states')->assertOk()->assertDontSee('Biometrics collection in the United States');
            $this->get($base.'/contacts')->assertOk()->assertDontSee('Submitting your passport to a visa application centre');
            $this->get($base.'/pathways/study-permits')->assertOk()->assertDontSee('Local visa office document instructions');
        }
    }

    public function test_contact_snapshots_require_valid_recent_review_dates_for_each_country(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travelTo('2026-12-06 18:00:00 UTC');
        $base = 'https://canadamb.ca/move-to-manitoba/countries/';
        foreach ([
            ['2026-12-07', '2026-12-14'],
            ['2026-12-01', '2026-12-31'],
            ['2026-12-01', '2026-12-01'],
            ['2026-11-31', '2026-12-07'],
            ['2026-12-06', null],
        ] as [$checked, $due]) {
            config(['newcomers.countries.germany.contact_checked_on' => $checked, 'newcomers.countries.germany.contact_review_due' => $due]);
            $this->get($base.'germany')->assertOk()->assertDontSee('Vienna, Austria')->assertDontSee('Düsseldorf')
                ->assertSee('Check the current IRCC visa-office directory');
        }
        config(['newcomers.countries.germany.contact_checked_on' => '2026-12-06', 'newcomers.countries.germany.contact_review_due' => '2026-12-13']);
        $this->get($base.'germany')->assertOk()->assertSee('Vienna, Austria')->assertSee('City listings checked 2026-12-06');
        config(['newcomers.countries.russia.contact_checked_on' => '2026-11-28', 'newcomers.countries.russia.contact_review_due' => '2026-12-05']);
        $this->get($base.'russia')->assertOk()->assertDontSee('Warsaw, Poland')->assertDontSee('Service restriction:');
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

    public function test_settlement_links_follow_portal_module_and_housing_rollout_rules(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null, 'network.real_estate_public_listings' => false]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $base = '/move-to-manitoba';
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            foreach ([$base, $base.'/settle'] as $path) {
                $this->get('https://'.$host.$path)->assertOk()->assertSee('id="newcomer-local-resources"', false)
                    ->assertSee('data-newcomer-resource="/jobs"', false)
                    ->assertSee('data-newcomer-resource="/marketplace"', false)
                    ->assertSee('data-newcomer-resource="/businesses"', false)
                    ->assertDontSee('data-newcomer-resource="/real-estate"', false);
            }
        }
        config(['network.real_estate_public_listings' => true]);
        $this->get('https://canadamb.ca'.$base.'/settle')->assertOk()->assertSee('data-newcomer-resource="/real-estate"', false);
        $site = Site::where('code', 'brandon')->sole();
        $site->update(['overrides' => array_replace($site->overrides ?? [], ['modules' => ['jobs' => false, 'marketplace' => false, 'businesses' => false]])]);
        $this->get('https://brandonmb.ca'.$base.'/settle')->assertOk()
            ->assertDontSee('data-newcomer-resource="/jobs"', false)
            ->assertDontSee('data-newcomer-resource="/marketplace"', false)
            ->assertDontSee('data-newcomer-resource="/real-estate"', false)
            ->assertDontSee('data-newcomer-resource="/businesses"', false)
            ->assertSee('data-newcomer-resource="/communities"', false);
        $this->get('https://canadamb.ca'.$base.'/settle')->assertOk()->assertSee('data-newcomer-resource="/jobs"', false);
    }

    public function test_federal_pathway_directory_includes_transition_and_distinct_legal_processes(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            foreach (['express-entry', 'family-sponsorship', 'work-permits', 'study-permits', 'rural-immigration', 'refugee-protection'] as $slug) {
                $this->get('https://'.$host.'/move-to-manitoba/pathways/'.$slug)->assertOk()
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
            $this->get('https://'.$host.'/move-to-manitoba/pathways/rural-immigration')->assertOk()
                ->assertSee('Rural Community Immigration Pilot')->assertSee('Permanent Rural Community Immigration Program');
        }
        foreach (config('newcomers.pathways') as $pathway) {
            foreach ($pathway['sources'] as $id) {
                $this->assertArrayHasKey($id, config('newcomers.sources'));
            }
        }
    }

    public function test_claim_level_notes_expire_without_hiding_official_fallbacks(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travelTo('2026-12-01 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba';
            $this->get($base.'/countries/colombia')->assertOk()->assertSee('Background Verification Certificate')->assertSee('Bogotá')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($base.'/pathways/rural-immigration')->assertOk()->assertSee('Altona/Rhineland');
            $this->get($base.'/pathways/express-entry')->assertOk()->assertSee('Federal Skilled Trades');
            $this->get($base.'/pathways/family-sponsorship')->assertOk()->assertSee('parents and grandparents program paused');
            $this->get($base.'/settle')->assertOk()->assertSee('six-year period');
            foreach (config('newcomers.countries') as $slug => $country) {
                $this->get($base.'/countries/'.$slug)->assertOk()->assertSee('Police document research')
                    ->assertSee('IRCC country police certificate instructions')->assertSee($country['police'], false);
            }
            $this->get($base.'/countries/japan')->assertOk()->assertSee('wait for its request letter');
            $this->get($base.'/pathways/skilled-worker-overseas')->assertOk()->assertSee('Manitoba connection');
            $this->get($base.'/pathways/skilled-worker-in-manitoba')->assertOk()->assertSee('ongoing eligible employment');
            $this->get($base.'/pathways/international-education')->assertOk()->assertSee('another province');
            $this->get($base.'/pathways/business-investor')->assertOk()->assertSee('Business Performance Agreement');
            $this->get($base.'/pathways/refugee-protection')->assertOk()->assertSee('referral or private sponsorship process');
        }
        $registry = config('newcomers.sources');
        config(['newcomer_research_notes.countries.colombia.0.source' => 'bad-source', 'newcomers.sources.bad-source' => ['title' => 'Untrusted', 'authority' => 'Test fixture only', 'url' => 'https://example.invalid/']]);
        $this->get('https://canadamb.ca/move-to-manitoba/countries/colombia')->assertOk()->assertDontSee('Background Verification Certificate')->assertDontSee('example.invalid');
        config(['newcomer_research_notes.countries.colombia.0.source' => 'country-police', 'newcomers.sources' => $registry]);
        $this->travelTo('2026-12-07 18:00:00 UTC');
        $this->get('https://canadamb.ca/move-to-manitoba/countries/japan')->assertOk()->assertDontSee('wait for its request letter')->assertSee('Stored research note withheld');
        $this->get('https://canadamb.ca/move-to-manitoba/pathways/business-investor')->assertOk()->assertDontSee('Business Performance Agreement')->assertSee('Stored research note withheld');
        $this->get('https://canadamb.ca/move-to-manitoba/countries/colombia')->assertOk()->assertDontSee('Background Verification Certificate')->assertSee('Stored research note withheld')->assertSee('IRCC country police certificate instructions');
        $this->get('https://canadamb.ca/move-to-manitoba/settle')->assertOk()->assertDontSee('six-year period')->assertSee('Stored research note withheld');
        $this->get('https://canadamb.ca/move-to-manitoba/pathways/family-sponsorship')->assertOk()->assertDontSee('parents and grandparents program paused')->assertSee('Stored research note withheld');
        $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'network_admin']))->get('https://canadamb.ca/admin/newcomers')->assertOk()->assertSee('Claim-level research queue')->assertSee('countries/colombia');
    }

    public function test_manitoba_pathway_research_distinguishes_transition_and_unverified_intake(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travelTo('2026-12-01 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba/pathways';
            $this->get($base.'/rural-immigration')->assertOk()
                ->assertSee('Pilot recommendation transition')->assertSee('January 1, 2027')
                ->assertSee('December 31, 2026')->assertSee('Permanent program opening')
                ->assertSee('Designated employer and local recommendation')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($base.'/skilled-worker-overseas')->assertOk()
                ->assertSee('Research the expression of interest stage')->assertSee('could not be opened directly');
            $this->get($base.'/skilled-worker-in-manitoba')->assertOk()
                ->assertSee('Provincial selection before application')->assertSee('not verified directly');
            $this->get($base.'/international-education')->assertOk()
                ->assertSee('Career Employment Pathway research')->assertSee('Graduate Internship Pathway research')
                ->assertSee('Student entrepreneur research')->assertSee('current intake was not directly verified');
        }
        $this->travelTo('2026-12-08 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba/pathways';
            $this->get($base.'/rural-immigration')->assertOk()->assertDontSee('Pilot recommendation transition')
                ->assertDontSee('Permanent program opening')->assertSee('Stored research note withheld');
            $this->get($base.'/skilled-worker-overseas')->assertOk()->assertDontSee('Research the expression of interest stage');
            $this->get($base.'/international-education')->assertOk()->assertDontSee('Graduate Internship Pathway research')
                ->assertSee('Stored research note withheld');
        }
    }

    public function test_federal_application_notes_and_deadlines_expire_on_both_hosts(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $notes = [
            'express-entry' => ['Keep your profile accurate', 'Invitation and profile deadlines'],
            'federal-immigration' => ['Confirming a Manitoba nomination', 'Non-Express Entry nomination process'],
            'family-sponsorship' => ['Sponsor residence and responsibilities', 'Two applications and country documents'],
            'work-permits' => ['Employer-specific versus open permits'],
            'work-and-study' => ['Check authorization for accompanying family'],
        ];
        $this->travelTo('2026-12-01 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba/pathways';
            foreach ($notes as $slug => $titles) {
                $response = $this->get($base.'/'.$slug)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
                foreach ($titles as $title) {
                    $response->assertSee($title);
                }
            }
            $this->get($base.'/express-entry')->assertOk()->assertSee('60 days')->assertSee('12 months');
            $this->get($base.'/federal-immigration')->assertOk()->assertSee('30 calendar days')->assertSee('600 ranking points');
            $this->get($base.'/family-sponsorship')->assertOk()->assertSee('Permanent residents living abroad cannot sponsor');
        }
        $this->travelTo('2026-12-08 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba/pathways';
            foreach ($notes as $slug => $titles) {
                $response = $this->get($base.'/'.$slug)->assertOk()->assertSee('Stored research note withheld');
                foreach ($titles as $title) {
                    $response->assertDontSee($title);
                }
            }
        }
    }

    public function test_settlement_research_uses_official_sources_and_expiration_on_both_hosts(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $titles = ['Renting a home safely', 'Do not pay for a job offer', 'Know your working hours and overtime',
            'Open a bank account', 'Your first tax year in Manitoba', 'School enrolment and temporary status',
            'Find licensed childcare and confirm a place'];
        $this->travelTo('2026-12-02 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $response = $this->get($host.'/move-to-manitoba/settle')->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('data-newcomer-research-details', false)
                ->assertSee('https://www.edu.gov.mb.ca/k12/finance/temprespolicy.html', false);
            foreach ($titles as $title) {
                $response->assertSee($title);
            }
        }
        $registry = config('newcomers.sources');
        config(['newcomers.sources.school-funding.url' => 'https://www.edu.gov.mb.ca.example.invalid/']);
        $this->get('https://canadamb.ca/move-to-manitoba/settle')->assertOk()
            ->assertDontSee('Children of qualifying work or study permit holders');
        config(['newcomers.sources' => $registry]);
        $this->travelTo('2026-12-09 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $response = $this->get($host.'/move-to-manitoba/settle')->assertOk()
                ->assertSee('Stored research note withheld')
                ->assertSee('https://www.edu.gov.mb.ca/k12/finance/temprespolicy.html', false);
            foreach ($titles as $title) {
                $response->assertDontSee($title);
            }
        }
    }

    public function test_new_medical_and_passport_notes_expire_independently(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travelTo('2026-12-01 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba';
            $this->get($base.'/prepare')->assertOk()
                ->assertSee('When to arrange a medical examination')->assertSee('Use an authorized panel physician')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($base.'/countries/russia')->assertOk()
                ->assertSee('Passport submission restrictions')->assertSee('Police document research');
        }
        $this->travelTo('2026-12-07 18:00:00 UTC');
        $this->get('https://canadamb.ca/move-to-manitoba/countries/russia')->assertOk()
            ->assertSee('Passport submission restrictions')->assertDontSee('original paper criminal-record certificate');
        $this->travelTo('2026-12-08 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba';
            $this->get($base.'/prepare')->assertOk()->assertDontSee('When to arrange a medical examination')
                ->assertSee('Stored research note withheld');
            $this->get($base.'/countries/russia')->assertOk()->assertDontSee('Passport submission restrictions')
                ->assertSee('Stored research note withheld');
        }
    }

    public function test_practical_research_notes_use_registered_sources_and_expire(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travelTo('2026-12-01 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba';
            $this->get($base.'/prepare')->assertOk()
                ->assertSee('Educational assessments and professional licensing')
                ->assertSee('Prepare for your biometrics appointment')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($base.'/settle')->assertOk()
                ->assertSee('Check Manitoba health coverage before arrival')
                ->assertSee('Plan your Manitoba driving licence exchange')
                ->assertSee('Apply for or update your SIN')
                ->assertSee('https://www.mpi.mb.ca/new-to-manitoba/', false);
        }
        $registry = config('newcomers.sources');
        config(['newcomers.sources.licence.url' => 'https://www.mpi.mb.ca.example.invalid/']);
        $this->get('https://canadamb.ca/move-to-manitoba/settle')->assertOk()
            ->assertDontSee('MPI generally allows new residents');
        config(['newcomers.sources' => $registry]);
        $this->travelTo('2026-12-08 18:00:00 UTC');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/move-to-manitoba';
            $this->get($base.'/prepare')->assertOk()
                ->assertDontSee('Educational assessments and professional licensing')
                ->assertDontSee('Prepare for your biometrics appointment')
                ->assertSee('Stored research note withheld');
            $this->get($base.'/settle')->assertOk()
                ->assertDontSee('Check Manitoba health coverage before arrival')
                ->assertDontSee('Plan your Manitoba driving licence exchange')
                ->assertDontSee('Apply for or update your SIN')
                ->assertSee('Stored research note withheld');
        }
    }

    public function test_repository_editorial_review_is_version_bound_and_withdrawal_removes_all_preview_links(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->assertSame('draft', NewcomerEditorialState::inspect('countries', 'india')['status']);
        $digest = NewcomerEditorialState::inspect('countries', 'india')['fingerprint'];
        config(['newcomer_editorial.countries.india' => ['state' => 'reviewed', 'fingerprint' => $digest, 'reference' => 'test review only']]);
        $this->assertSame('review-recorded', NewcomerEditorialState::inspect('countries', 'india')['status']);
        config(['newcomers.countries.india.aliases' => 'changed']);
        $this->assertSame('changed', NewcomerEditorialState::inspect('countries', 'india')['status']);
        config(['newcomer_editorial.countries.india' => ['state' => 'withdrawn', 'reference' => 'test correction'],
            'newcomer_editorial.pathways.express-entry' => ['state' => 'withdrawn', 'reference' => 'test correction'],
            'newcomer_editorial.countries.germany' => ['state' => 'unknown']]);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $base = 'https://'.$host.'/move-to-manitoba';
            $this->get($base)->assertOk()->assertDontSee('href="/move-to-manitoba/countries/india"', false)
                ->assertDontSee('href="/move-to-manitoba/pathways/express-entry"', false);
            $this->get($base.'/countries/india')->assertNotFound();
            $this->get($base.'/countries/germany')->assertNotFound();
            $this->get($base.'/pathways/express-entry')->assertNotFound();
            $this->get($base.'/pathways')->assertOk()->assertDontSee('href="/move-to-manitoba/pathways/express-entry"', false);
            $this->get($base.'/country-directory?country=IN')->assertOk()->assertSee('No country-specific guide has been reviewed');
        }
        $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'network_admin']))
            ->get('https://canadamb.ca/admin/newcomers')->assertOk()->assertSee('Withdrawn from preview')->assertSee('test correction')
            ->assertSee('Invalid editorial record');
        config(['network.prelaunch' => false]);
        $this->get('https://canadamb.ca/move-to-manitoba')->assertNotFound();
    }

    public function test_newcomer_editorial_inventory_is_private_read_only_and_matches_public_expiry(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $base = 'https://canadamb.ca/admin/newcomers';
        $this->get($base)->assertRedirect();
        $this->actingAs(User::factory()->withLaunchTerms()->create())->get($base)->assertForbidden();
        $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'news_editor']))->get($base)->assertForbidden();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $this->actingAs($admin);
        $this->travelTo('2026-12-01 18:00:00 UTC');
        $this->get($base)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Newcomer source review')->assertSee('Read-only repository inventory')
            ->assertSee('Brazil')->assertSee('Current snapshot');
        $this->get('https://brandonmb.ca/admin/newcomers')->assertNotFound();
        $this->getJson($base.'?status=unknown')->assertUnprocessable();
        $this->travelTo('2026-12-06 18:00:00 UTC');
        config(['newcomers.countries.germany.contact_checked_on' => '2026-12-06', 'newcomers.countries.germany.contact_review_due' => '2026-12-13']);
        config(['newcomers.countries.russia.contact_checked_on' => 'invalid',
            'newcomers.countries.brazil.contact_checked_on' => '2026-11-28', 'newcomers.countries.brazil.contact_review_due' => '2026-12-05']);
        $this->get($base.'?status=expired')->assertOk()->assertSee('data-review-country="brazil"', false)
            ->assertDontSee('data-review-country="germany"', false)->assertDontSee('data-review-country="russia"', false);
        $this->get($base.'?status=invalid')->assertOk()->assertSee('data-review-country="russia"', false);
        $this->get($base.'?status=current&q=Germany')->assertOk()->assertSee('data-review-country="germany"', false)
            ->assertDontSee('data-review-country="brazil"', false);
        $this->get('https://canadamb.ca/move-to-manitoba/countries/russia')->assertOk()->assertDontSee('Warsaw, Poland');
        $this->post($base, ['status' => 'current'])->assertStatus(405);
    }

    public function test_claim_review_queue_filters_and_preserves_withheld_text_privately(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->travelTo('2026-12-09 18:00:00 UTC');
        $public = 'https://canadamb.ca/move-to-manitoba/countries/germany';
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $response = $this->get('https://'.$host.'/move-to-manitoba/countries/germany')->assertOk()
                ->assertDontSee('Certificate language and overseas applications')
                ->assertSee('2 notes need a fresh review');
            $this->assertSame(1, substr_count($response->getContent(), 'data-newcomer-withheld-summary'));
        }
        $base = 'https://canadamb.ca/admin/newcomers';
        $this->get($base.'?note_q=Germany')->assertRedirect();
        $this->actingAs(User::factory()->withLaunchTerms()->create())->get($base.'?note_q=Germany')->assertForbidden();
        $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'network_admin']));
        $this->get($base.'?note_q=Germany&note_status=expired')->assertOk()
            ->assertSee('Certificate language and overseas applications')
            ->assertSee('older German certificates issued before February 2019')
            ->assertViewHas('notes', fn ($notes) => $notes->count() === 2 && $notes->every(fn ($note) => $note['guide'] === 'countries/germany' && $note['review'] === 'expired'));
        $this->get($public)->assertOk()->assertDontSee('older German certificates issued before February 2019');
        $this->get($base.'?note_q=Germany&note_status=current')->assertOk()->assertSee('No research notes match these filters.');
        $this->getJson($base.'?note_status=unknown')->assertUnprocessable();
        $this->getJson($base.'?note_q%5B%5D=invalid')->assertUnprocessable();
        config(['newcomer_research_notes.countries.germany.0.checked_on' => 'invalid']);
        $this->get($base.'?note_q=Germany&note_status=invalid')->assertOk()
            ->assertViewHas('notes', fn ($notes) => $notes->count() === 1 && $notes->first()['review'] === 'invalid');
        $this->post($base, ['note_status' => 'current'])->assertStatus(405);
    }

    public function test_worldwide_selector_distinguishes_researched_guides_from_generic_directory(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->assertCount(249, config('newcomer_countries'));
        foreach (config('newcomers.countries') as $record) {
            $this->assertArrayHasKey($record['code'], config('newcomer_countries'));
        }
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $base = 'https://'.$host.'/move-to-manitoba/country-directory';
            $this->get($base.'?q=Thailand')->assertOk()->assertSee('Thailand')->assertSee('Guide not yet researched')
                ->assertSee('country=TH', false)->assertDontSee('data-country-code="JP"', false);
            $this->get($base.'?country=TH')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('Thailand')->assertSee('No country-specific guide has been reviewed')
                ->assertSee(config('newcomers.sources.worldwide.url'), false);
            $this->get($base.'?country=IN')->assertRedirect('/move-to-manitoba/countries/india');
            $this->getJson($base.'?country=XX')->assertUnprocessable();
            $this->getJson($base.'?q%5B%5D=bad')->assertUnprocessable();
        }
        config(['network.prelaunch' => false]);
        $this->get('https://canadamb.ca/move-to-manitoba/country-directory')->assertNotFound();
    }

    public function test_contact_directory_separates_authorities_and_links_to_regulators(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/move-to-manitoba/contacts')->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('Manitoba provincial nomination questions')->assertSee('Foreign consular services in Canada')
                ->assertSee('Verify immigration representatives')->assertSee('https://register.college-ic.ca/', false)
                ->assertSee('https://immigratemanitoba.com/contact/', false);
        }
        foreach (config('newcomer_contact_groups') as $group) {
            foreach ($group['sources'] as $id) {
                $this->assertArrayHasKey($id, config('newcomers.sources'));
            }
        }
    }

    public function test_practical_settlement_and_travel_resources_are_available_on_both_portals(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $base = 'https://'.$host.'/move-to-manitoba';
            $this->get($base.'/settle')->assertOk()
                ->assertSee('Manitoba Child Care Search')->assertSee('Opening a bank account in Canada')
                ->assertSee('Getting around and preparing for winter')->assertSee('Family Doctor Finder')
                ->assertSee('Brandon Transit routes and schedules')->assertSee('Winnipeg Transit trip planning');
            $this->get($base.'/prepare')->assertOk()->assertSee('Travelling with a pet')->assertSee('Moving or returning to Canada');
            $this->get($base.'/checklists/settle')->assertOk()->assertSee('Research licensed childcare')->assertSee('Compare account-opening requirements');
            $this->get($base.'/checklists/prepare')->assertOk()->assertSee('animal import and travel instructions');
        }
    }

    public function test_all_pathway_research_guides_have_ordered_steps_and_registered_sources(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $guides = config('newcomer_pathway_steps');
        $this->assertSame(array_keys(config('newcomers.pathways')), array_keys($guides));
        foreach ($guides as $slug => $steps) {
            $this->assertCount(3, $steps);
            foreach ($steps as $step) {
                $this->assertNotEmpty($step['sources']);
                foreach ($step['sources'] as $id) {
                    $this->assertArrayHasKey($id, config('newcomers.sources'));
                }
            }
            foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
                $this->get('https://'.$host.'/move-to-manitoba/pathways/'.$slug)->assertOk()
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                    ->assertSee('Research this pathway')->assertSee('not mandatory application stages')
                    ->assertSeeInOrder(array_column($steps, 'title'))
                    ->assertSee(config('newcomers.sources.'.$steps[0]['sources'][0].'.url'), false);
            }
        }
    }

    public function test_printable_newcomer_checklists_are_private_and_do_not_submit_personal_progress(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            foreach (['prepare', 'settle'] as $stage) {
                $base = 'https://'.$host.'/move-to-manitoba';
                $this->get($base.'/'.$stage)->assertOk()->assertSee('href="/move-to-manitoba/checklists/'.$stage.'"', false);
                $this->get($base.'/checklists/'.$stage)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                    ->assertSee('type="checkbox"', false)->assertSee('This page does not submit or save your choices')
                    ->assertSee('not an application checklist');
                $this->post($base.'/checklists/'.$stage)->assertStatus(405);
            }
        }
        foreach (config('newcomer_checklists') as $checklist) {
            foreach ($checklist['groups'] as $group) {
                foreach ($group['items'] as $item) {
                    $this->assertArrayHasKey($item[1], config('newcomers.sources'));
                }
            }
        }
        config(['network.prelaunch' => false]);
        $this->get('https://canadamb.ca/move-to-manitoba/checklists/prepare')->assertNotFound();
    }

    public function test_standby_newcomer_preview_has_no_general_language_directory(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $base = 'https://'.$host.'/move-to-manitoba';
            $this->get($base)->assertOk()->assertDontSee('href="/move-to-manitoba/languages"', false);
            $this->get($base.'/languages')->assertNotFound();
        }
        $this->assertArrayNotHasKey('fr-ircc', config('newcomers.sources'));
    }

    public function test_newcomer_country_code_search_and_metadata_are_precise_on_both_hosts(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $base = 'https://'.$host.'/move-to-manitoba';
            $this->get($base.'?q=IN')->assertOk()->assertSee('href="/move-to-manitoba/countries/india"', false)
                ->assertDontSee('href="/move-to-manitoba/countries/china"', false);
            $this->get($base.'/country-directory?q=in')->assertOk()->assertSee('data-country-code="IN"', false)
                ->assertDontSee('data-country-code="CN"', false);
            $this->get($base.'/country-directory?q=Cote%20d')->assertOk()->assertSee('data-country-code="CI"', false);
            $this->get($base.'/countries/india')->assertOk()
                ->assertSee('Official research references for moving from India to Manitoba:', false)
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertSee('<link rel="canonical" href="https://canadamb.ca/move-to-manitoba/countries/india">', false);
            $this->get($base.'/checklists/prepare')->assertOk()->assertSee('<meta name="description" content="Printable personal planning prompts', false);
            $this->get($base.'/pathways/express-entry')->assertOk()->assertSee('<meta name="description" content="Research federal skilled-worker programs', false);
            $this->get($base.'/country-directory?q=IN')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('<link rel="canonical" href="https://canadamb.ca/move-to-manitoba/country-directory">', false);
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
