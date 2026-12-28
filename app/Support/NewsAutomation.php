<?php

namespace App\Support;

use App\Models\Location;
use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Support\NewsFeeds\FeedUrl;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

final class NewsAutomation
{
    public const LEASE_MINUTES = 15;

    private const TIMEZONE = 'America/Winnipeg';

    public function __construct(private readonly NetworkSettings $network, private readonly News $news) {}

    public function configuration(): array
    {
        $published = $this->network->published();
        $settings = NewsAutomationSettings::from($published);

        $sources = $this->sourceConfiguration($settings);
        $settings['source_ids'] = array_column($sources, 'id');
        $settings['article_page_source_ids'] = array_values(array_intersect($settings['article_page_source_ids'], $settings['source_ids']));
        $available = $this->configured($published, $settings) && NewsAutomationSettings::intakeApproved()
            && NewsAutomationSettings::schemaAvailable();
        $now = now('UTC')->toImmutable();
        $remainingToday = $available ? max(0, $settings['daily_limit'] - $this->todayCount($now)) : 0;
        $status = ['status' => 'unavailable'];
        if ($available) {
            $last = DB::table('news_automation_runs')->latest('id')->first();
            $status = $this->hold($last, $settings, $now, $remainingToday)
                ?? ['status' => $sources === [] ? 'no_sources' : 'due'];
        }

        return [
            'settings' => $settings,
            'available' => $available && $sources !== [],
            'run' => $status + ['remaining_today' => $remainingToday],
            'candidate_limit' => NewsAutomationSettings::BREADTH[$settings['breadth']],
            'automatic_publication_approved' => NewsAutomationSettings::publicationApproved(),
            'sources' => $sources,
        ];
    }

    public function claim(string $requestId): array
    {
        return $this->mutate(function (array $settings, CarbonImmutable $now) use ($requestId) {
            $existing = DB::table('news_automation_runs')->where('request_id', $requestId)->first();
            if ($existing) {
                return [$this->receipt($existing, $now), 200];
            }

            $last = DB::table('news_automation_runs')->latest('id')->first();
            if ($last && $last->status === 'running' && $this->storedTime($last->lease_expires_at)->lte($now)) {
                DB::table('news_automation_runs')->where('id', $last->id)->update([
                    'status' => 'expired', 'finished_at' => $last->lease_expires_at,
                ]);
            }
            $remainingToday = max(0, $settings['daily_limit'] - $this->todayCount($now));
            if ($hold = $this->hold($last, $settings, $now, $remainingToday)) {
                return [$hold, 200];
            }

            $sources = $this->sourceConfiguration($settings);
            if ($sources === []) {
                return [['status' => 'no_sources'], 200];
            }
            $settings['source_ids'] = array_column($sources, 'id');
            $settings['article_page_source_ids'] = array_values(array_intersect($settings['article_page_source_ids'], $settings['source_ids']));

            $runId = (string) Str::uuid();
            $run = DB::table('news_automation_runs')->insertGetId([
                'run_id' => $runId,
                'request_id' => $requestId,
                'status' => 'running',
                'scope' => json_encode($settings + [
                    'sources' => $sources,
                    'candidate_limit' => NewsAutomationSettings::BREADTH[$settings['breadth']],
                    'remaining_today_at_claim' => $remainingToday,
                    'lookback_since' => $now->subHours($settings['lookback_hours'])->toIso8601String(),
                ], JSON_THROW_ON_ERROR),
                'started_at' => $now->toDateTimeString(),
                'lease_expires_at' => $now->addMinutes(self::LEASE_MINUTES)->toDateTimeString(),
            ]);

            return [$this->receipt(DB::table('news_automation_runs')->find($run), $now), 201];
        });
    }

    public function locations(array $names): array
    {
        $settings = $this->readSettings();
        abort_unless($this->sourceConfiguration($settings) !== [], 503, 'News automation has no eligible sources.');

        return array_map(function (string $name) {
            // Preserve index use and require the same exact spelling under both database collations.
            $matches = Location::selectable()->where('name', $name)
                ->whereRaw('HEX(name) = ?', [strtoupper(bin2hex($name))])->limit(2)->get(['id', 'name']);

            return match ($matches->count()) {
                0 => ['status' => 'unknown'],
                1 => ['status' => 'matched', 'id' => $matches->first()->id, 'name' => $matches->first()->name],
                default => ['status' => 'ambiguous'],
            };
        }, $names);
    }

