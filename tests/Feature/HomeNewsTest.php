<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeNewsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_homepage_shows_the_four_latest_eligible_headlines_in_each_scope(): void
    {
        $this->travelTo('2026-12-26 18:00:00');
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $source = $this->source('Manitoba Fixture Publisher');
        $local = collect();
        foreach (range(1, 5) as $index) {
            $local->push($this->article($source, 'Brandon notice '.$index, [
                'location_id' => $brandon->id,
                'published_at' => now()->subHours(6 - $index),
            ]));
        }
        $remote = $this->article($source, 'Winnipeg notice', ['location_id' => $winnipeg->id]);
        $province = $this->article($source, 'Manitoba-wide notice');

        $this->article($source, 'Scheduled local notice', ['location_id' => $brandon->id, 'published_at' => now()->addHour()]);
        $this->article($source, 'Draft local notice', ['location_id' => $brandon->id, 'status' => 'draft']);
        $this->article($source, 'Withdrawn local notice', ['location_id' => $brandon->id, 'status' => 'withdrawn']);
        $this->article($this->source('Disabled Fixture Publisher', ['enabled' => false]), 'Disabled source notice', ['location_id' => $brandon->id]);
        $this->article($this->source('Link-only Fixture Publisher', ['reuse' => 'link-only']), 'Unapproved source notice', ['location_id' => $brandon->id]);

        $localIds = $local->reverse()->take(4)->pluck('id')->values()->all();
        $provinceIds = [$province->id, $remote->id, $local[4]->id, $local[3]->id];
        $firstLocalPath = '/news/'.$local[4]->id;

        foreach ([
            ['https://canadamb.ca', '/', '/news', '/news/'.$province->id, 'Manitoba', $provinceIds],
            ['https://canadamb.ca', '/?location=brandon', '/news?location=brandon', $firstLocalPath.'?browse=brandon', 'Brandon', $localIds],
            ['https://brandonmb.ca', '/?location=winnipeg', '/news', $firstLocalPath, 'Brandon', [$local[4]->id, $local[3]->id, $local[2]->id, $province->id]],
        ] as [$host, $home, $index, $headline, $geography, $ids]) {
            $page = $this->get($host.$home)->assertOk()
                ->assertViewHas('articles', fn ($articles) => $articles->modelKeys() === $ids)
                ->assertSee('href="'.$index.'" class="home-explore-link"', false)
                ->assertSee('href="'.$index.'">All news</a>', false)
                ->assertSee('href="'.$headline.'"', false)
                ->assertSee('<p class="section-label">'.$geography.'</p>', false)
                ->assertSee('Manitoba Fixture Publisher · <time datetime="2026-12-24">Dec 24, 2026</time>', false)
                ->assertDontSee('No published news here yet')
                ->assertDontSee('This fixture body belongs on the News detail page.');
            $this->assertSame(1, substr_count($page->getContent(), '>All news</a>'));
            $this->get($host.$headline)->assertOk();
            $this->get($host.$index)->assertOk();
        }

        $this->withCookie('canadamb_community', 'brandon')->get('https://canadamb.ca/?location=')->assertOk()
            ->assertViewHas('articles', fn ($articles) => $articles->modelKeys() === $provinceIds)
            ->assertSee('href="/news?location=">All news</a>', false)
            ->assertSee('href="/news/'.$province->id.'?browse="', false)
            ->assertCookieMissing('canadamb_community');
    }

    public function test_enabled_homepages_have_one_news_link_when_their_scope_is_empty(): void
    {
        foreach (['https://canadamb.ca/' => '/news', 'https://brandonmb.ca/' => '/news', 'https://canadamb.ca/?location=virden' => '/news?location=virden'] as $home => $index) {
            $page = $this->get($home)->assertOk()
                ->assertSee('No published news here yet')
                ->assertSee('href="'.$index.'" class="home-explore-link"', false)
                ->assertSee('href="'.$index.'">All news</a>', false)
                ->assertDontSee('class="panel home-news-card"', false);
            $this->assertSame(1, substr_count($page->getContent(), '>All news</a>'));
        }
    }

    public function test_a_local_module_override_hides_the_homepage_news_section(): void
    {
        $brandon = Site::where('code', 'brandon')->sole();
        $article = $this->article($this->source('Module Fixture Publisher'), 'Only the enabled site can show this notice', [
            'location_id' => $brandon->location_id,
            'source_date' => today()->toDateString(),
        ]);
        $brandon->update(['overrides' => ['modules' => ['news' => false]]]);

        $this->get('https://brandonmb.ca/')->assertOk()
            ->assertViewHas('articles', fn ($articles) => $articles->isEmpty())
            ->assertDontSee('id="news-title"', false)
            ->assertDontSee('href="/news" class="home-explore-link"', false)
            ->assertDontSee('>All news</a>', false)
            ->assertDontSee($article->title);
        $this->get('https://brandonmb.ca/news')->assertNotFound();
        $this->get('https://canadamb.ca/?location=brandon')->assertOk()->assertSee($article->title);
    }

    private function source(string $name, array $attributes = []): NewsSource
    {
        return NewsSource::create($attributes + [
            'name' => $name,
            'url' => 'https://source.example.test/',
            'reuse' => 'summary-permitted',
            'enabled' => true,
        ]);
    }

    private function article(NewsSource $source, string $title, array $attributes = []): NewsArticle
    {
        $key = str($title)->slug()->toString();
        $url = $source->url.$key;

        return NewsArticle::create($attributes + [
            'source_id' => $source->id,
            'external_key' => $key,
            'source_url' => $url,
            'source_hash' => hash('sha256', $url),
            'input_hash' => hash('sha256', $url),
            'source_date' => '2026-12-24',
            'title' => $title,
            'body' => 'This fixture body belongs on the News detail page.',
            'category' => 'municipal',
            'status' => 'published',
            'published_at' => now(),
        ]);
    }
}
