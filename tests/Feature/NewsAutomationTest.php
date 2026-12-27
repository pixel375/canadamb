<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Models\User;
use App\Support\NetworkSettings;
use App\Support\NewsAutomationSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class NewsAutomationTest extends TestCase
{
    use DatabaseMigrations;

    private const API = 'https://canadamb.ca/api/v1/news/automation';

    private const ADMIN = 'https://canadamb.ca/admin/news/automation';

    private const TOKEN = 'test-news-automation-only-credential-not-live';

    private const MANUAL_TOKEN = 'test-existing-manual-news-intake-token';

    public function runDatabaseMigrations(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_scoped_token_auth_owner_settings_and_schema_hold(): void
    {
        config(['network.news_ingest_token' => self::MANUAL_TOKEN, 'news-automation.token' => self::TOKEN]);
        $this->getJson(self::API.'/configuration')->assertUnauthorized();
        $this->postJson(self::API.'/locations', ['names' => ['Brandon']])->assertUnauthorized();
        $this->withToken(self::MANUAL_TOKEN)->getJson(self::API.'/configuration')->assertUnauthorized();
        $this->withToken(self::TOKEN)->getJson('https://brandonmb.ca/api/v1/news/automation/configuration')->assertNotFound();
        $this->getJson(self::API.'/configuration')->assertOk()->assertJsonPath('available', false)
            ->assertJsonPath('settings', NewsAutomationSettings::DEFAULTS)
            ->assertDontSee(self::TOKEN);
        $this->getJson(self::API.'/configuration?token=wrong-channel')->assertBadRequest();
        $this->postJson('https://canadamb.ca/api/v1/news/ingest', [])->assertUnauthorized();

        $owner = User::factory()->create(['role' => 'super_admin']);
        $editor = User::factory()->create(['role' => 'news_editor']);
        $this->actingAs($editor)->get(self::ADMIN)->assertForbidden();
        $this->put(self::ADMIN)->assertForbidden();
        $this->actingAs($owner)->get(self::ADMIN)->assertOk()->assertSee('receipt tables are unavailable')->assertDontSee(self::TOKEN);
        $versions = $this->settingsInput();
        $ineligible = $this->source('unapproved.example.test', reuse: 'unreviewed');
        $this->put(self::ADMIN, array_replace($versions, ['source_ids' => [$ineligible->id]]))->assertSessionHasErrors('source_ids');
        $this->put(self::ADMIN, array_replace($versions, ['daily_limit' => 5]))->assertSessionHasErrors('daily_limit');
        $this->put(self::ADMIN, array_replace($versions, ['mode' => 'automatic']))->assertRedirect()->assertSessionHasNoErrors();
        $this->put(self::ADMIN, $versions)->assertSessionHasErrors('configuration_version');
        $this->getJson(self::API.'/configuration')->assertOk()->assertJsonPath('settings.mode', 'automatic')
            ->assertJsonPath('available', false);
        $this->postJson(self::API.'/runs', ['request_id' => (string) Str::uuid()])->assertServiceUnavailable();

        config(['news-automation.intake_approved' => true]);
        $this->postJson(self::API.'/runs', ['request_id' => (string) Str::uuid()])->assertServiceUnavailable();
        $this->postJson(self::API.'/locations', ['names' => ['Brandon']])->assertServiceUnavailable();
        $this->assertFalse(NewsAutomationSettings::schemaAvailable());
        $this->assertDatabaseCount('news_articles', 0);
    }

    public function test_location_lookup_is_bounded_and_matches_exact_selectable_manitoba_names(): void
    {
        $this->activate();
        $path = self::API.'/locations';
        $this->postJson($path, ['names' => ['Brandon']])->assertServiceUnavailable();
        $this->allowSources($this->source('lookup.example.test'));
        $brandon = Location::where('slug', 'brandon')->sole();
        $locations = [
            ['name' => 'Twin Community', 'slug' => 'twin-north', 'province' => 'MB', 'selectable' => true],
            ['name' => 'Twin Community', 'slug' => 'twin-south', 'province' => 'MB', 'selectable' => true],
            ['name' => 'Unlisted Community', 'slug' => 'unlisted', 'province' => 'MB', 'selectable' => false],
            ['name' => 'Outside Manitoba', 'slug' => 'outside', 'province' => 'SK', 'selectable' => true],
            ['name' => 'Saint-François', 'slug' => 'saint-francois', 'province' => 'MB', 'selectable' => true],
        ];
        foreach ($locations as $location) {
            Location::create($location + ['source_id' => $brandon->source_id, 'type' => 'rural community']);
        }
        $source = Location::where('slug', 'saint-francois')->sole();
        $before = Location::count();
        $this->postJson($path, [
            'names' => ['Brandon', 'brandon', 'Twin Community', 'Unlisted Community', 'Outside Manitoba', 'Saint-François', 'Saint-Francois'],
        ])->assertOk()->assertExactJson(['items' => [
            ['status' => 'matched', 'id' => $brandon->id, 'name' => 'Brandon'],
            ['status' => 'unknown'],
            ['status' => 'ambiguous'],
            ['status' => 'unknown'],
            ['status' => 'unknown'],
            ['status' => 'matched', 'id' => $source->id, 'name' => 'Saint-François'],
            ['status' => 'unknown'],
        ]]);
        $this->postJson($path, ['names' => array_map(fn ($id) => 'Community '.$id, range(1, 9))])->assertUnprocessable();
        $this->postJson($path, ['names' => [str_repeat('a', 101)]])->assertUnprocessable();
        $this->assertSame($before, Location::count());
        $this->assertDatabaseCount('news_automation_runs', 0);
    }

    public function test_leases_identities_due_time_and_monotonic_receipts(): void
    {
        $this->activate();
        $this->postJson(self::API.'/runs', ['request_id' => (string) Str::uuid()])->assertOk()->assertJsonPath('status', 'no_sources');
        $this->allowSources($this->source('schedule.example.test'));
        $requestId = (string) Str::uuid();
        $first = $this->postJson(self::API.'/runs', ['request_id' => $requestId])->assertCreated()
            ->assertJsonPath('sequence', 1)->assertJsonPath('status', 'running')->json();
        $this->postJson(self::API.'/runs', ['request_id' => $requestId])->assertOk()->assertExactJson($first);
        $this->postJson(self::API.'/runs', ['request_id' => (string) Str::uuid()])->assertOk()->assertJsonPath('status', 'busy');

        $path = self::API.'/runs/'.$first['run_id'].'/receipt';
        $receiptInput = ['request_id' => (string) Str::uuid(), 'status' => 'failed'];
        $receipt = $this->putJson($path, $receiptInput)->assertOk()->assertJsonPath('status', 'failed')
            ->assertJsonPath('receipt_id', $receiptInput['request_id'])->json();
        $this->putJson($path, $receiptInput)->assertOk()->assertExactJson($receipt);
        $this->putJson($path, array_replace($receiptInput, ['status' => 'completed']))->assertConflict();
        $this->postJson(self::API.'/runs', ['request_id' => (string) Str::uuid()])->assertOk()->assertJsonPath('status', 'not_due');

        $this->travel(6)->hours();
        $nextId = (string) Str::uuid();
        $next = $this->postJson(self::API.'/runs', ['request_id' => $nextId])->assertCreated()->assertJsonPath('sequence', 2)->json();
        $nextPath = self::API.'/runs/'.$next['run_id'].'/receipt';
        $this->putJson($nextPath, $receiptInput)->assertConflict();
        $this->travel(16)->minutes();
        $this->putJson($nextPath, ['request_id' => (string) Str::uuid(), 'status' => 'completed'])->assertConflict();
        $this->postJson(self::API.'/runs', ['request_id' => $nextId])->assertOk()->assertJsonPath('status', 'expired');
        $this->assertDatabaseCount('news_automation_runs', 2);
    }

    public function test_review_intake_window_duplicate_checks_and_caps(): void
    {
        $this->activate(['per_run_limit' => 1, 'daily_limit' => 1]);
        $allowed = $this->source('primary.example.test');
        $this->source('disabled.example.test', enabled: false);
        $this->source('unreviewed.example.test', reuse: 'unreviewed');
        $this->source('manual-only.example.test');
        $this->allowSources($allowed);
        $this->getJson(self::API.'/configuration')->assertOk()->assertJsonCount(1, 'sources')
            ->assertJsonPath('sources.0.id', $allowed->id);
        $run = $this->claim();
        $article = $this->article($allowed, 'first');
        $duplicates = [
            'source_id' => $allowed->id, 'external_key' => $article['external_key'], 'source_url' => $article['source_url'],
        ];
        $this->postJson($run.'/duplicates', ['items' => [$duplicates]])->assertOk()->assertJsonPath('items.0.status', 'available');
        $this->postJson($run.'/duplicates', ['items' => [array_replace($duplicates, ['source_url' => 'https://other.example.test/story'])]])
            ->assertOk()->assertJsonPath('items.0.status', 'out_of_scope');
        $this->postJson($run.'/duplicates', ['items' => array_fill(0, 26, $duplicates)])->assertUnprocessable();
        $this->postJson($run.'/articles', [
            'request_id' => (string) Str::uuid(), 'article' => array_replace($article, ['source_date' => '2025-01-01']),
        ])->assertUnprocessable()->assertJsonValidationErrors('article.source_date');

        $request = ['request_id' => (string) Str::uuid(), 'article' => $article];
        $response = $this->postJson($run.'/articles', $request)->assertCreated()->assertJsonPath('outcome', 'draft')->json();
        $this->postJson($run.'/articles', $request)->assertOk()->assertExactJson($response);
        $changed = $request;
        $changed['article']['title'] = 'Different content for the same request';
        $this->postJson($run.'/articles', $changed)->assertConflict();
        $this->postJson($run.'/duplicates', ['items' => [array_replace($duplicates, ['source_url' => $article['source_url'].'#details'])]])
            ->assertOk()->assertJsonPath('items.0.status', 'duplicate');
        $this->postJson($run.'/articles', ['request_id' => (string) Str::uuid(), 'article' => $this->article($allowed, 'over-cap')])
            ->assertTooManyRequests();
        $this->putJson($run.'/receipt', ['request_id' => (string) Str::uuid(), 'status' => 'completed'])
            ->assertOk()->assertJsonPath('counts.drafts', 1)->assertJsonPath('counts.published', 0);
        $this->postJson($run.'/articles', $request)->assertOk()->assertExactJson($response);
        $this->assertDatabaseCount('news_articles', 1);
        $this->assertDatabaseHas('news_articles', ['id' => $response['id'], 'status' => 'draft']);
        $this->travel(6)->hours();
        $this->postJson(self::API.'/runs', ['request_id' => (string) Str::uuid()])->assertOk()->assertJsonPath('status', 'daily_limit');
        $this->travel(24)->hours();
        $this->claim();
    }

    public function test_automatic_mode_requires_approval_and_keeps_uncertain_or_sensitive_items_in_review(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 12:00:00', 'America/Winnipeg'));
        $this->activate(['mode' => 'automatic']);
        $primary = $this->source('confirmed.example.test');
        $independent = $this->source('independent.example.test');
        $this->allowSources($primary, $independent);
        $editor = User::factory()->create(['role' => 'news_editor']);
        $run = $this->claim();
        $evidence = [
            'source_published_at' => now('UTC')->subHour()->toIso8601String(),
            'confidence' => 'confirmed',
            'verification' => 'Checked the facts, local relevance and publication date against both approved sources.',
            'corroboration_url' => 'https://independent.example.test/corroboration',
        ];

        config(['news-automation.editor_id' => $editor->id]);
        $this->submit($run, $this->article($primary, 'approval-required'), $evidence)->assertCreated()->assertJsonPath('outcome', 'draft');
        config(['news-automation.auto_publish_approved' => true]);
        $this->submit($run, $this->article($primary, 'uncertain'), array_replace($evidence, ['confidence' => 'uncertain']))
            ->assertCreated()->assertJsonPath('outcome', 'draft');
        $this->submit($run, $this->article($primary, 'date-only'), array_diff_key($evidence, ['source_published_at' => true]))
            ->assertCreated()->assertJsonPath('outcome', 'draft');
        $this->submit($run, array_replace($this->article($primary, 'weather'), ['category' => 'weather']), $evidence)
            ->assertCreated()->assertJsonPath('outcome', 'draft');
        $this->submit($run, $this->article($primary, 'unknown-host'), array_replace($evidence, ['corroboration_url' => 'https://other.example.test/item']))
            ->assertCreated()->assertJsonPath('outcome', 'draft');
        config(['news-automation.editor_id' => User::factory()->create(['role' => 'super_admin'])->id]);
        $this->submit($run, $this->article($primary, 'privileged-actor'), $evidence)->assertCreated()->assertJsonPath('outcome', 'draft');
        config(['news-automation.editor_id' => $editor->id]);
        $id = $this->submit($run, $this->article($primary, 'eligible'), $evidence)->assertCreated()->assertJsonPath('outcome', 'published')->json('id');

        $this->assertDatabaseHas('news_articles', ['id' => $id, 'status' => 'published', 'editor_id' => $editor->id]);
        $this->assertDatabaseHas('news_revisions', ['article_id' => $id, 'editor_id' => $editor->id]);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $editor->id, 'action' => 'news.automation-published']);
        $this->assertSame(1, NewsArticle::where('status', 'published')->count());
    }

    public function test_owner_disable_and_revoked_source_rights_take_effect_in_an_existing_lease(): void
    {
        $this->activate();
        $source = $this->source('revoked.example.test');
        $this->allowSources($source);
        $run = $this->claim();
        $source->update(['reuse' => 'link-only']);
        $this->submit($run, $this->article($source, 'revoked'))->assertUnprocessable();
        $source->update(['reuse' => 'summary-permitted']);
        $owner = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($owner)->put(self::ADMIN, $this->settingsInput())->assertRedirect()->assertSessionHasNoErrors();
        $this->submit($run, $this->article($source, 'removed'))->assertUnprocessable()->assertJsonValidationErrors('article.source_id');
        $this->assertTrue($source->fresh()->enabled);
        $this->assertSame('summary-permitted', $source->fresh()->reuse);
        $this->put(self::ADMIN, array_replace($this->settingsInput(), ['enabled' => false]))->assertRedirect();
        $this->submit($run, $this->article($source, 'paused'))->assertServiceUnavailable();
        $this->assertDatabaseCount('news_articles', 0);
    }

    private function activate(array $settings = []): void
    {
        $this->travelTo(Carbon::parse('2026-12-26T17:00:00Z'));
        $this->artisan('migrate', ['--path' => 'database/news-automation'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/news-automation'])->assertSuccessful();
        $this->withToken(self::TOKEN);
        config(['news-automation.token' => self::TOKEN, 'news-automation.intake_approved' => true]);
        $settings = array_replace(NewsAutomationSettings::DEFAULTS, ['enabled' => true], $settings);
        $owner = User::factory()->create(['role' => 'super_admin']);
        app(NetworkSettings::class)->savePublished($owner->id, fn ($current) => array_replace($current, [NewsAutomationSettings::KEY => $settings]));
    }

    private function allowSources(NewsSource ...$sources): void
    {
        $owner = User::factory()->create(['role' => 'super_admin']);
        $sourceIds = array_map(fn (NewsSource $source) => $source->id, $sources);
        app(NetworkSettings::class)->savePublished($owner->id, function (array $current) use ($sourceIds) {
            $current[NewsAutomationSettings::KEY]['source_ids'] = $sourceIds;

            return $current;
        });
    }

    private function settingsInput(): array
    {
        return array_replace(NewsAutomationSettings::DEFAULTS, [
            'configuration_version' => NetworkSettings::stateVersion(app(NetworkSettings::class)->state()),
            'enabled' => true,
        ]);
    }

    private function source(string $host, bool $enabled = true, string $reuse = 'summary-permitted'): NewsSource
    {
        return NewsSource::create(['name' => $host, 'url' => 'https://'.$host.'/', 'enabled' => $enabled, 'reuse' => $reuse]);
    }

    private function claim(): string
    {
        $id = $this->postJson(self::API.'/runs', ['request_id' => (string) Str::uuid()])->assertCreated()->json('run_id');

        return self::API.'/runs/'.$id;
    }

    private function article(NewsSource $source, string $key): array
    {
        return [
            'source_id' => $source->id,
            'external_key' => $key,
            'source_url' => $source->url.$key,
            'source_date' => now('America/Winnipeg')->toDateString(),
            'title' => 'Sample Manitoba notice '.$key,
            'body' => 'A fixture summary from a permitted source for the Manitoba news queue.',
            'category' => 'municipal',
        ];
    }

    private function submit(string $run, array $article, array $evidence = []): TestResponse
    {
        return $this->postJson($run.'/articles', ['request_id' => (string) Str::uuid(), 'article' => $article, 'evidence' => $evidence]);
    }
}
