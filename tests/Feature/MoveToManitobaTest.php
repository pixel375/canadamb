<?php

namespace Tests\Feature;

use App\Models\CommunityReply;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\NetworkSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MoveToManitobaTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_four_evergreen_guides_respect_preview_and_public_indexing_on_both_hosts(): void
    {
        $this->enablePrivatePreview();
        $base = '/move-to-manitoba';
        $pages = [
            $base => ['Move to Manitoba', 'Immigration and citizenship (Canada.ca)', 'src="/images/manitoba.webp"'],
            $base.'/communities-and-housing' => ['Communities and housing', 'Compare rural and northern options', 'src="/images/brandon.webp"'],
            $base.'/work-and-transportation' => ['Work and transportation', 'Manitoba Public Insurance for new residents', 'https://residents.gov.mb.ca/findingwork.html'],
            $base.'/daily-life' => ['Daily life and newcomer resources', 'Schools and child care', 'https://weather.gc.ca/forecast/canada/index_e.html?id=MB'],
        ];
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])->get($host.$base)->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
            $this->get($host.'/')->assertOk()->assertSee('href="/move-to-manitoba">Move to Manitoba</a>', false)
                ->assertDontSee('href="/move-to-manitoba" class="home-explore-link"', false);

            foreach ($pages as $path => [$heading, $resource, $asset]) {
                $page = $this->get($host.$path)->assertOk()
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer')
                    ->assertSee('<h1>'.$heading.'</h1>', false)->assertSee($resource)->assertSee($asset, false)
                    ->assertSee('rel="canonical" href="https://canadamb.ca'.$path.'"', false)
                    ->assertDontSee('Source-linked research notes')->assertDontSee('Next review');
                $this->assertMatchesRegularExpression('~<a\b[^>]*\bhref="'.preg_quote($path, '~').'"\s+aria-current="page"~', $page->getContent());
                $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));

                foreach (array_keys($pages) as $other) {
                    $page->assertSee('href="'.$other.'"', false);
                }
            }
            $this->get($host.$base)->assertSee('Canola field in Manitoba by Ethan Sahagun')->assertSee('href="/photo-credits"', false);
            $this->get($host.$base.'/communities-and-housing')->assertSee('Brandon skyline by JPark99')->assertSee('href="/photo-credits"', false);
        }

        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => false]);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            foreach (array_keys($pages) as $path) {
                $this->get($host.$path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
            $this->get($host.'/sitemap.xml')->assertNotFound()->assertDontSee('/move-to-manitoba');
        }

        config(['network.public_indexing_enabled' => true]);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $home = $this->get($host.'/')->assertOk();
            $this->assertMatchesRegularExpression('~<nav aria-label="Primary navigation">.*?href="/move-to-manitoba"~s', $home->getContent());
            $this->assertMatchesRegularExpression('~<nav class="site-drawer-nav"[^>]*>.*?href="/move-to-manitoba"~s', $home->getContent());
            $sitemap = $this->get($host.'/sitemap.xml')->assertOk()->assertDontSee('/move-to-manitoba/discussions');
            foreach (array_keys($pages) as $path) {
                $this->get($host.$path)->assertOk()->assertHeaderMissing('X-Robots-Tag')
                    ->assertDontSee('<meta name="robots" content="noindex, nofollow">', false)
                    ->assertSee('rel="canonical" href="https://canadamb.ca'.$path.'"', false);
                if ($host === 'https://canadamb.ca') {
                    $sitemap->assertSee('<loc>'.$host.$path.'</loc>', false);
                } else {
                    $sitemap->assertDontSee('/move-to-manitoba');
                }
            }
        }
        $segments = $this->get('https://canadamb.ca/sitemap-pages-1.xml')->assertOk();
        foreach (array_keys($pages) as $path) {
            $segments->assertSee('<loc>https://canadamb.ca'.$path.'</loc>', false);
        }
    }

    public function test_retired_guides_redirect_to_the_relevant_page_on_the_same_host(): void
    {
        $this->enablePrivatePreview();
        $base = '/move-to-manitoba';
        $targets = [
            '/country-directory?q=India' => '',
            '/countries/india' => '',
            '/pathways' => '',
            '/pathways/skilled-worker-overseas' => '',
            '/prepare' => '',
            '/checklists/prepare' => '',
            '/contacts' => '/daily-life',
            '/settle' => '/daily-life',
            '/checklists/settle?redirect=https://example.test' => '/daily-life',
        ];
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])->get($host.$base.'/settle')->assertForbidden();
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
            foreach ($targets as $old => $new) {
                $redirect = $this->get($host.$base.$old)->assertStatus(301)
                    ->assertRedirect($host.$base.$new)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
                $this->assertStringContainsString('no-store', $redirect->headers->get('Cache-Control'));
            }
            $this->get($host.$base.'/countries/missing')->assertNotFound();
            $this->get($host.$base.'/pathways/missing')->assertNotFound();
            $this->get($host.$base.'/languages')->assertNotFound();
        }

        config(['network.prelaunch' => false]);
        $this->get('https://canadamb.ca'.$base.'/countries/india')->assertStatus(301)->assertRedirect('https://canadamb.ca'.$base);
        $this->get('https://brandonmb.ca'.$base.'/contacts')->assertStatus(301)->assertRedirect('https://brandonmb.ca'.$base.'/daily-life');
    }

    public function test_guide_links_keep_local_module_and_real_estate_gates(): void
    {
        $this->enablePrivatePreview();
        config(['network.real_estate_public_listings' => false]);
        $base = '/move-to-manitoba';
        $main = 'https://canadamb.ca'.$base;
        $local = 'https://brandonmb.ca'.$base;
        foreach ([$main, $local] as $url) {
            $this->get($url.'/daily-life')->assertOk()
                ->assertSee('data-newcomer-resource="/jobs"', false)->assertSee('data-newcomer-resource="/marketplace"', false)
                ->assertSee('data-newcomer-resource="/businesses"', false)->assertDontSee('data-newcomer-resource="/real-estate"', false);
            $this->get($url)->assertOk()->assertSee('href="/move-to-manitoba/discussions"', false);
        }

        config(['network.real_estate_public_listings' => true]);
        $this->get($main.'/daily-life')->assertOk()->assertSee('data-newcomer-resource="/real-estate"', false);
        Site::where('code', 'brandon')->sole()->update([
            'overrides' => ['modules' => ['jobs' => false, 'marketplace' => false, 'businesses' => false, 'community' => false]],
        ]);
        $this->get($local.'/daily-life')->assertOk()
            ->assertSee('data-newcomer-resource="/communities"', false)
            ->assertDontSee('data-newcomer-resource="/jobs"', false)->assertDontSee('data-newcomer-resource="/marketplace"', false)
            ->assertDontSee('data-newcomer-resource="/real-estate"', false)->assertDontSee('data-newcomer-resource="/businesses"', false);
        $this->get($local)->assertOk()->assertDontSee('href="/move-to-manitoba/discussions"', false);
        $this->get($local.'/discussions')->assertNotFound();
        $this->get($main.'/daily-life')->assertOk()->assertSee('data-newcomer-resource="/jobs"', false);
    }

    public function test_verified_network_admin_saves_plain_text_immediately_for_both_hosts(): void
    {
        $this->enablePrivatePreview();
        $url = 'https://canadamb.ca/admin/newcomers';
        $section = 'communities-and-housing';
        $this->get($url)->assertRedirect();
        foreach (['member', 'news_editor'] as $role) {
            $user = User::factory()->withLaunchTerms()->create($role === 'member' ? [] : ['role' => $role]);
            $this->actingAs($user)->get($url)->assertForbidden();
            $this->putJson($url.'/'.$section, [])->assertForbidden();
        }
        $unverified = User::factory()->unverified()->create(['role' => 'network_admin']);
        $this->actingAs($unverified)->putJson($url.'/'.$section, [])->assertForbidden();

        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $this->actingAs($admin)->get('https://brandonmb.ca/admin/newcomers')->assertNotFound();
        $this->putJson('https://brandonmb.ca/admin/newcomers/'.$section, [])->assertNotFound();
        $this->putJson($url.'/unknown', [])->assertNotFound();

        $settings = app(NetworkSettings::class);
        $settings->savePublished($admin->id, fn (array $configuration) => array_replace($configuration, ['pwa_install_enabled' => false]));
        $settings->saveDraft($admin->id, fn (array $configuration) => array_replace($configuration, ['pwa_install_enabled' => true]));

        $version = $this->get($url.'?page='.$section)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Save page')->assertDontSee('Current snapshot')->viewData('version');
        $copy = [
            'intro' => 'Explore Manitoba towns & cities at your own pace.',
            'sections' => [
                'choose' => "Plan your regular trips.\r\nTry the route before moving.",
                'rent' => 'Check rentals against your budget.',
                'rural' => 'Ask about services in your community.',
            ],
        ];
        $input = $copy + ['configuration_version' => $version];
        $this->putJson($url.'/'.$section, array_replace($input, ['intro' => '<b>Guide markup</b>']))->assertUnprocessable()->assertJsonValidationErrors('intro');
        $this->putJson($url.'/'.$section, array_replace($input, ['sections' => ['choose' => 'Only one topic']]))
            ->assertUnprocessable()->assertJsonValidationErrors(['sections.rent', 'sections.rural']);

        $this->put($url.'/'.$section, $input)->assertRedirect($url.'?page='.$section)->assertSessionHasNoErrors();
        $copy['sections']['choose'] = str_replace("\r\n", "\n", $copy['sections']['choose']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'newcomer-guide.updated', 'actor_id' => $admin->id]);
        $state = $settings->state();
        foreach ([$state->published_id, $state->draft_id, $state->previous_id] as $revision) {
            $this->assertSame($copy, $settings->revision($revision)['newcomer_pages'][$section]);
        }
        $this->assertFalse($settings->revision($state->published_id)['pwa_install_enabled']);
        $this->assertTrue($settings->revision($state->draft_id)['pwa_install_enabled']);

        $this->putJson($url.'/'.$section, array_replace($input, ['intro' => 'Stale update must not win.']))
            ->assertUnprocessable()->assertJsonValidationErrors('configuration_version');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/move-to-manitoba/'.$section)->assertOk()
                ->assertSee('Explore Manitoba towns &amp; cities at your own pace.', false)
                ->assertSee("Plan your regular trips.\nTry the route before moving.")
                ->assertSee('Check rentals against your budget.')
                ->assertDontSee('Stale update must not win.');
        }
        $this->get('https://canadamb.ca/move-to-manitoba/daily-life')->assertOk()->assertDontSee($copy['intro']);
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
        config(['network.prelaunch' => false]);
        $this->get($main.$path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_newcomer_search_shortcuts_never_expand_public_or_portal_scope(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $member = User::factory()->withLaunchTerms()->create();
        $author = User::factory()->withLaunchTerms()->create();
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
            CommunityThread::create(['author_id' => $author->id, 'location_id' => $location, 'title' => $title, 'body' => 'Question for other members about moving.', 'category' => $category])->forceFill(['status' => $status])->save();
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

    private function enablePrivatePreview(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
    }
}
