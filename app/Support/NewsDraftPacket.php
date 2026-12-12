<?php

namespace App\Support;

use App\Models\Location;
use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Support\NewsFeeds\FeedUrl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class NewsDraftPacket
{
    public function inspect(array $packet): array
    {
        $day = now('America/Winnipeg')->subDay()->toDateString();
        if (array_keys($packet) !== ['date', 'items'] || $packet['date'] !== $day
            || ! is_array($packet['items']) || ! array_is_list($packet['items']) || count($packet['items']) > 10) {
            throw ValidationException::withMessages(['packet' => 'Use a bounded packet for the previous completed Manitoba day.']);
        }
        $counts = ['eligible_for_editorial_review' => 0, 'rejected' => 0];
        $seenUrls = [];
        $seenKeys = [];
        $rules = app(News::class)->rules();
        foreach ($packet['items'] as $item) {
            if (! is_array($item) || array_diff(array_keys($item), [...array_keys($rules), 'source_version']) !== []) {
                $counts['rejected']++;

                continue;
            }
            $validator = Validator::make($item, $rules + ['source_version' => 'required|string|size:64']);
            if ($validator->fails()) {
                $counts['rejected']++;

                continue;
            }
            $data = $validator->validated();
            $source = NewsSource::where('enabled', true)->where('reuse', 'summary-permitted')->find($data['source_id']);
            $host = $source ? parse_url($source->url, PHP_URL_HOST) : null;
            $url = is_string($host) ? FeedUrl::normalize($data['source_url'], $host) : null;
            $location = $data['location_id'] ?? $source?->coverage_location_id;
            if (! $source || ! $url || $data['source_date'] !== $day
                || ! hash_equals($source->configurationVersion(), $data['source_version'])
                || ($data['sensitive'] ?? false) || in_array($data['category'], ['safety', 'weather'], true)
                || ($source->coverage_location_id && (int) $location !== (int) $source->coverage_location_id)
                || ($location && ! Location::selectable()->whereKey($location)->exists())) {
                $counts['rejected']++;

                continue;
            }
            $hash = hash('sha256', $url);
            $key = $source->id.':'.$data['external_key'];
            if (isset($seenUrls[$hash]) || isset($seenKeys[$key])
                || NewsArticle::where('source_hash', $hash)->orWhere(fn ($query) => $query->where('source_id', $source->id)->where('external_key', $data['external_key']))->exists()
                || (NewsReview::schemaAvailable() && DB::table('news_candidate_reviews')
                    ->join('news_feed_candidates', 'news_feed_candidates.id', '=', 'news_candidate_reviews.candidate_id')
                    ->where('news_feed_candidates.source_hash', $hash)->where('news_candidate_reviews.dismissed', true)->exists())) {
                $counts['rejected']++;

                continue;
            }
            $seenUrls[$hash] = true;
            $seenKeys[$key] = true;
            $counts['eligible_for_editorial_review']++;
        }

        return $counts;
    }
}
