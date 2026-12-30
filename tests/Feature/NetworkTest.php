<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\Audit;
use App\Support\LocationScope;
use App\Support\NetworkSettings;
use App\Support\Themes;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NetworkTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_builtin_theme_text_contrast_across_shared_surfaces(): void
    {
        foreach (array_keys(Themes::LABELS) as $preset) {
            if ($preset === 'custom') {
                continue;
            }
            foreach (Themes::preset($preset) as $mode => $tokens) {
                foreach (Themes::TEXT_CONTRAST_PAIRS as [$foreground, $background]) {
                    $this->assertGreaterThanOrEqual(4.5, Themes::contrast($tokens[$foreground], $tokens[$background]), $preset.' '.$mode.' '.$foreground.' on '.$background);
                }
            }
        }
    }

    public function test_both_portals_display_the_same_release_local_build_version(): void
    {
        $version = config('release.version');
        $this->assertIsString($version);
        $this->assertMatchesRegularExpression('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $version);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $origin) {
            foreach (['/', '/marketplace', '/community'] as $path) {
                $this->get($origin.$path)->assertOk()
                    ->assertSee('data-build-version="'.$version.'"', false)
                    ->assertSee('v'.$version);
            }
        }
    }

    public function test_footer_displays_plain_support_address_above_version_with_network_fallback(): void
    {
        Site::where('code', 'network')->update(['contact_email' => 'network-support@example.test']);
        Site::where('code', 'brandon')->update(['contact_email' => 'brandon-support@example.test']);

        foreach ([
            ['canadamb.ca', 'network-support@example.test'],
            ['brandonmb.ca', 'brandon-support@example.test'],
            ['brandonmb.ca', 'network-support@example.test'],
        ] as [$host, $address]) {
            if ($host === 'brandonmb.ca' && $address === 'network-support@example.test') {
                Site::where('code', 'brandon')->update(['contact_email' => null]);
            }

            $response = $this->get('https://'.$host.'/')->assertOk();
            $this->assertSame(1, preg_match('~<footer class="site-footer">.*?</footer>~s', $response->getContent(), $matches));
            $this->assertStringContainsString('href="/contact"', $matches[0]);
            $this->assertMatchesRegularExpression(
                '~<p>Independent Manitoba community network\.</p>\s*<p>'.preg_quote($address, '~').'</p>\s*<small class="site-build-version"~',
                $matches[0],
            );
            $this->assertStringNotContainsString('mailto:', $matches[0]);
        }

        Site::whereIn('code', ['network', 'brandon'])->update(['contact_email' => null]);
        $response = $this->get('https://brandonmb.ca/')->assertOk();
        $this->assertSame(1, preg_match('~<footer class="site-footer">.*?</footer>~s', $response->getContent(), $matches));
        $this->assertStringContainsString('href="/contact"', $matches[0]);
        $this->assertStringNotContainsString('mailto:', $matches[0]);
    }

    public function test_browsing_location_lookups_are_memoized_only_within_safe_requests(): void
    {
        $site = Site::where('code', 'network')->sole();
        $original = request();
        $request = Request::create('https://canadamb.ca/marketplace?location=brandon', 'GET');
        $request->attributes->set('site', $site);
        $this->app->instance('request', $request);
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            for ($index = 0; $index < 30; $index++) {
                $place = LocationScope::currentBrowsing($site);
                $this->assertSame('brandon', $place->slug);
                $this->assertSame('Brandon', LocationScope::jobValue($place));
                $this->assertNull(LocationScope::forBrowsing($site, 'nonexistent-fixture'));
            }
            $this->assertCount(3, DB::getQueryLog());
            $second = Request::create('https://canadamb.ca/marketplace?location=winnipeg', 'GET');
            $second->attributes->set('site', $site);
            $this->app->instance('request', $second);
            DB::flushQueryLog();
            $this->assertSame('winnipeg', LocationScope::currentBrowsing($site)->slug);
            $this->assertCount(1, DB::getQueryLog());
            $post = Request::create('https://canadamb.ca/marketplace', 'POST');
            $post->attributes->set('site', $site);
            $this->app->instance('request', $post);
            DB::flushQueryLog();
            LocationScope::forBrowsing($site, 'brandon');
            LocationScope::forBrowsing($site, 'brandon');
            $this->assertCount(2, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
            $this->app->instance('request', $original);
        }
    }

    public function test_manitoba_clock_uses_local_timezone_and_both_navigation_surfaces(): void
    {
        $this->travelTo('2026-01-15 18:30:00 UTC');
        $this->get('https://brandonmb.ca/')->assertOk()->assertSee('local-context-bar', false)->assertSee('drawer-local-context', false)
            ->assertSee('12:30 pm')->assertDontSee('Manitoba time');
        $this->travelTo('2026-07-15 18:30:00 UTC');
        $this->get('https://canadamb.ca/')->assertOk()->assertSee('1:30 pm')->assertDontSee('Manitoba time');
    }

    public function test_each_active_domain_has_its_own_identity(): void
    {
        $this->get('https://canadamb.ca/')->assertOk()->assertSee('CanadaMB')->assertSee('#E85D75');
        $this->get('https://brandonmb.ca/')->assertOk()->assertSee('BrandonMB')->assertSee('#22A06B');
        $this->get('https://steinbachmb.ca/')->assertNotFound();
        $this->get('https://example.org/')->assertNotFound();
    }

    public function test_fixed_portal_ignores_foreign_public_location_filters(): void
    {
        foreach (['marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'news'] as $section) {
            $this->get('https://brandonmb.ca/'.$section.'?location%5B%5D=invalid')->assertOk();
        }
        $this->get('https://brandonmb.ca/events/calendar?location%5B%5D=invalid')->assertOk();
        $this->getJson('https://canadamb.ca/news?location%5B%5D=invalid')->assertUnprocessable();
    }

    public function test_published_global_theme_propagates_and_can_be_rolled_back(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $url = 'https://canadamb.ca/admin/theme';
        $this->actingAs($admin)->post($url, ['preset' => 'purple', 'action' => 'draft'])->assertRedirect();
        $this->get('https://brandonmb.ca/')->assertSee('#7C3AED')->assertSee('#22A06B');
        $this->get('https://canadamb.ca/')->assertSee('#7C3AED')->assertSee('#E85D75');
        $this->post("$url/rollback")->assertRedirect();
        $this->get('https://brandonmb.ca/')->assertDontSee('#7C3AED');
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_configuration_discard_requires_confirmation_and_current_version_without_touching_published_settings(): void
    {
        $base = 'https://canadamb.ca/admin/settings';
        $settings = app(NetworkSettings::class);
        $initial = $settings->state();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, ['weather_key_encrypted' => 'PRIVATE_REVISION_FIXTURE']));
        $draft = $settings->state();
        $version = NetworkSettings::stateVersion($draft);
        $data = ['configuration_version' => $version, 'confirm_discard' => '1'];
        $this->actingAs(User::factory()->create(['role' => 'network_admin']))->post($base.'/discard', $data)->assertForbidden();
        $this->actingAs($admin)->get($base)->assertOk()->assertSee('Configuration revision history')->assertSee('Legacy unpublished revision')->assertDontSee('PRIVATE_REVISION_FIXTURE');
        $this->post($base.'/discard', ['configuration_version' => $version])->assertSessionHasErrors('confirm_discard');
        $this->post($base.'/discard', array_replace($data, ['configuration_version' => NetworkSettings::stateVersion($initial)]))->assertSessionHasErrors('configuration_version');
        $this->assertEquals($draft->draft_id, $settings->state()->draft_id);
        $this->post($base.'/discard', $data)->assertRedirect($base)->assertSessionHasNoErrors();
        $after = $settings->state();
        $this->assertNull($after->draft_id);
        $this->assertEquals($initial->published_id, $after->published_id);
        $this->assertEquals($initial->previous_id, $after->previous_id);
        $this->assertEquals($initial->version, $after->version);
        $this->assertDatabaseHas('configuration_revisions', ['id' => $draft->draft_id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'configuration.discard', 'actor_id' => $admin->id]);
        $this->post($base.'/discard', $data)->assertSessionHasErrors('configuration_version');
        $this->get($base)->assertOk()->assertSee('Historical')->assertDontSee('PRIVATE_REVISION_FIXTURE');
    }

    public function test_configuration_review_redacts_credentials_and_restores_only_with_confirmation(): void
    {
        $base = 'https://canadamb.ca/admin/settings';
        $settings = app(NetworkSettings::class);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $initial = $settings->state();
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, [
            'weather_key_encrypted' => 'PRIVATE_REVIEW_FIXTURE', 'weather_enabled' => true,
            'publication_policy' => ['listings' => 'verified'],
        ]));
        $this->actingAs($admin)->get($base)->assertOk()->assertDontSee('PRIVATE_REVIEW_FIXTURE');
        $settings->publish($admin->id);
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, ['local_clock_enabled' => false]));
        $state = $settings->state();
        $version = NetworkSettings::stateVersion($state);
        $this->get($base)->assertOk()->assertSee('Review what restoration would change')->assertSee('Removed')->assertDontSee('PRIVATE_REVIEW_FIXTURE');
        $this->post($base.'/rollback', ['configuration_version' => $version])->assertSessionHasErrors('confirm_restore');
        $this->post($base.'/rollback', ['configuration_version' => str_repeat('0', 64), 'confirm_restore' => '1'])->assertSessionHasErrors('configuration_version');
        $this->post($base.'/rollback', ['configuration_version' => $version, 'confirm_restore' => '1'])->assertRedirect($base)->assertSessionHasNoErrors();
        $after = $settings->state();
        $this->assertEquals($initial->published_id, $after->published_id);
        $this->assertEquals($state->draft_id, $after->draft_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'configuration.rollback', 'actor_id' => $admin->id]);
    }

    public function test_administration_is_provincial_and_role_protected(): void
    {
        $this->get('https://canadamb.ca/admin')->assertRedirect();
        $this->actingAs(User::factory()->create())->get('https://canadamb.ca/admin')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))
            ->get('https://brandonmb.ca/admin')->assertNotFound();
    }

    public function test_safety_help_and_readiness_are_scoped_and_read_only(): void
    {
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get("https://$host/safety")->assertOk()->assertSee('Safety and community guidance')->assertSee('Reporting limitations during prelaunch');
            $this->get("https://$host/privacy-overview")->assertOk()->assertSee('Full account export and automated deletion are not yet available');
            $this->get("https://$host/contact?topic=news")->assertOk()->assertSee('value="news" selected', false);
            $this->get("https://$host/contact?topic%5B%5D=invalid")->assertOk();
        }
        $this->actingAs(User::factory()->create())->get('https://canadamb.ca/admin/readiness')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('https://canadamb.ca/admin/readiness')
            ->assertOk()->assertSee('Read-only configuration indicators')->assertSee('Separate acceptance required')
            ->assertSee('Prelaunch password gate')->assertDontSee('Approved IP entries');
    }

    public function test_editorial_directory_and_location_api_pagination_bounds(): void
    {
        $base = 'https://canadamb.ca';
        $this->getJson($base.'/api/v1/locations?page=99999999')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson($base.'/api/v1/locations?page%5B%5D=2')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson($base.'/api/v1/locations?page=1')->assertOk()->assertJsonPath('meta.page', 1);
        $this->getJson('https://brandonmb.ca/api/v1/locations?page=99999999')->assertNotFound();
        $this->actingAs(User::factory()->create())->get($base.'/admin/news?feeds=99999999')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'news_editor']));
        foreach (['/admin/news' => 'feeds', '/admin/news/feed-health' => 'page'] as $path => $field) {
            $this->get($base.$path.'?'.$field.'=99999999')->assertRedirect($path)->assertSessionHasErrors($field);
            $this->getJson($base.$path.'?'.$field.'%5B%5D=2')->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->get($base.$path.'?'.$field.'=2')->assertOk();
        }
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->get($base.'/admin/communities?page=99999999')->assertRedirect('/admin/communities')->assertSessionHasErrors('page');
        $this->get($base.'/admin/communities?page=2')->assertOk();
        config(['network.commercial_planning_records' => false, 'network.business_disputes' => false,
            'network.business_access_requests' => false, 'network.content_reports' => false, 'network.community_suggestions' => false]);
        foreach (['/admin/entitlements?business_page=99999999', '/admin/advertising?page=99999999',
            '/admin/business-disputes?page=99999999', '/admin/business-transfers?page=99999999',
            '/admin/content-reports?page=99999999', '/admin/community-suggestions?page=99999999'] as $path) {
            $this->get($base.$path)->assertNotFound();
        }
    }

    public function test_detail_pagination_preserves_visibility_and_admin_queue_bounds(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $thread = CommunityThread::create(['author_id' => $member->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Detail pagination fixture', 'body' => 'Community information.', 'category' => 'general']);
        $thread->forceFill(['status' => 'approved'])->save();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $url = $host.'/community/'.$thread->id;
            $this->actingAs($member)->get($url.'?page=99999999')->assertRedirect('/community/'.$thread->id)->assertSessionHasErrors('page');
            $this->getJson($url.'?page%5B%5D=2')->assertUnprocessable()->assertJsonValidationErrors('page');
            $this->get($url.'?page=2')->assertOk();
        }
        $thread->forceFill(['status' => 'pending'])->save();
        $this->actingAs(User::factory()->create())->get('https://canadamb.ca/community/'.$thread->id.'?page=99999999')->assertNotFound();
        $this->get('https://canadamb.ca/admin/jobs?page=99999999')->assertForbidden();
        $this->actingAs($admin)->get('https://canadamb.ca/admin/jobs?page=99999999')->assertRedirect('/admin/jobs')->assertSessionHasErrors('page');
        $this->getJson('https://canadamb.ca/admin/jobs?page=-1')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->get('https://canadamb.ca/admin/jobs?page=2')->assertOk();
        config(['network.property_drafts' => false]);
        $this->get('https://canadamb.ca/admin/properties?page=99999999')->assertNotFound();
        config(['network.property_drafts' => true]);
        $this->get('https://canadamb.ca/admin/properties?page=99999999')->assertRedirect('/admin/properties')->assertSessionHasErrors('page');
    }

    public function test_member_content_pagination_recovers_on_both_portals(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/account/listing-reports?page=99999999')->assertRedirect('/account/settings');
            $this->get($host.'/account/content-reports?page=99999999')->assertRedirect('/account/settings');
            foreach (['/account/listings' => 'page', '/account/events' => 'page', '/account/discussions' => 'page',
                '/account/replies' => 'page', '/account/followed-discussions' => 'page', '/account/community-notifications' => 'page',
                '/account/saved' => 'unavailable_page', '/account/saved-jobs' => 'unavailable_page',
                '/account/blocked-members' => 'page'] as $path => $field) {
                $this->get($host.$path.'?'.$field.'=99999999')->assertRedirect($path)->assertSessionHasErrors($field);
                $this->getJson($host.$path.'?'.$field.'%5B%5D=2')->assertUnprocessable()->assertJsonValidationErrors($field);
                $this->get($host.$path.'?'.$field.'=2')->assertOk();
            }
        }
        config(['network.property_drafts' => false, 'network.content_reports' => false]);
        $this->get('https://canadamb.ca/account/properties?page=99999999')->assertNotFound();
        $this->get('https://canadamb.ca/account/content-reports?page=99999999')->assertRedirect('/account/settings');
        config(['network.property_drafts' => true]);
        $this->get('https://canadamb.ca/account/properties/history?page=99999999')->assertRedirect('/account/properties/history')->assertSessionHasErrors('page');
        $this->getJson('https://canadamb.ca/account/properties?page=-1')->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_management_pagination_rejects_malformed_offsets_without_bypassing_roles(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->actingAs($member);
            foreach (['/account/messages' => 'page', '/account/businesses' => 'claims_page'] as $path => $field) {
                $this->get($host.$path.'?'.$field.'=9223372036854775807')->assertRedirect($path)->assertSessionHasErrors($field);
                $this->getJson($host.$path.'?'.$field.'%5B%5D=2')->assertUnprocessable()->assertJsonValidationErrors($field);
                $this->get($host.$path.'?'.$field.'=2')->assertOk();
            }
        }
        $this->actingAs($member)->get('https://canadamb.ca/admin/moderation?reports_page=99999999')->assertForbidden();
        $this->actingAs($admin);
        foreach (['/admin/moderation' => 'reports_page', '/admin/business-review' => 'claims_page', '/admin/community' => 'threads',
            '/admin/business-ownership' => 'page', '/admin/audit' => 'page', '/admin/members' => 'page'] as $path => $field) {
            $this->get('https://canadamb.ca'.$path.'?'.$field.'=99999999')->assertRedirect($path)->assertSessionHasErrors($field);
            $this->getJson('https://canadamb.ca'.$path.'?'.$field.'=-1')->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->get('https://canadamb.ca'.$path.'?'.$field.'=2')->assertOk();
        }
    }

    public function test_admin_dashboard_and_review_filters_remain_role_protected(): void
    {
        $this->actingAs(User::factory()->create())->get('https://canadamb.ca/admin/moderation?status=pending')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->get('https://canadamb.ca/admin')->assertOk()->assertSee('Moderation queues')->assertSee('Open listing reports')->assertSee('Recent administration activity')
            ->assertSee('Settings &amp; experience', false)->assertSee('Moderation policy')->assertSee('Local time &amp; weather', false)->assertSee('Business ownership');
        $this->get('https://canadamb.ca/admin/theme')->assertOk()->assertSee('Prairie Forest')->assertSee('Warm Amber')->assertSee('Soft Rose');
        $this->actingAs(User::factory()->create(['role' => 'news_editor']))->get('https://canadamb.ca/admin/news/feed-health')->assertOk()
            ->assertSee('Editorial')->assertDontSee('Moderation policy')->assertDontSee('Media inventory');
        $this->actingAs(User::factory()->create(['role' => 'network_admin']))->get('https://canadamb.ca/admin')->assertOk()
            ->assertSee('Business ownership')->assertDontSee('Local time &amp; weather', false);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->get('https://canadamb.ca/admin/moderation?status=pending&q=desk')->assertOk()->assertSee('Review status');
        $this->get('https://canadamb.ca/admin/community?status=pending&q=meeting')->assertOk()->assertSee('id="threads"', false)->assertDontSee('Community review sections');
        $this->get('https://canadamb.ca/admin/jobs?status=pending&q=mechanic')->assertOk()->assertSee('Review status');
        $this->get('https://canadamb.ca/admin/audit?period=7&q=theme')->assertOk()->assertSee('audit entries');
        Audit::record('fixture.system-event', null, context: ['note' => 'PRIVATE_AUDIT_FIXTURE']);
        $reference = DB::table('audit_logs')->where('action', 'fixture.system-event')->value('id');
        $this->get('https://canadamb.ca/admin/audit?actor=system&site=network&reference='.$reference)->assertOk()
            ->assertSee('fixture.system-event')->assertDontSee('PRIVATE_AUDIT_FIXTURE');
        $this->get('https://canadamb.ca/admin/audit?actor=member&reference='.$reference)->assertOk()->assertDontSee('fixture.system-event');
        $this->getJson('https://canadamb.ca/admin/moderation?status=invalid')->assertUnprocessable();
    }

    public function test_admin_can_preview_a_new_community_but_activation_requires_readiness(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $base = 'https://canadamb.ca/admin/communities';
        $location = Location::where('slug', 'virden')->value('id');
        $this->actingAs($admin)->post($base, [
            'name' => 'VirdenMB', 'domain' => 'VIRDENMB.CA', 'location_id' => $location,
            'description' => 'Discover Virden.', 'subtitle' => '', 'tagline' => '',
            'accent_type' => 'solid', 'accent_colors' => '#B45309',
            'accent_thickness' => 4, 'accent_direction' => 90,
        ])->assertRedirect();
        $id = Site::where('name', 'VirdenMB')->value('id');
        $this->assertDatabaseHas('sites', ['id' => $id, 'subtitle' => 'Manitoba Community Network', 'tagline' => 'Your VirdenMB. Your community.']);
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->get("$base/$id/preview")->assertOk()->assertSee('VirdenMB')->assertDontSee('data-activity-counts', false);
            $queries = collect(DB::getQueryLog())->filter(function (array $query) {
                $sql = strtolower(str_replace(['"', chr(96)], '', $query['query']));

                return str_contains($sql, 'count(') && str_contains($sql, 'from messages as message');
            });
            $this->assertCount(0, $queries, 'A preview without activity navigation must not query unread messages.');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get('https://virdenmb.ca/')->assertNotFound();
        $this->post("$base/$id/status", ['status' => 'active'])->assertSessionHasErrors('status');
        $this->assertDatabaseHas('sites', ['id' => $id, 'status' => 'draft']);
        $draft = Site::findOrFail($id);
        $old = $draft->readinessVersion();
        $this->post("$base/$id/readiness", ['dns' => '1', 'version' => $old])->assertRedirect()->assertSessionHasNoErrors();
        $this->post("$base/$id/readiness", ['tls' => '1', 'version' => $old])->assertSessionHasErrors('version');
        $this->post("$base/$id/status", ['status' => 'active', 'version' => $old])->assertSessionHasErrors('version');
        $this->assertDatabaseHas('sites', ['id' => $id, 'status' => 'draft']);
        $this->assertNotNull($draft->fresh()->domain->dns_confirmed_at);
        $this->assertNull($draft->fresh()->domain->tls_confirmed_at);
        $draft->domain->update(['dns_confirmed_at' => now(), 'tls_confirmed_at' => now()]);
        Location::whereKey($location)->update(['selectable' => false]);
        $this->post("$base/$id/status", ['status' => 'active'])->assertSessionHasErrors('status');
        $this->assertDatabaseHas('sites', ['id' => $id, 'status' => 'draft']);
    }

    public function test_community_directory_filters_and_effective_configuration_are_read_only(): void
    {
        $base = 'https://canadamb.ca/admin/communities';
        $site = Site::where('code', 'brandon')->sole();
        $site->update(['overrides' => [
            'experience' => ['preset' => 'forest', 'clock' => 'hide', 'weather' => 'hide'],
            'manual_publication' => ['listings' => true],
        ]]);
        $site->domain->update(['dns_confirmed_at' => now(), 'tls_confirmed_at' => now()]);
        $this->actingAs(User::factory()->create())->get($base)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'network_admin']));
        $this->get($base.'?q=brandonmb.ca&status=active&readiness=confirmed')->assertOk()
            ->assertSee('1 matching portal.')->assertSee('Prairie Forest')->assertSee('New Marketplace listings')
            ->assertSee('data-admin-portal="'.$site->id.'"', false);
        $this->get($base.'?q=brandonmb.ca&readiness=incomplete')->assertOk()->assertSee('No communities match these filters.');
        $this->get($base.'?q=brandon&status=draft')->assertOk()->assertSee('No communities match these filters.');
        $this->getJson($base.'?status=invalid')->assertUnprocessable();
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_posting_location_is_enforced_by_web_and_api(): void
    {
        $user = User::factory()->withLaunchTerms()->create();
        $this->actingAs($user);
        $winnipeg = Location::where('slug', 'winnipeg')->value('id');
        $data = ['title' => 'Oak table', 'description' => 'A solid oak table.', 'price' => 100,
            'category' => 'furniture', 'condition' => 'good', 'location_id' => $winnipeg];
        $this->post('https://brandonmb.ca/marketplace', $data)->assertSessionHasErrors('location_id');
        $this->postJson('https://brandonmb.ca/api/v1/marketplace', $data)->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->assertDatabaseCount('listings', 0);
    }

    public function test_site_module_override_depends_on_the_published_global_permission(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $brandon = Site::where('code', 'brandon')->sole();
        $version = $brandon->configurationVersion();
        $input = [
            'name' => 'BrandonMB', 'description' => $brandon->description,
            'accent_type' => 'solid', 'accent_colors' => '#228855', 'accent_thickness' => 4, 'accent_direction' => 90,
            'modules' => ['businesses' => 'hide'], 'version' => $version,
        ];
        $url = "https://canadamb.ca/admin/communities/$brandon->id";
        $this->put($url, $input)->assertSessionHasNoErrors()->assertRedirect();
        $this->put($url, array_replace($input, ['name' => 'Stale Brandon name']))->assertSessionHasErrors('version');
        $this->assertSame('BrandonMB', $brandon->fresh()->name);
        $this->get('https://brandonmb.ca/businesses')->assertNotFound();
        $this->get('https://canadamb.ca/businesses')->assertOk();
        $this->get('https://brandonmb.ca/')->assertSee('--site-accent: #228855;', false);
        $this->get('https://canadamb.ca/')->assertSee('--site-accent: linear-gradient(', false)
            ->assertDontSee('--site-accent: #228855;', false)->assertSee('background:#228855', false);

        $this->post('https://canadamb.ca/admin/settings', [
            'modules' => ['businesses' => 1, 'marketplace' => 1, 'news' => 1],
        ])->assertRedirect();
        $this->get('https://brandonmb.ca/businesses')->assertOk();
    }
}