    public function duplicates(string $runId, array $items): array
    {
        return $this->mutate(function (array $settings, CarbonImmutable $now) use ($runId, $items) {
            $run = $this->run($runId);
            $this->requireLease($run, $now);
            $scope = $this->scope($run);
            $limit = min(NewsAutomationSettings::BREADTH[$settings['breadth']], $scope['candidate_limit'] ?? NewsAutomationSettings::BREADTH[$scope['breadth']]);
            $checked = ($scope['candidate_checks_used'] ?? 0) + count($items);
            abort_if($checked > $limit, 429, 'The run has reached its candidate-check limit.');
            $scope['candidate_checks_used'] = $checked;
            DB::table('news_automation_runs')->where('id', $run->id)->update(['scope' => json_encode($scope, JSON_THROW_ON_ERROR)]);

            $requested = array_intersect($scope['source_ids'], array_column($items, 'source_id'));
            $sources = collect($this->sourceConfiguration($settings, $requested))->keyBy('id');
            $reviewSchema = NewsReview::schemaAvailable();

            return array_map(function (array $item) use ($sources, $reviewSchema) {
                $source = $sources->get($item['source_id']);
                if (! $source || ! ($url = FeedUrl::normalize($item['source_url'], (string) parse_url($source['url'], PHP_URL_HOST)))) {
                    return ['status' => 'out_of_scope'];
                }
                $hash = hash('sha256', $url);
                $exists = NewsArticle::where('source_hash', $hash)
                    ->orWhere(fn ($query) => $query->where('source_id', $source['id'])->where('external_key', $item['external_key']))
                    ->exists();
                if ($exists) {
                    return ['status' => 'duplicate'];
                }
                $dismissed = $reviewSchema
                    && DB::table('news_feed_candidates')->join('news_candidate_reviews', 'news_candidate_reviews.candidate_id', '=', 'news_feed_candidates.id')
                        ->where('news_feed_candidates.source_hash', $hash)->where('news_candidate_reviews.dismissed', true)->exists();

                return ['status' => $dismissed ? 'dismissed' : 'available'];
            }, $items);
        });
    }

    public function submit(string $runId, string $requestId, array $article, array $evidence): array
    {
        ksort($article);
        ksort($evidence);
        $inputHash = hash('sha256', json_encode([$article, $evidence], JSON_THROW_ON_ERROR));

        return $this->mutate(function (array $settings, CarbonImmutable $now) use ($runId, $requestId, $article, $evidence, $inputHash) {
            $run = $this->run($runId);
            $existing = DB::table('news_automation_submissions')->where('run_id', $run->id)->where('request_id', $requestId)->first();
            if ($existing) {
                abort_unless(hash_equals($existing->input_hash, $inputHash), 409, 'This submission request ID already has different content.');

                return [['id' => $existing->article_id, 'outcome' => $existing->outcome], 200];
            }
            $this->requireLease($run, $now);
            $scope = $this->scope($run);
            abort_if($run->item_count >= min($settings['per_run_limit'], $scope['per_run_limit']), 429, 'The run has reached its article limit.');
            abort_if($this->todayCount($now) >= min($settings['daily_limit'], $scope['daily_limit']), 429, 'The daily article limit has been reached.');
            if (! in_array((int) $article['source_id'], array_intersect($scope['source_ids'], $settings['source_ids']), true)) {
                throw ValidationException::withMessages(['article.source_id' => 'Choose one of the approved sources for this run.']);
            }
            $this->requireReadingPermission($article['source_id'], $evidence['reading_method'], $settings, $scope);
            $exactDate = $this->validateWindow($article['source_date'], $evidence['source_published_at'] ?? null, $scope, $run);
            $item = $this->news->intake($article);
            $outcome = 'duplicate';
            if ($item->wasRecentlyCreated) {
                Audit::record('news.automation-draft-created', null, context: ['article' => $item->id, 'run' => $run->id]);
                $outcome = $this->publishIfEligible($item, $settings, $scope, $evidence, $exactDate) ? 'published' : 'draft';
                if ($outcome === 'published') {
                    Audit::record('news.automation-published', $item->fresh()->editor_id, context: ['article' => $item->id, 'run' => $run->id]);
                }
            }
            DB::table('news_automation_submissions')->insert([
                'run_id' => $run->id, 'request_id' => $requestId, 'input_hash' => $inputHash, 'article_id' => $item->id,
                'outcome' => $outcome, 'created_at' => $now->toDateTimeString(),
            ]);
            DB::table('news_automation_runs')->where('id', $run->id)->update([
                'item_count' => $run->item_count + 1,
                'draft_count' => $run->draft_count + (int) ($outcome === 'draft'),
                'published_count' => $run->published_count + (int) ($outcome === 'published'),
            ]);

            return [['id' => $item->id, 'outcome' => $outcome], $outcome === 'duplicate' ? 200 : 201];
        });
    }

