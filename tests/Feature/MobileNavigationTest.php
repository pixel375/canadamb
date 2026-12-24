<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_the_mobile_and_desktop_navigation_has_real_destinations_on_both_hosts(): void
    {
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get("https://$host/")
                ->assertOk()
                ->assertSee('id="site-menu-open"', false)
                ->assertSee('aria-controls="site-drawer" aria-haspopup="dialog" aria-expanded="false"', false)
                ->assertSee('id="site-drawer"', false)
                ->assertSee('href="#main">Skip to content', false)
                ->assertSee('<main id="main" tabindex="-1"', false)
                ->assertSee('class="site-drawer-search"', false)
                ->assertSee('class="search-disclosure home-search-disclosure"', false)
                ->assertDontSee('class="search-disclosure home-search-disclosure" open', false)
                ->assertSee('class="button button-primary site-drawer-post"', false)
                ->assertSee('class="desktop-real-estate"', false)
                ->assertSee('class="mobile-tab-bar"', false)
                ->assertSee('href="/account/messages"', false)
                ->assertSee('href="/account/notifications"', false)
                ->assertSee('aria-label="Sign in"', false)
                ->assertDontSee('href="/account/settings"', false)
                ->assertSee('Businesses', false)
                ->assertSee('Discussions', false)
                ->assertSee('href="/about"', false)
                ->assertSee('href="/contact"', false)
                ->assertSee('id="theme-choice-mobile"', false);
        }

        $this->actingAs(User::factory()->create())
            ->get('https://canadamb.ca/')
            ->assertOk()
            ->assertSee('href="/account/profile"', false)
            ->assertSee('href="/account/settings"', false);
    }

    public function test_search_filters_are_collapsed_initially_and_active_filters_are_visible(): void
    {
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            foreach (['marketplace', 'businesses', 'jobs', 'news', 'community', 'events', 'real-estate'] as $page) {
                $base = "https://$host/$page";
                $pattern = '/<details class="(?:search-disclosure(?: browse-sidebar)?|property-search-panel browse-sidebar)"([^>]*)>/';
                $empty = $this->get($base)->assertOk()->getContent();
                preg_match($pattern, $empty, $initial);
                $this->assertArrayHasKey(1, $initial, $page.' must render a filter disclosure');
                $this->assertDoesNotMatchRegularExpression('/\\bopen\\b/', $initial[1], $page);

                $response = $this->get($base.'?q=test')->assertOk()->getContent();
                preg_match($pattern, $response, $filtered);
                $this->assertArrayHasKey(1, $filtered, $page);
                if (in_array($page, ['marketplace', 'businesses', 'jobs', 'real-estate', 'community', 'events'], true)) {
                    if (in_array($page, ['jobs', 'real-estate'], true)) {
                        $this->assertMatchesRegularExpression('/\\bopen\\b/', $filtered[1], $page);
                    } else {
                        $this->assertDoesNotMatchRegularExpression('/\\bopen\\b/', $filtered[1], $page);
                    }
                    $this->assertStringContainsString('1 active filter', $response, $page);
                } else {
                    $this->assertDoesNotMatchRegularExpression('/\\bopen\\b/', $filtered[1], $page);
                }
                $this->assertStringContainsString('value="test"', $response, $page.' must retain the submitted query');
            }

            foreach (['jobs?sort=deadline', 'businesses?sort=newest', 'marketplace?sort=price_asc', 'real-estate?bedrooms=0'] as $route) {
                $response = $this->get("https://$host/$route")->assertOk()->getContent();
                preg_match($pattern, $response, $filtered);
                $this->assertArrayHasKey(1, $filtered, $route);
                if (str_starts_with($route, 'marketplace') || str_starts_with($route, 'businesses')) {
                    $this->assertDoesNotMatchRegularExpression('/\\bopen\\b/', $filtered[1], $route);
                } else {
                    $this->assertMatchesRegularExpression('/\\bopen\\b/', $filtered[1], $route);
                }
                $this->assertStringContainsString('1 active filter', $response, $route);
                $this->assertMatchesRegularExpression('/<details class="more-filters" data-expanded="true"[^>]*\\bopen\\b/', $response, $route);
            }
        }
    }

    public function test_account_section_shortcuts_only_link_to_rendered_settings_on_both_portals(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $html = $this->get("https://$host/account/settings")->assertOk()
                ->assertDontSee('aria-label="Settings sections"', false)->getContent();
            $this->assertStringNotContainsString('class="section-links"', $html);
        }
    }

    public function test_saved_inventory_disclosures_are_server_rendered_and_ignore_default_sort(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            foreach (['saved', 'saved-jobs'] as $path) {
                $base = "https://$host/account/$path";
                $default = $this->get($base.'?sort=recent')->assertOk()->getContent();
                $this->assertMatchesRegularExpression('/<details class="search-disclosure compact-search-disclosure saved-search-disclosure"\\s*>/', $default);
                $active = $this->get($base.'?q=0')->assertOk()->assertSee('1 active filter')->getContent();
                $this->assertMatchesRegularExpression('/<details class="search-disclosure compact-search-disclosure saved-search-disclosure"\\s*>/', $active);
            }
        }
    }

    public function test_community_workspace_filters_expand_for_actual_criteria_on_both_portals(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            foreach (['discussions' => 'newest', 'replies' => 'newest', 'events' => 'recent'] as $path => $sort) {
                $base = "https://$host/account/$path";
                $initial = $this->get($base.'?sort='.$sort)->assertOk()->getContent();
                $this->assertMatchesRegularExpression('/<details class="search-disclosure owner-search-disclosure"\\s*>/', $initial);
                $filtered = $this->get($base.'?q=0')->assertOk()->assertSee('1 active filter')->getContent();
                $this->assertMatchesRegularExpression('/<details class="search-disclosure owner-search-disclosure"\\s+open\\s*>/', $filtered);
            }
        }
    }

    public function test_admin_review_filters_are_visible_when_applied(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        foreach (['moderation', 'community', 'jobs'] as $path) {
            $base = 'https://canadamb.ca/admin/'.$path;
            $initial = $this->get($base)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<details class="admin-queue-filters search-disclosure"\\s*>/', $initial);
            $filtered = $this->get($base.'?status=pending&q=0')->assertOk()->assertSee('2 active filters')->getContent();
            $this->assertMatchesRegularExpression('/<details class="admin-queue-filters search-disclosure"\\s+open\\s*>/', $filtered);
        }
    }

    public function test_admin_navigation_is_a_compact_responsive_disclosure(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)->get('https://canadamb.ca/admin')
            ->assertOk()
            ->assertSee('class="admin-nav-disclosure" open', false)
            ->assertSee('Administration sections')
            ->assertSee('class="admin-nav-links"', false)
            ->assertSee('Moderation inbox')
            ->assertDontSee('Discussions &amp; events', false);
    }

    public function test_member_profiles_are_public_without_email_and_account_settings_are_private(): void
    {
        $member = User::factory()->create([
            'name' => 'Public Member',
            'email' => 'private-member@example.test',
        ]);

        $this->get('https://brandonmb.ca/users/'.$member->id)
            ->assertOk()
            ->assertSee('Public Member')
            ->assertSee('Member since')
            ->assertDontSee('private-member@example.test');

        $this->get('https://canadamb.ca/account/settings')->assertRedirect();
        $this->actingAs($member)->get('https://canadamb.ca/account/settings')
            ->assertOk()->assertSee('private-member@example.test');
        $this->post('https://canadamb.ca/account/settings', ['name' => 'Updated Member', 'version' => $member->profileVersion()])
            ->assertRedirect('/account/settings')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $member->id, 'name' => 'Updated Member']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $member->id, 'action' => 'user.profile-updated']);
        $this->get('https://canadamb.ca/users/'.$member->id)
            ->assertOk()->assertSee('Updated Member');
    }
}
