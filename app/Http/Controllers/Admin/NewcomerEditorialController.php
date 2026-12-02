<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\NewcomerContactReview;
use App\Support\NewcomerEditorialState;
use App\Support\NewcomerResearchNotes;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class NewcomerEditorialController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:current,expired,invalid',
            'note_q' => 'nullable|string|max:100',
            'note_status' => 'nullable|in:current,expired,invalid',
        ]);
        $countries = collect(config('newcomers.countries'))->map(fn ($record, $slug) => $record + ['review' => NewcomerContactReview::inspect($record), 'editorial' => NewcomerEditorialState::inspect('countries', $slug)]);
        $counts = $countries->countBy('review.status');
        $term = Str::lower(trim($filters['q'] ?? ''));
        $countries = $countries->filter(fn ($country) => ($term === '' || Str::contains(Str::lower($country['name'].' '.$country['code'].' '.$country['aliases']), $term))
            && (! isset($filters['status']) || $filters['status'] === $country['review']['status']));
        $sources = config('newcomers.sources');
        $pathways = collect(config('newcomers.pathways'))->map(fn ($record, $slug) => $record + ['editorial' => NewcomerEditorialState::inspect('pathways', $slug)]);

        $notes = collect(config('newcomer_research_notes'))->flatMap(fn ($records, $type) => collect($records)->flatMap(fn ($record, $slug) => collect(NewcomerResearchNotes::inspect($type, $slug, includeStoredText: true))->map(fn ($note) => $note + ['guide' => $type.'/'.$slug])));
        $noteCounts = $notes->countBy('review');
        $noteTerm = Str::lower(trim($filters['note_q'] ?? ''));
        $notes = $notes->filter(fn ($note) => ($noteTerm === '' || Str::contains(Str::lower($note['title'].' '.$note['guide'].' '.($note['source_record']['title'] ?? '')), $noteTerm))
            && (! isset($filters['note_status']) || $filters['note_status'] === $note['review']))
            ->sortBy(fn ($note) => (['invalid' => '0', 'expired' => '1', 'current' => '2'][$note['review']]).'|'.($note['review_due'] ?? '').'|'.$note['guide'].'|'.$note['title'])->values();

        return response()->view('admin.newcomers', compact('countries', 'counts', 'filters', 'sources', 'pathways', 'notes', 'noteCounts'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }
}
