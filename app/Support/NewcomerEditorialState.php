<?php

namespace App\Support;

final class NewcomerEditorialState
{
    public static function inspect(string $type, string $slug): array
    {
        $record = config('newcomers.'.$type)[$slug] ?? null;
        $shared = $type === 'countries'
            ? [config('newcomer_country_research'), config('newcomers.checked_on'), config('newcomers.office_review_due')]
            : config('newcomer_pathway_steps.'.$slug, []);
        $fingerprint = hash('sha256', json_encode([$record, $shared, config('newcomers.sources'), config('newcomer_research_notes.'.$type.'.'.$slug, [])], JSON_THROW_ON_ERROR));
        $entries = config('newcomer_editorial.'.$type, []);
        $entry = $entries[$slug] ?? null;
        $status = 'draft';
        $reference = null;
        if ($record === null || ! is_array($entries)) {
            $status = 'invalid';
        } elseif (array_key_exists($slug, $entries)) {
            $status = 'invalid';
            if (is_array($entry) && is_string($entry['reference'] ?? null) && trim($entry['reference']) !== '' && mb_strlen($entry['reference']) <= 500) {
                $reference = $entry['reference'];
                if (($entry['state'] ?? null) === 'withdrawn') {
                    $status = 'withdrawn';
                } elseif (($entry['state'] ?? null) === 'reviewed' && is_string($entry['fingerprint'] ?? null) && preg_match('/^[0-9a-f]{64}$/D', $entry['fingerprint']) === 1) {
                    $status = hash_equals($fingerprint, $entry['fingerprint']) ? 'review-recorded' : 'changed';
                }
            }
        }

        return ['status' => $status, 'fingerprint' => $fingerprint, 'reference' => $reference,
            'previewable' => in_array($status, ['draft', 'review-recorded', 'changed'], true)];
    }

    public static function previewRecords(string $type): array
    {
        return array_filter(config('newcomers.'.$type), fn ($slug) => self::inspect($type, $slug)['previewable'], ARRAY_FILTER_USE_KEY);
    }
}
