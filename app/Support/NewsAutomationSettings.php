<?php

namespace App\Support;

use App\Models\NewsSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class NewsAutomationSettings
{
    public const KEY = 'news_automation';

    public const MAX_SOURCES = 100;

    public const DEFAULTS = [
        'enabled' => false,
        'interval_hours' => 6,
        'lookback_hours' => 24,
        'per_run_limit' => 10,
        'daily_limit' => 30,
        'breadth' => 'moderate',
        'mode' => 'review',
        'source_ids' => [],
    ];

    public const BOUNDS = [
        'interval_hours' => [1, 24],
        'lookback_hours' => [1, 168],
        'per_run_limit' => [1, 25],
        'daily_limit' => [1, 100],
    ];

    public const BREADTH = ['narrow' => 'Narrow', 'moderate' => 'Moderate', 'wide' => 'Wide'];

    public const MODES = ['review' => 'Editorial review', 'automatic' => 'Automatic for eligible articles'];

    public static function from(array $published): array
    {
        $configured = $published[self::KEY] ?? [];
        $settings = self::DEFAULTS;
        $settings['enabled'] = ($configured['enabled'] ?? false) === true;
        foreach (self::BOUNDS as $field => [$min, $max]) {
            $value = $configured[$field] ?? null;
            if (is_int($value) && $value >= $min && $value <= $max) {
                $settings[$field] = $value;
            }
        }
        $settings['per_run_limit'] = min($settings['per_run_limit'], $settings['daily_limit']);
        if (isset(self::BREADTH[$configured['breadth'] ?? ''])) {
            $settings['breadth'] = $configured['breadth'];
        }
        if (isset(self::MODES[$configured['mode'] ?? ''])) {
            $settings['mode'] = $configured['mode'];
        }

        $sourceIds = $configured['source_ids'] ?? [];
        if (is_array($sourceIds)) {
            $settings['source_ids'] = array_slice(array_values(array_unique(array_filter($sourceIds, fn ($id) => is_int($id) && $id > 0))), 0, self::MAX_SOURCES);
        }

        return $settings;
    }

    public static function eligibleSources(): Builder
    {
        return NewsSource::where('enabled', true)->where('reuse', 'summary-permitted');
    }

    public static function rules(): array
    {
        $rules = [
            'configuration_version' => 'required|string|size:64',
            'enabled' => 'required|boolean',
            'breadth' => ['required', Rule::in(array_keys(self::BREADTH))],
            'mode' => ['required', Rule::in(array_keys(self::MODES))],
            'source_ids' => 'sometimes|array|list|max:'.self::MAX_SOURCES,
            'source_ids.*' => 'required|integer|min:1|distinct',
        ];
        foreach (self::BOUNDS as $field => [$min, $max]) {
            $rules[$field] = "required|integer|min:$min|max:$max";
        }
        $rules['daily_limit'] .= '|gte:per_run_limit';

        return $rules;
    }

    public static function schemaAvailable(): bool
    {
        return Schema::hasColumns('news_automation_runs', ['run_id', 'request_id', 'status', 'scope', 'receipt_id'])
            && Schema::hasColumns('news_automation_submissions', ['run_id', 'request_id', 'article_id', 'input_hash', 'outcome']);
    }

    public static function token(): ?string
    {
        $token = config('news-automation.token');
        if (! is_string($token) || preg_match('/\A[A-Za-z0-9._~-]{32,256}\z/', $token) !== 1
            || hash_equals((string) config('network.news_ingest_token'), $token)) {
            return null;
        }

        return $token;
    }

    public static function intakeApproved(): bool
    {
        return filter_var(config('news-automation.intake_approved'), FILTER_VALIDATE_BOOLEAN);
    }

    public static function publicationApproved(): bool
    {
        return filter_var(config('news-automation.auto_publish_approved'), FILTER_VALIDATE_BOOLEAN);
    }
}
