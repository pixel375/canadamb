<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Support\BusinessDirectory;
use App\Support\Community;
use App\Support\JobBoard;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\Marketplace;
use App\Support\NetworkUrl;
use App\Support\PublicProperties;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
            'localResources' => $this->localResources($request),
        ]);
    }

    public function discussions(Request $request, Community $community)
    {
        $this->ensurePreview();
        $site = $request->attributes->get('site');
        abort_unless($community->enabled($site, 'community'), 404);

        $rules = ['q' => 'nullable|string|max:100', 'topics' => 'nullable|in:open,unanswered', 'sort' => 'nullable|in:recent,newest,replies'];
        if ($site->isNetwork()) {
            $rules['location'] = ['nullable', 'string', 'max:100', Rule::exists('locations', 'slug')->where('province', 'MB')->where('selectable', true)];
        }
        $filters = $request->validate($rules);
        $threads = $community->threads($site->location_id)->where('category', Community::NEWCOMER_CATEGORY)
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
            ->when($filters['location'] ?? null, fn ($query, $slug) => $query->whereHas('location', fn ($place) => $place->where('slug', $slug)));
        if (($filters['topics'] ?? null) === 'open') {
            $threads->where('locked', false);
        } elseif (($filters['topics'] ?? null) === 'unanswered') {
            $threads->where('locked', false)->whereDoesntHave('replies', fn ($query) => $query->where('status', 'approved'));
        }
        $threads->orderByDesc('pinned');
        match ($filters['sort'] ?? 'recent') {
            'newest' => $threads->latest('created_at'),
            'replies' => $threads->orderByDesc('replies_count')->orderByDesc('last_activity_at'),
            default => $threads->orderByDesc('last_activity_at'),
        };

        $places = $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect();
        $postParams = ['category' => Community::NEWCOMER_CATEGORY];
        if ($site->isNetwork()) {
            $postParams['location'] = $filters['location'] ?? '';
        }

        return $this->page('newcomers.discussions', '/move-to-manitoba/discussions', [
            'threads' => $threads->orderByDesc('id')->paginate(18)->appends($filters),
            'filters' => $filters, 'places' => $places, 'postUrl' => '/community/new?'.http_build_query($postParams),
            'canonical' => NetworkUrl::to($site, '/move-to-manitoba/discussions'),
        ]);
    }

    public function country(string $country)
    {
        $this->ensurePreview();
        $record = config('newcomers.countries')[$country] ?? null;
        abort_unless($record, 404);

        return $this->page('newcomers.country', '/move-to-manitoba/countries/'.$country, [
            'country' => $record, 'officeCurrent' => $this->contactSnapshotCurrent($record),
            'contactCheckedOn' => $record['contact_checked_on'] ?? config('newcomers.checked_on'),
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
            'discussionTerm' => $record['title'],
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
            'localResources' => $section === 'settle' ? $this->localResources(request()) : [],
            'journey' => collect(config('newcomers.journeys.'.$section, []))->map(fn ($step) => [
                'title' => $step['title'], 'summary' => $step['summary'], 'sources' => $this->sources($step['sources']),
            ]),
        ]);
    }

    private function localResources(Request $request): array
    {
        $site = $request->attributes->get('site');
        $place = LocationScope::currentBrowsing($site);
        $url = fn (string $path) => LocationScope::browseUrl($site, $path, $place);
        $resources = [
            ['title' => 'Explore Manitoba communities', 'description' => 'Learn about Manitoba cities and towns.', 'url' => '/communities', 'icon' => 'map'],
        ];
        if (app(JobBoard::class)->enabled($site)) {
            $resources[] = ['title' => 'Browse jobs', 'description' => 'Explore local employment opportunities. Check your own work authorization and the employer’s requirements.', 'url' => $url('/jobs'), 'icon' => 'briefcase'];
        }
        if (app(Marketplace::class)->enabled($site)) {
            $resources[] = ['title' => 'Browse Marketplace', 'description' => 'Find household goods, furniture and other essentials.', 'url' => $url('/marketplace'), 'icon' => 'marketplace'];
        }
        if (PublicProperties::moduleEnabled($site) && config('network.real_estate_public_listings')) {
            $resources[] = ['title' => 'Browse real estate', 'description' => 'Explore available homes and rentals. Verify listings before paying or signing anything.', 'url' => $url('/real-estate'), 'icon' => 'house'];
        }
        if (app(BusinessDirectory::class)->enabled($site)) {
            $resources[] = ['title' => 'Find local businesses', 'description' => 'Explore local shops and services. Directory inclusion is not an endorsement.', 'url' => $url('/businesses'), 'icon' => 'building'];
        }

        return $resources;
    }

    private function contactSnapshotCurrent(array $record): bool
    {
        // A country-specific review must supply both dates; never extend another
        // country's snapshot by updating the shared directory metadata.
        $overridden = array_key_exists('contact_checked_on', $record) || array_key_exists('contact_review_due', $record);
        $checked = $this->strictDate($overridden ? ($record['contact_checked_on'] ?? null) : config('newcomers.checked_on'));
        $due = $this->strictDate($overridden ? ($record['contact_review_due'] ?? null) : config('newcomers.office_review_due'));
        $today = today('America/Winnipeg')->toDateString();

        return $checked !== null && $due !== null && $checked->format('Y-m-d') <= $today
            && $today < $due->format('Y-m-d') && $due > $checked
            && $due <= $checked->modify('+7 days');
    }

    private function strictDate(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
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
