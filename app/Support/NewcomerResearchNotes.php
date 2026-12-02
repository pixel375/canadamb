<?php

namespace App\Support;

final class NewcomerResearchNotes
{
    public static function inspect(string $type, string $slug, bool $includeStoredText = false): array
    {
        $record = config('newcomers.'.$type.'.'.$slug, []);
        $notes = config('newcomer_research_notes.'.$type.'.'.$slug, []);
        $result = [];
        foreach (is_array($notes) ? $notes : [] as $note) {
            $note = is_array($note) ? $note : [];
            $id = $note['source'] ?? null;
            $source = $id === 'country-police' && $type === 'countries'
                ? ['title' => 'IRCC country police certificate instructions', 'url' => $record['police'] ?? null]
                : (is_string($id) ? (config('newcomers.sources')[$id] ?? []) : []);
            $url = $source['url'] ?? null;
            $parts = is_string($url) ? parse_url($url) : false;
            // Research claims may link only to the registered official Canadian
            // or Manitoba authorities, including Manitoba Public Insurance; invalid metadata has no clickable fallback.
            $trusted = is_array($parts) && ($parts['scheme'] ?? null) === 'https'
                && in_array($parts['host'] ?? null, ['www.canada.ca', 'immigratemanitoba.com', 'www.gov.mb.ca', 'gov.mb.ca', 'www.mpi.mb.ca', 'www.edu.gov.mb.ca'], true)
                && ! isset($parts['user']) && ! isset($parts['pass'])
                && (! isset($parts['port']) || $parts['port'] === 443)
                && is_string($source['title'] ?? null) && filled($source['title']);
            $review = NewcomerContactReview::inspect(['contact_checked_on' => $note['checked_on'] ?? null, 'contact_review_due' => $note['review_due'] ?? null]);
            $valid = $trusted && is_string($note['title'] ?? null) && filled($note['title']) && is_string($note['text'] ?? null) && filled($note['text']);
            $result[] = [
                'title' => is_string($note['title'] ?? null) ? $note['title'] : 'Invalid research record',
                'text' => $valid && $review['status'] === 'current' ? $note['text'] : null,
                'checked_on' => $review['checked_on'],
                'review_due' => $review['review_due'],
                'source_record' => $trusted ? $source : [],
                'review' => $valid ? $review['status'] : 'invalid',
            ] + ($includeStoredText ? ['stored_text' => is_string($note['text'] ?? null) ? $note['text'] : null] : []);
        }

        return $result;
    }
}