    public function finish(string $runId, string $requestId, string $status): array
    {
        return $this->mutate(function (array $settings, CarbonImmutable $now) use ($runId, $requestId, $status) {
            $run = $this->run($runId);
            if ($run->receipt_id !== null) {
                abort_unless($run->receipt_id === $requestId && $run->status === $status, 409, 'The run already has a different final receipt.');

                return $this->receipt($run, $now);
            }
            $this->requireLease($run, $now);
            abort_if(DB::table('news_automation_runs')->where('receipt_id', $requestId)->exists(), 409, 'This receipt request ID already belongs to another run.');
            DB::table('news_automation_runs')->where('id', $run->id)->update([
                'finished_at' => $now->toDateTimeString(),
                'status' => $status,
                'receipt_id' => $requestId,
            ]);

            return $this->receipt($this->run($runId), $now);
        });
    }

    public function recentReceipts(): array
    {
        if (! NewsAutomationSettings::schemaAvailable()) {
            return [];
        }
        $now = now('UTC')->toImmutable();

        return DB::table('news_automation_runs')->latest('id')->limit(10)->get()->map(fn ($run) => $this->receipt($run, $now))->all();
    }

    private function sources(array $settings): Builder
    {
        return NewsAutomationSettings::eligibleSources()->whereIn('id', $settings['source_ids'])->orderBy('id');
    }

    private function sourceConfiguration(array $settings, ?array $ids = null): array
    {
        $query = $this->sources($settings);
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query->get(['id', 'name', 'url', 'feed_url', 'coverage_location_id'])->map(function (NewsSource $source) use ($settings) {
            return [
                'id' => (int) $source->id,
                'name' => $source->name,
                'url' => $source->url,
                'feed_url' => NewsAutomationSettings::discoveryFeed($source),
                'article_pages_allowed' => in_array((int) $source->id, $settings['article_page_source_ids'], true),
                'coverage_location_id' => $source->coverage_location_id,
            ];
        })->filter(fn (array $source) => $source['feed_url'] !== null || $source['article_pages_allowed'])->values()->all();
    }

    private function requireReadingPermission(int $id, string $method, array $settings, array $scope): void
    {
        if ($settings['reading_depth'] === 'headlines' || ($scope['reading_depth'] ?? 'standard') === 'headlines') {
            abort(409, 'This run is limited to headlines and snippets.');
        }
        $claimed = collect($scope['sources'] ?? [])->firstWhere('id', $id);
        $current = $this->sourceConfiguration($settings, [$id])[0] ?? null;
        $allowed = $method === 'feed'
            ? ($claimed['feed_url'] ?? null) !== null && $claimed['feed_url'] === ($current['feed_url'] ?? null)
            : ($claimed['article_pages_allowed'] ?? false) && ($current['article_pages_allowed'] ?? false);
        if (! $allowed) {
            throw ValidationException::withMessages(['evidence.reading_method' => 'Choose a reading method approved for this source and run.']);
        }
    }

    private function hold(?stdClass $last, array $settings, CarbonImmutable $now, int $remainingToday): ?array
    {
        if ($last && $last->status === 'running' && ($expires = $this->storedTime($last->lease_expires_at))->gt($now)) {
            return ['status' => 'busy', 'retry_at' => $expires->toIso8601String()];
        }
        if ($last && ($due = $this->storedTime($last->started_at)->addHours($settings['interval_hours']))->gt($now)) {
            return ['status' => 'not_due', 'retry_at' => $due->toIso8601String()];
        }
        if ($remainingToday === 0) {
            $tomorrow = $now->setTimezone(self::TIMEZONE)->addDay()->startOfDay()->utc();

            return ['status' => 'daily_limit', 'retry_at' => $tomorrow->toIso8601String()];
        }

        return null;
    }

    private function configured(array $published, array $settings): bool
    {
        return $settings['enabled'] && ($published['modules']['news'] ?? false) === true;
    }

    private function readSettings(): array
    {
        $published = $this->network->published();
        $settings = NewsAutomationSettings::from($published);
        abort_unless($this->configured($published, $settings) && NewsAutomationSettings::intakeApproved()
            && NewsAutomationSettings::schemaAvailable(), 503, 'News automation is unavailable.');

        return $settings;
    }

    private function mutate(Closure $change): array
    {
        abort_unless(NewsAutomationSettings::intakeApproved() && NewsAutomationSettings::schemaAvailable(), 503, 'News automation is unavailable.');

        return DB::transaction(function () use ($change) {
            // The existing settings pointer serializes claims, caps and owner changes.
            $state = DB::table('network_configuration')->where('id', 1)->lockForUpdate()->firstOrFail();
            $published = $this->network->revision($state->published_id);
            $settings = NewsAutomationSettings::from($published);
            abort_unless($this->configured($published, $settings), 503, 'News automation is disabled.');

            return $change($settings, now('UTC')->toImmutable());
        }, attempts: 3);
    }

