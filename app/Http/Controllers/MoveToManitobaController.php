<?php

namespace App\Http\Controllers;

use App\Support\NetworkUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MoveToManitobaController extends Controller
{
    public function index(Request $request)
    {
        $this->ensurePreview();
        $query = $request->query('q');
        abort_if($query !== null && (! is_string($query) || mb_strlen($query) > 100), 400);
        $term = trim($query ?? '');
        $countries = collect(config('newcomers.countries'))->filter(fn ($country) => $term === '' || Str::contains(
            Str::lower($country['name'].' '.$country['code'].' '.$country['aliases']), Str::lower($term),
        ));

        return $this->page('newcomers.index', '/move-to-manitoba', [
            'countries' => $countries, 'term' => $term, 'pathways' => config('newcomers.pathways'), 'sections' => config('newcomers.sections'),
        ]);
    }

    public function country(string $country)
    {
        $this->ensurePreview();
        $record = config('newcomers.countries')[$country] ?? null;
        abort_unless($record, 404);

        return $this->page('newcomers.country', '/move-to-manitoba/countries/'.$country, [
            'country' => $record, 'officeCurrent' => today('America/Winnipeg')->toDateString() < config('newcomers.office_review_due'),
            'sources' => $this->sources(['programs', 'mpnp', 'office', 'vac', 'police', 'documents', 'contact', 'missions', 'pre-arrival']),
        ]);
    }

    public function pathway(string $pathway)
    {
        $this->ensurePreview();
        $record = config('newcomers.pathways')[$pathway] ?? null;
        abort_unless($record, 404);

        return $this->page('newcomers.resources', '/move-to-manitoba/pathways/'.$pathway, [
            'heading' => $record['title'], 'summary' => $record['summary'], 'sources' => $this->sources($record['sources']), 'pathways' => [],
        ]);
    }

    public function section(string $section)
    {
        $this->ensurePreview();
        if ($section === 'pathways') {
            return $this->page('newcomers.resources', '/move-to-manitoba/pathways', [
                'heading' => 'Immigration pathways', 'summary' => 'Compare official program resources. Country of citizenship alone does not determine eligibility.',
                'sources' => $this->sources(['programs', 'mpnp', 'nominee']), 'pathways' => config('newcomers.pathways'),
            ]);
        }
        $record = config('newcomers.sections')[$section] ?? null;
        abort_unless($record, 404);

        return $this->page('newcomers.resources', '/move-to-manitoba/'.$section, [
            'heading' => $record['title'], 'summary' => $record['summary'], 'sources' => $this->sources($record['sources']), 'pathways' => [],
            'journey' => collect(config('newcomers.journeys.'.$section, []))->map(fn ($step) => [
                'title' => $step['title'], 'summary' => $step['summary'], 'sources' => $this->sources($step['sources']),
            ]),
        ]);
    }

    private function sources(array $ids): array
    {
        return array_intersect_key(config('newcomers.sources'), array_flip($ids));
    }

    private function ensurePreview(): void
    {
        // Existing network password protection applies to all preview pages.
        abort_unless(config('network.prelaunch'), 404);
    }

    private function page(string $view, string $path, array $data)
    {
        return response()->view($view, $data + [
            'canonical' => NetworkUrl::to(NetworkUrl::main(), $path), 'checkedOn' => config('newcomers.checked_on'),
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }
}
