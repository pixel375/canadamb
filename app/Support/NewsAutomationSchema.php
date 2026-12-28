<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

final class NewsAutomationSchema
{
    public const MIGRATIONS = [
        '2026_12_26_000001_create_news_automation_runs' => [
            '1f694372c1efead8d5071128394175eaf6042332',
            'news_automation_runs',
            ['id', 'run_id', 'request_id', 'status', 'scope', 'item_count', 'draft_count', 'published_count', 'started_at', 'lease_expires_at', 'finished_at', 'receipt_id'],
        ],
        '2026_12_26_000002_create_news_automation_submissions' => [
            'b797bf0a6635afb0ff105d45db19b02f286e8bd8',
            'news_automation_submissions',
            ['id', 'run_id', 'request_id', 'article_id', 'input_hash', 'outcome', 'created_at'],
        ],
        '2026_12_26_000003_create_news_article_locations' => [
            '4f2399eb84b13bdc2c30e9654960ff96b7feb031',
            'news_article_locations',
            ['news_article_id', 'location_id'],
        ],
    ];

    public static function ready(): bool
    {
        foreach (self::MIGRATIONS as [, $table, $columns]) {
            if (! Schema::hasColumns($table, $columns)) {
                return false;
            }
        }

        return true;
    }

    public static function inspect(array $history, bool $approved): array
    {
        $paths = [];
        $tables = [];
        $files = [];
        foreach (self::MIGRATIONS as $name => [$blob, $table]) {
            $tables[$table] = Schema::hasTable($table);
            foreach (['migrations', 'news-automation'] as $directory) {
                $path = database_path("$directory/$name.php");
                if (file_exists($path) || is_link($path)) {
                    $source = is_file($path) && ! is_link($path) ? file_get_contents($path) : false;
                    $paths[$directory][] = $source !== false && hash_equals($blob, sha1('blob '.strlen($source)."\0".$source));
                    $files["$directory/$name.php"] = $source === false ? null : hash('sha256', $source);
                }
            }
        }

        $names = array_keys(self::MIGRATIONS);
        $expected = array_fill(0, count($names), true);
        $recorded = array_values(array_intersect($names, $history));
        $absent = $recorded === [] && ! in_array(true, $tables, true);
        $optional = ($paths['news-automation'] ?? []) === $expected && ! isset($paths['migrations']);
        $promoted = ($paths['migrations'] ?? []) === $expected && ! isset($paths['news-automation']);
        $state = match (true) {
            $optional && $absent => 'optional',
            $promoted && $recorded === $names && self::ready() && self::indexesReady() => 'recorded',
            $promoted && $absent && $approved && self::privatePreflight() => 'reviewed_pending',
            default => 'blocked',
        };

        return ['state' => $state, 'recorded' => $recorded, 'tables' => $tables, 'file_sha256' => $files];
    }

    private static function indexesReady(): bool
    {
        return Schema::hasIndex('news_automation_runs', ['run_id'], 'unique')
            && Schema::hasIndex('news_automation_runs', ['request_id'], 'unique')
            && Schema::hasIndex('news_automation_runs', ['receipt_id'], 'unique')
            && Schema::hasIndex('news_automation_submissions', ['run_id', 'request_id'], 'unique')
            && Schema::hasIndex('news_automation_submissions', ['outcome', 'created_at'])
            && Schema::hasIndex('news_article_locations', ['news_article_id', 'location_id'], 'primary')
            && Schema::hasIndex('news_article_locations', ['location_id', 'news_article_id']);
    }

    private static function privatePreflight(): bool
    {
        return config('network.prelaunch') && ! config('network.staging')
            && ! config('network.public_registration_enabled') && ! config('network.public_indexing_enabled')
            && (password_get_info((string) config('network.prelaunch_password_hash'))['algoName'] ?? '') === 'bcrypt'
            && ! NewsAutomationSettings::intakeApproved() && ! NewsAutomationSettings::publicationApproved()
            && Schema::hasColumns('network_configuration', ['id', 'published_id'])
            && Schema::hasColumns('news_sources', ['id', 'enabled', 'reuse', 'feed_url', 'coverage_location_id'])
            && Schema::hasColumns('news_articles', ['id', 'source_id', 'location_id'])
            && Schema::hasColumns('locations', ['id', 'name', 'province', 'selectable'])
            && Schema::hasColumns('news_revisions', ['article_id', 'editor_id'])
            && NewsReview::schemaAvailable();
    }
}
