<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BrowseFilterChipsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected $seeder = DatabaseSeeder::class;

    public function test_removing_radius_or_community_preserves_unrelated_job_filters_and_resets_page(): void
    {
        $page = $this->get('https://canadamb.ca/jobs?location=Brandon&radius=50&sort=nearest&type=full-time&q=0&page=2')->assertOk();
        $radius = $this->chip($page, 'Distance: 50 km');
        $this->assertEquals(['q' => '0', 'location' => 'Brandon', 'type' => 'full-time'], $this->chipQuery($radius));
        $this->get('https://canadamb.ca'.$radius)->assertOk();

        $community = $this->chip($page, 'Community: Brandon');
        $this->assertEquals(['q' => '0', 'type' => 'full-time', 'location' => ''], $this->chipQuery($community));
        $this->get('https://canadamb.ca'.$community)->assertOk();
    }

    public function test_removing_pay_period_clears_only_dependent_compensation_criteria(): void
    {
        $page = $this->get('https://canadamb.ca/jobs?location=&pay_unit=hour&minimum_pay=0&sort=pay-high&q=0')->assertOk();
        $page->assertSee('Remove Minimum pay: $0');
        $url = $this->chip($page, 'Pay period: Hourly');
        $this->assertEquals(['q' => '0', 'location' => ''], $this->chipQuery($url));
        $this->get('https://canadamb.ca'.$url)->assertOk();
    }

    public function test_other_browse_sections_preserve_scope_when_removing_one_filter(): void
    {
        foreach ([
            '/businesses?location=brandon&contact=website&q=0' => 'Contact: Website',
            '/events?location=brandon&period=week&q=0' => 'Period: Next 7 days',
            '/community?location=brandon&topics=unanswered&q=0' => 'Topics: Unanswered and open',
            '/business-updates?location=brandon&type=promotion&q=0' => 'Type: Promotions',
        ] as $route => $label) {
            $page = $this->get('https://canadamb.ca'.$route)->assertOk();
            $url = $this->chip($page, $label);
            $this->assertEquals(['q' => '0', 'location' => 'brandon'], $this->chipQuery($url));
            $this->assertSame(parse_url($route, PHP_URL_PATH), parse_url($url, PHP_URL_PATH));
            $this->get('https://canadamb.ca'.$url)->assertOk();
        }

        $page = $this->get('https://brandonmb.ca/jobs?location=Winnipeg&radius=50&q=0')->assertOk();
        $page->assertDontSee('Remove Community:')->assertDontSee('Remove Distance:');
        $this->assertSame('/jobs', $this->chip($page, 'Keywords: 0'));
    }

    private function chip(TestResponse $response, string $label): string
    {
        $pattern = '/href="([^"]+)" aria-label="Remove '.preg_quote($label, '/').'"/u';
        $this->assertSame(1, preg_match($pattern, $response->getContent(), $matches));

        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function chipQuery(string $url): array
    {
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);

        return $query;
    }
}