    private function run(string $runId): stdClass
    {
        return DB::table('news_automation_runs')->where('run_id', $runId)->firstOrFail();
    }

    private function scope(stdClass $run): array
    {
        return json_decode($run->scope, true, flags: JSON_THROW_ON_ERROR);
    }

    private function requireLease(stdClass $run, CarbonImmutable $now): void
    {
        abort_unless($run->status === 'running' && $this->storedTime($run->lease_expires_at)->gt($now), 409, 'This run lease has ended.');
    }

    private function storedTime(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, 'UTC');
    }

    private function todayCount(CarbonImmutable $now): int
    {
        $start = $now->setTimezone(self::TIMEZONE)->startOfDay()->utc()->toDateTimeString();

        return DB::table('news_automation_submissions')->whereIn('outcome', ['draft', 'published'])
            ->where('created_at', '>=', $start)->count();
    }

    private function validateWindow(string $date, ?string $publishedAt, array $scope, stdClass $run): bool
    {
        $start = $this->storedTime($scope['lookback_since']);
        $end = $this->storedTime($run->started_at);
        if ($publishedAt !== null) {
            $timestamp = CarbonImmutable::parse($publishedAt);
            if ($timestamp->betweenIncluded($start, $end) && $timestamp->setTimezone(self::TIMEZONE)->toDateString() === $date) {
                return true;
            }
        } elseif ($date >= $start->setTimezone(self::TIMEZONE)->toDateString() && $date <= $end->setTimezone(self::TIMEZONE)->toDateString()) {
            return false;
        }

        throw ValidationException::withMessages(['article.source_date' => 'The source publication time is outside this run’s lookback window or does not match its Manitoba date.']);
    }

    private function publishIfEligible(NewsArticle $item, array $settings, array $scope, array $evidence, bool $exactDate): bool
    {
        if (! $exactDate || $item->sensitive || in_array($item->category, ['safety', 'weather', 'roads'], true)
            || $settings['mode'] !== 'automatic' || $scope['mode'] !== 'automatic' || ! NewsAutomationSettings::publicationApproved()
            || ($evidence['confidence'] ?? null) !== 'confirmed' || ! isset($evidence['verification'], $evidence['corroboration_url'])) {
            return false;
        }
        $url = FeedUrl::normalize($evidence['corroboration_url']);
        $host = $url === null ? null : parse_url($url, PHP_URL_HOST);
        if ($host === null || $host === parse_url($item->source_url, PHP_URL_HOST)) {
            return false;
        }
        $sameHost = fn (NewsSource $source) => strcasecmp((string) parse_url($source->url, PHP_URL_HOST), $host) === 0;
        $candidate = $this->sources($settings)->whereIn('id', $scope['source_ids'])->get(['id', 'url'])->first($sameHost);
        $corroboration = $candidate ? $this->sources($settings)->lockForUpdate()->find($candidate->id, ['id', 'url']) : null;
        $editorId = filter_var(config('news-automation.editor_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $corroboration || ! $sameHost($corroboration) || $editorId === false || NewsPublication::activeEditor($editorId, automation: true) === null) {
            return false;
        }

        NewsPublication::publish($item->id, $editorId, [
            'version' => $item->refresh()->reviewVersion(),
            'verification' => $evidence['verification'],
            'corroboration_url' => $url,
        ]);

        return true;
    }

    private function receipt(stdClass $run, CarbonImmutable $now): array
    {
        $expired = $run->status === 'running' && $this->storedTime($run->lease_expires_at)->lte($now);
        $finished = $run->finished_at ?? ($expired ? $run->lease_expires_at : null);
        $scope = $this->scope($run);
        $candidateChecks = $scope['candidate_checks_used'] ?? 0;
        unset($scope['candidate_checks_used']);

        return [
            'sequence' => (int) $run->id,
            'run_id' => $run->run_id,
            'request_id' => $run->request_id,
            'receipt_id' => $run->receipt_id,
            'status' => $expired ? 'expired' : $run->status,
            'started_at' => $this->storedTime($run->started_at)->toIso8601String(),
            'lease_expires_at' => $this->storedTime($run->lease_expires_at)->toIso8601String(),
            'finished_at' => $finished === null ? null : $this->storedTime($finished)->toIso8601String(),
            'scope' => $scope,
            'counts' => [
                'candidates_checked' => $candidateChecks,
                'items' => (int) $run->item_count,
                'drafts' => (int) $run->draft_count,
                'published' => (int) $run->published_count,
            ],
        ];
    }
}
