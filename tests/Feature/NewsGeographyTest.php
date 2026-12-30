<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Models\Site;
use App\Support\News;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Tests\TestCase;

class NewsGeographyTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->assertTrue(app()->environment('testing'));
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_brandon_news_blends_local_westman_and_province_without_scope_leaks(): void
    {
        $source = $this->source();
        $brandon = Location::where('slug', 'brandon')->sole();
        $virden = Location::where('slug', 'virden')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $province = $this->published($source, 'Province-wide geography fixture');
        $local = $this->published($source, 'Brandon geography fixture', $brandon);
        $westman = $this->published($source, 'Virden geography fixture', $virden);
        $away = $this->published($source, 'Winnipeg geography fixture', $winnipeg);

        $this->get('https://brandonmb.ca/news')->assertOk()->assertSeeInOrder([$local->title, $westman->title, $province->title])
            ->assertDontSee($away->title);
        $this->get('https://brandonmb.ca/')->assertOk()->assertSeeInOrder([$local->title, $westman->title, $province->title])
            ->assertDontSee($away->title);
        $this->get('https://brandonmb.ca/news/'.$province->id)->assertOk()
            ->assertSee('<link rel="canonical" href="https://canadamb.ca/news/'.$province->id.'">', false);
        $this->get('https://brandonmb.ca/news/'.$away->id)->assertNotFound();
        $this->get('https://canadamb.ca/news')->assertOk()->assertSee($away->title)->assertSee($province->title);
        $this->get('https://canadamb.ca/news?location=winnipeg')->assertOk()->assertSee($away->title)->assertDontSee($westman->title);

        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        $this->get('https://brandonmb.ca/sitemap.xml')->assertOk()
            ->assertSee('https://brandonmb.ca/news/'.$local->id)
            ->assertDontSee('https://brandonmb.ca/news/'.$province->id)
            ->assertDontSee('https://brandonmb.ca/news/'.$westman->id);
    }

    public function test_secondary_communities_are_transactional_and_preserve_the_primary_canonical(): void
    {
        if (! News::additionalLocationsAvailable()) {
            $this->artisan('migrate', ['--path' => 'database/news-automation/2026_12_26_000003_create_news_article_locations.php'])
                ->assertSuccessful();
        }
        $source = $this->source();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $data = $this->input($source, 'Multi-community geography fixture', $winnipeg);
        $news = app(News::class);
        $article = $news->intake($data + ['location_ids' => [$brandon->id]]);
        $this->assertSame($article->id, $news->intake($data + ['location_ids' => [$brandon->id, $winnipeg->id]])->id);
        $this->assertTrue(News::publicationLocationsValid($article));
        $article->forceFill(['status' => 'published', 'published_at' => now()])->save();

        $this->get('https://brandonmb.ca/news/'.$article->id)->assertOk()->assertSee('Winnipeg, Brandon')
            ->assertSee('<link rel="canonical" href="https://canadamb.ca/news/'.$article->id.'">', false);
        $this->get('https://canadamb.ca/news?location=brandon')->assertOk()->assertSee($article->title);

        $brandon->forceFill(['selectable' => false])->save();
        $this->assertFalse(News::publicationLocationsValid($article));
        $this->get('https://brandonmb.ca/news/'.$article->id)->assertNotFound();
    }

    public function test_new_community_shares_provincial_news_without_expanding_canonical_scope(): void
    {
        $virden = Location::where('slug', 'virden')->sole();
        $site = Site::create([
            'code' => 'virden', 'name' => 'VirdenMB', 'status' => 'active',
            'location_id' => $virden->id, 'description' => 'Virden community',
            'subtitle' => 'Manitoba', 'tagline' => 'Virden community',
            'accent' => ['type' => 'solid', 'colors' => ['#123456'], 'thickness' => 4, 'direction' => 90],
        ]);
        $site->domain()->create(['host' => 'virdenmb.test']);
        $source = $this->source();
        $local = $this->published($source, 'Virden community fixture', $virden);
        $province = $this->published($source, 'Manitoba news fixture');
        $other = $this->published($source, 'Neighbouring news fixture', Location::where('slug', 'brandon')->sole());
        $host = 'https://virdenmb.test';

        foreach (['/', '/news'] as $path) {
            $this->get($host.$path)->assertOk()->assertSeeInOrder([$local->title, $province->title])->assertDontSee($other->title);
        }
        $this->get($host.'/news/'.$province->id)->assertOk()
            ->assertSee('<link rel="canonical" href="https://canadamb.ca/news/'.$province->id.'">', false);

        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        $this->get($host.'/sitemap.xml')->assertOk()->assertSee($host.'/news/'.$local->id)
            ->assertDontSee($host.'/news/'.$province->id)->assertDontSee($host.'/news/'.$other->id);
        $this->get('https://canadamb.ca/sitemap.xml')->assertOk()
            ->assertSee('https://canadamb.ca/news/'.$province->id)->assertDontSee('https://canadamb.ca/news/'.$local->id);
    }

    private function source(): NewsSource
    {
        return NewsSource::create([
            'name' => 'Geography fixture source', 'url' => 'https://source.example.test',
            'reuse' => 'summary-permitted', 'enabled' => true,
        ]);
    }

    private function input(NewsSource $source, string $title, ?Location $place): array
    {
        $key = str($title)->slug()->toString();

        return [
            'source_id' => $source->id, 'external_key' => $key, 'source_url' => 'https://source.example.test/'.$key,
            'source_date' => today()->toDateString(), 'location_id' => $place?->id,
            'title' => $title, 'body' => 'An independently reviewed Manitoba public information fixture.', 'category' => 'municipal',
        ];
    }

    private function published(NewsSource $source, string $title, ?Location $place = null): NewsArticle
    {
        $article = app(News::class)->intake($this->input($source, $title, $place));
        $article->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return $article;
    }
}
