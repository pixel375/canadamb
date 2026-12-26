<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NewsTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_scheduled_news_and_sensitive_two_editor_review_are_fail_closed(): void
    {
        $this->freezeSecond();
        $author = User::factory()->create(['role' => 'news_editor']);
        $reviewer = User::factory()->create(['role' => 'news_editor']);
        $source = NewsSource::create(['name' => 'Scheduling source', 'url' => 'https://source.example.test/', 'reuse' => 'summary-permitted', 'enabled' => true]);
        $base = 'https://canadamb.ca/admin/news';
        $payload = ['source_id' => $source->id, 'external_key' => 'scheduled', 'source_url' => 'https://source.example.test/scheduled', 'source_date' => today()->toDateString(), 'title' => 'Scheduled Manitoba fixture', 'body' => 'An original summary of a Manitoba public notice.', 'category' => 'municipal'];
        $this->actingAs($author)->post($base.'/draft', $payload)->assertRedirect()->assertSessionHasNoErrors();
        $item = NewsArticle::sole();
        $input = ['version' => $item->reviewVersion(), 'verification' => 'Checked source date and Manitoba relevance.', 'publish_at' => now()->addHours(2)->timezone('America/Winnipeg')->format('Y-m-d\\TH:i')];
        $this->post($base.'/'.$item->id.'/publish', $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->get('https://canadamb.ca/news/'.$item->id)->assertNotFound();
        $this->get('https://canadamb.ca/sitemap.xml')->assertDontSee('/news/'.$item->id);
        $this->travel(3)->hours();
        $this->get('https://canadamb.ca/news/'.$item->id)->assertOk();
        $source->update(['reuse' => 'link-only']);
        $this->get('https://canadamb.ca/news/'.$item->id)->assertNotFound();
        $source->update(['reuse' => 'summary-permitted']);
        $this->post($base.'/draft', array_replace($payload, ['external_key' => 'sensitive', 'source_url' => 'https://source.example.test/sensitive', 'category' => 'safety', 'title' => 'Sensitive Manitoba fixture']))->assertRedirect()->assertSessionHasNoErrors();
        $sensitive = NewsArticle::where('external_key', 'sensitive')->sole();
        $input = ['version' => $sensitive->reviewVersion(), 'verification' => 'Checked source date and Manitoba relevance.', 'corroboration_url' => 'https://independent.example.test/notice'];
        $path = $base.'/'.$sensitive->id;
        $this->post($path.'/publish', $input)->assertSessionHasErrors('verification');
        $this->post($path.'/sensitive-review', $input)->assertForbidden();
        $this->actingAs($reviewer)->post($path.'/sensitive-review', $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($path.'/publish', $input)->assertSessionHasErrors('verification');
        $this->actingAs($author)->put($path.'/draft', ['version' => $input['version'], 'title' => 'Temporary headline', 'body' => $sensitive->body, 'category' => 'safety', 'sensitive' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->put($path.'/draft', ['version' => $sensitive->fresh()->reviewVersion(), 'title' => $sensitive->title, 'body' => $sensitive->body, 'category' => 'safety', 'sensitive' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $newVersion = $sensitive->fresh()->reviewVersion();
        $this->assertNotSame($input['version'], $newVersion);
        $input['version'] = $newVersion;
        $this->post($path.'/publish', $input)->assertSessionHasErrors('verification');
        $this->actingAs($reviewer)->post($path.'/sensitive-review', $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($author)->post($path.'/publish', $input + ['title' => 'Changed headline'])->assertSessionHasErrors('verification');
        // An approved revision is not authorization if the reviewing editor loses their role.
        $reviewer->forceFill(['role' => User::factory()->create()->fresh()->role])->save();
        $this->post($path.'/publish', $input)->assertForbidden();
        $reviewer->forceFill(['role' => 'news_editor'])->save();
        // Changed source permissions invalidate the old independent review, even in the same second.
        $source->update(['reuse_notes' => 'Updated source permission evidence.']);
        $this->post($path.'/publish', $input)->assertSessionHasErrors('verification');
        $this->actingAs($reviewer)->post($path.'/sensitive-review', $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($author)->post($path.'/publish', $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->get('https://canadamb.ca/news/'.$sensitive->id)->assertOk();
    }

    public function test_withdrawing_a_notice_removes_only_that_article_from_both_portals(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        $editor = User::factory()->create(['role' => 'news_editor']);
        $member = User::factory()->create();
        $source = NewsSource::create(['name' => 'Lifecycle fixture source', 'url' => 'https://lifecycle.example.test/', 'reuse' => 'summary-permitted', 'enabled' => true]);
        $location = Location::where('slug', 'brandon')->sole();
        $articles = [];
        foreach (['Timed notice fixture', 'Evergreen article fixture'] as $title) {
            $key = str($title)->slug()->toString();
            $url = 'https://lifecycle.example.test/'.$key;
            $articles[] = NewsArticle::create([
                'source_id' => $source->id, 'location_id' => $location->id, 'external_key' => $key,
                'source_url' => $url, 'source_hash' => hash('sha256', $url), 'input_hash' => hash('sha256', $url),
                'source_date' => today()->toDateString(), 'title' => $title, 'body' => 'Independently reviewed fixture.',
                'category' => 'municipal', 'status' => 'published', 'published_at' => now(),
            ]);
        }
        [$notice, $evergreen] = $articles;
        $url = 'https://canadamb.ca/admin/news/'.$notice->id.'/withdraw';
        $data = ['version' => $notice->fresh()->reviewVersion(), 'verification' => 'The original event is over.'];
        $this->actingAs($member)->post($url, $data)->assertForbidden();
        $this->actingAs($editor)->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();

        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/news')->assertOk()->assertDontSee($notice->title)->assertSee($evergreen->title);
            $this->get($host.'/news/'.$notice->id)->assertNotFound();
            $this->get($host.'/news/'.$evergreen->id)->assertOk()->assertSee($source->name);
        }
        $this->get('https://brandonmb.ca/sitemap.xml')->assertOk()
            ->assertDontSee('/news/'.$notice->id.'</loc>', false)->assertSee('/news/'.$evergreen->id.'</loc>', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'news.withdrawn', 'actor_id' => $editor->id]);
        $this->assertSame('withdrawn', $notice->fresh()->status);
    }

    public function test_news_pagination_keeps_explicit_province_scope_and_validated_filters(): void
    {
        $source = NewsSource::create(['name' => 'Pagination source', 'url' => 'https://source.example.test/', 'reuse' => 'summary-permitted', 'enabled' => true]);
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        for ($i = 1; $i <= 19; $i++) {
            $url = 'https://source.example.test/news/'.$i;
            NewsArticle::create([
                'source_id' => $source->id, 'location_id' => $i === 1 ? $winnipeg : $brandon,
                'external_key' => (string) $i, 'source_url' => $url, 'source_hash' => hash('sha256', $url),
                'input_hash' => hash('sha256', $url), 'source_date' => today()->toDateString(),
                'title' => 'Pagination notice '.$i, 'body' => 'An independently reviewed public notice.',
                'category' => 'municipal', 'status' => 'published', 'published_at' => now(),
            ]);
        }

        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca' => 19, 'https://brandonmb.ca' => 18] as $host => $total) {
                foreach (['', '&category=municipal', '&category=roads', '&page=2'] as $suffix) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/news?location=&q=Pagination&period=7&source='.$source->id.$suffix)->assertOk();
                    $this->assertSame($total, (int) $page->viewData('categoryCounts')->sum());
                    $this->assertSame($suffix === '&category=roads' ? 0 : $total, $page->viewData('items')->total());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from news_articles')), 'News pagination must reuse topic totals.');
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'category, count(*) as total') && str_contains($sql, 'from news_articles')));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $page = $this->withCookie('canadamb_community', 'brandon')
            ->get('https://canadamb.ca/news?location=&q=Pagination&extra=discard')->assertOk();
        $next = $page->viewData('items')->nextPageUrl();
        $this->assertNotNull($next);
        $this->assertStringContainsString('location=', $next);
        $this->assertStringContainsString('q=Pagination', $next);
        $this->assertStringNotContainsString('extra=', $next);
        $this->get($next)->assertOk()->assertSee('Pagination notice 1</a>', false)->assertDontSee('Read article');
        $this->get('https://canadamb.ca/news?period=7')->assertRedirect('/news?period=7&location=brandon');
        $this->get('https://canadamb.ca/news?period=7&location=')->assertOk()->assertSee('class="more-filters" data-expanded="true"', false);
        $this->get('https://brandonmb.ca/news?location=winnipeg&q=Pagination')->assertOk()->assertDontSee('Pagination notice 1</a>', false);
        $local = NewsArticle::where('title', 'Pagination notice 2')->sole();
        $remote = NewsArticle::where('title', 'Pagination notice 1')->sole();
        $this->get('https://canadamb.ca/news/'.$local->id.'?browse=')->assertOk()
            ->assertSee('href="/news?location="', false)->assertSee('href="/news?category=municipal&amp;location="', false)
            ->assertSee('href="/jobs?location="', false);
        $this->get('https://canadamb.ca/news')->assertRedirect('/news?location=brandon');
        $this->get('https://brandonmb.ca/news/'.$remote->id.'?browse=')->assertNotFound();
    }

    public function test_authenticated_idempotent_submission_requires_editorial_review_before_publication(): void
    {
        config(['network.news_ingest_token' => str_repeat('x', 40)]);
        $place = Location::where('slug', 'brandon')->sole();
        $source = NewsSource::create([
            'name' => 'An official source', 'url' => 'https://source.example.test/', 'coverage_location_id' => $place->id,
            'reuse' => 'summary-permitted', 'enabled' => true,
        ]);
        $payload = [
            'source_id' => $source->id, 'external_key' => '12345',
            'source_url' => 'https://source.example.test/news/council',
            'title' => 'Brandon council scheduled a public meeting',
            'body' => 'The source posted the date and public attendance details for the next council meeting.',
            'category' => 'municipal', 'source_date' => now()->toDateString(), 'sensitive' => false,
        ];
        $uri = 'https://canadamb.ca/api/v1/news/ingest';
        $this->postJson($uri, $payload)->assertUnauthorized();
        $response = $this->withToken(str_repeat('x', 40))->postJson($uri, $payload)->assertCreated()->assertJsonPath('status', 'draft');
        $id = $response->json('id');
        $this->postJson($uri, $payload)->assertOk()->assertJsonPath('id', $id);
        $this->postJson($uri, array_replace($payload, ['sensitive' => true]))->assertConflict();
        $this->postJson($uri, array_replace($payload, ['source_url' => 'https://irrelevant.example.test/story']))->assertUnprocessable();
        $this->assertDatabaseCount('news_articles', 1);
        $this->get('https://brandonmb.ca/news')->assertOk()->assertDontSee($payload['title']);

        $this->actingAs(User::factory()->create(['role' => 'news_editor']))
            ->get('https://canadamb.ca/admin/news')->assertOk()->assertSee($payload['title']);
        $version = NewsArticle::findOrFail($id)->reviewVersion();
        $edit = "https://canadamb.ca/admin/news/$id/edit";
        $save = "https://canadamb.ca/admin/news/$id/draft";
        $history = "https://canadamb.ca/admin/news/$id/history";
        $draft = ['version' => $version, 'title' => $payload['title'], 'body' => 'An updated summary prepared for independent editorial review.', 'category' => 'municipal', 'sensitive' => '0'];
        $this->get($edit)->assertOk()->assertSee('Save without publication');
        $this->put($save, $draft)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('news_articles', ['id' => $id, 'status' => 'draft', 'body' => $draft['body']]);
        $this->get('https://brandonmb.ca/news')->assertDontSee($payload['title']);
        $this->put($save, $draft)->assertSessionHasErrors('version');
        $this->get($history)->assertOk()->assertSee($payload['body'])->assertDontSee($draft['body']);
        $this->actingAs(User::factory()->create())->get($history)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'news_editor']));
        $version = NewsArticle::findOrFail($id)->reviewVersion();
        $review = ['version' => $version, 'verification' => 'Checked the stated date and details against the original public notice.'];
        $this->post("https://canadamb.ca/admin/news/$id/publish", $review)->assertRedirect();
        $this->post("https://canadamb.ca/admin/news/$id/publish", $review)->assertConflict();
        $this->get($edit)->assertNotFound();
        $this->get($history)->assertOk()->assertSee($draft['body']);
        $this->get('https://brandonmb.ca/news')->assertSee($payload['title'])->assertSee('Browse news topics');
        $this->get('https://canadamb.ca/news?location=brandon&category=municipal&period=7&source='.$source->id)
            ->assertOk()->assertSee($payload['title'])->assertSee($source->name);
        $this->get('https://canadamb.ca/news?location=elkhorn&source='.$source->id)->assertOk()->assertDontSee($payload['title']);
        $this->get('https://brandonmb.ca/news?category=roads')->assertOk()->assertDontSee($payload['title']);
        $this->getJson('https://brandonmb.ca/news?period=2')->assertUnprocessable();
        $this->get('https://canadamb.ca/news')->assertSee($payload['title']);
        $this->get("https://brandonmb.ca/news/$id")->assertOk()->assertSee($payload['source_url'])->assertSee($source->name)->assertSee('Sources and dates')->assertSee('Read original source');
        $this->get("https://canadamb.ca/news/$id")->assertOk()->assertSee($payload['title'])->assertSee($source->name);
        $this->get('https://brandonmb.ca/sitemap.xml')->assertSee("https://brandonmb.ca/news/$id");
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $html = $this->get($host.'/news/'.$id)->assertOk()->getContent();
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches));
            $schema = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('Article', $schema['@type']);
            $this->assertSame("https://brandonmb.ca/news/$id", $schema['url']);
            $this->assertSame($payload['source_url'], $schema['citation']);
        }
        $this->get('https://canadamb.ca/sitemap.xml')->assertDontSee("/news/$id");
    }
}
