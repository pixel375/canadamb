<?php

namespace App\Support;

final class NewcomerResearchNotes
{
    public static function inspect(string $type, string $slug): array
    {
        $record = config('newcomers.'.$type.'.'.$slug, []);
        $notes = config('newcomer_research_notes.'.$type.'.'.$slug, []);
        $result = [];
        foreach ($notes as $note) {
            $source = ($note['source'] ?? null) === 'country-police' && $type === 'countries'
                ? ['title' => 'IRCC country police certificate instructions', 'url' => $record['police'] ?? null]
                : config('newcomers.sources.'.($note['source'] ?? ''), []);
            $review = NewcomerContactReview::inspect(['contact_checked_on' => $note['checked_on'] ?? null, 'contact_review_due' => $note['review_due'] ?? null]);
            $valid = is_string($note['title'] ?? null) && filled($note['title']) && is_string($note['text'] ?? null) && filled($note['text'])
                && is_string($source['url'] ?? null) && parse_url($source['url'], PHP_URL_SCHEME) === 'https';
            $result[] = $note + ['source_record' => $source, 'review' => $valid ? $review['status'] : 'invalid'];
        }

        return $result;
    }
}
