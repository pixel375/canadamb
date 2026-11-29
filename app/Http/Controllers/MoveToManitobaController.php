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
use App\Support\NewcomerContactReview;
use App\Support\NewcomerEditorialState;
use App\Support\PublicProperties;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $all = collect(NewcomerEditorialState::previewRecords('countries'));
        $exact = $all->filter(fn ($country) => strcasecmp($country['code'], $term) === 0);
        $countries = $exact->isNotEmpty() ? $exact : $all->filter(fn ($country) => $term === '' || Str::contains(
            Str::lower(Str::ascii($country['name'].' '.$country['aliases'])), Str::lower(Str::ascii($term)),
        ));

        return $this->page('newcomers.index', '/move-to-manitoba', [
            'countries' => $countries, 'term' => $term, 'pathways' => NewcomerEditorialState::previewRecords('pathways'), 'sections' => config('newcomers.sections'),
            'localResources' => $this->localResources($request),
        ]);
    }

    public function languages()
    {
        $this->ensurePreview();

        return $this->page('newcomers.languages', '/move-to-manitoba/languages', [
            'languageGroups' => collect(config('newcomer_languages'))->map(fn ($group) => $group + ['resources' => $this->sources($group['sources'])]),
        ]);
    }

    public function directory(Request $request)
    {
        $this->ensurePreview();
        $names = config('newcomer_countries');
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'country' => ['nullable', 'string', Rule::in(array_keys($names))]]);
        $guides = collect(NewcomerEditorialState::previewRecords('countries'))->mapWithKeys(fn ($record, $slug) => [$record['code'] => $record + ['slug' => $slug]]);
        $term = Str::lower(Str::ascii(trim($filters['q'] ?? '')));
        $aliases = ['TR' => 'Turkey Turkiye', 'CZ' => 'Czech Republic', 'MM' => 'Burma', 'CI' => 'Ivory Coast', 'GB' => 'UK Britain', 'VA' => 'Vatican City', 'KP' => 'DPRK', 'KR' => 'Republic of Korea ROK', 'US' => 'USA America', 'PS' => 'Palestinian territories'];
        $exactCode = array_key_exists(strtoupper($term), $names) ? strtoupper($term) : null;
        $matches = collect($names)->map(fn ($name, $code) => ['name' => $name, 'code' => $code, 'guide' => $guides->get($code)])
            ->filter(fn ($entry) => $exactCode !== null ? $entry['code'] === $exactCode : ($term === '' || Str::contains(Str::lower(Str::ascii($entry['name'].' '.($aliases[$entry['code']] ?? '').' '.($entry['guide']['aliases'] ?? ''))), $term)))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $selected = $filters['country'] ?? null;
        if ($selected && $guides->has($selected)) {
            return redirect('/move-to-manitoba/countries/'.$guides->get($selected)['slug']);
        }

        return $this->page('newcomers.directory', '/move-to-manitoba/country-directory', [
            'matches' => $matches, 'filters' => $filters, 'selected' => $selected ? $names[$selected] : null,
            'sources' => $this->sources(['worldwide', 'office', 'vac', 'police', 'programs']),
        ]);
    }

    public function discussions(Request $request, Community $community)
    {
        $this->ensurePreview();
        $site = $request->attributes->get('site');
        abort_unless($community->enabled($site, 'community'), 404);

        $countries = config('newcomer_countries');
        $subjects = config('newcomer_discussion_subjects');
        $rules = ['q' => 'nullable|string|max:100', 'topics' => 'nullable|in:open,unanswered,following', 'sort' => 'nullable|in:recent,newest,replies',
            'activity' => 'nullable|in:7,30', 'country' => ['nullable', 'string', Rule::in(array_keys($countries))],
            'subject' => ['nullable', 'string', Rule::in(array_keys($subjects))]];
        if ($site->isNetwork()) {
            $rules['location'] = ['nullable', 'string', 'max:100', Rule::exists('locations', 'slug')->where('province', 'MB')->where('selectable', true)];
            $rules['scope'] = 'nullable|in:province|prohibits:location';
        }
        $filters = $request->validate($rules);
        $threads = $community->threads($site->location_id)->where('category', Community::NEWCOMER_CATEGORY)
            ->when(filled($filters['q'] ?? null), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'body']))
            ->when($filters['location'] ?? null, fn ($query, $slug) => $query->whereHas('location', fn ($place) => $place->where('slug', $slug)));
        if (($filters['scope'] ?? null) === 'province') {
            $threads->whereNull('location_id');
        }
        if (isset($filters['country'])) {
            $code = $filters['country'];
            $countryTerms = [$countries[$code]];
            $aliases = ['DE' => ['Deutschland'], 'IN' => ['Bharat'], 'PH' => ['Pilipinas'], 'KR' => ['Republic of Korea'], 'GB' => ['United Kingdom', 'Britain'], 'TR' => ['Turkey'], 'US' => ['United States', 'USA'], 'RU' => ['Russian Federation']];
            $this->matchDiscussionTerms($threads, array_merge($countryTerms, $aliases[$code] ?? []));
        }
        if (isset($filters['subject'])) {
            $this->matchDiscussionTerms($threads, $subjects[$filters['subject']]['terms']);
        }
        if (isset($filters['activity'])) {
            $since = now()->subDays((int) $filters['activity']);
            $threads->where(fn (Builder $query) => $query->where('last_activity_at', '>=', $since)
                ->orWhere(fn (Builder $query) => $query->whereNull('last_activity_at')->where('created_at', '>=', $since)));
        }
        if (($filters['topics'] ?? null) === 'open') {
            $threads->where('locked', false);
        } elseif (($filters['topics'] ?? null) === 'unanswered') {
            $threads->where('locked', false)->whereDoesntHave('replies', fn ($query) => $query->where('status', 'approved'));
        } elseif (($filters['topics'] ?? null) === 'following') {
            abort_unless($request->user()?->hasVerifiedEmail(), 403);
            $threads->whereExists(DB::table('community_thread_follows')->selectRaw('1')
                ->whereColumn('thread_id', 'community_threads.id')->where('user_id', $request->user()->id));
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
            'countries' => collect($countries)->sort(SORT_NATURAL | SORT_FLAG_CASE), 'subjects' => $subjects,
            'canonical' => NetworkUrl::to($site, '/move-to-manitoba/discussions'),
        ]);
    }

    private function matchDiscussionTerms(Builder $threads, array $terms): void
    {
        // Each alternative is grouped inside the existing approved, local and newcomer scope.
        $threads->where(function (Builder $alternatives) use ($terms) {
            foreach ($terms as $term) {
                $alternatives->orWhere(fn (Builder $match) => KeywordSearch::apply($match, $term, ['title', 'body']));
            }
        });
    }

    public function country(string $country)
    {
        $this->ensurePreview();
        $record = NewcomerEditorialState::previewRecords('countries')[$country] ?? null;
        abort_unless($record, 404);

        $review = NewcomerContactReview::inspect($record);

        return $this->page('newcomers.country', '/move-to-manitoba/countries/'.$country, [
            'country' => $record, 'officeCurrent' => $review['status'] === 'current',
            'contactCheckedOn' => $review['checked_on'],
            'sources' => $this->sources(['programs', 'mpnp', 'office', 'vac', 'police', 'documents', 'contact', 'missions', 'pre-arrival']),
            'researchGroups' => $this->journey(config('newcomer_country_research')),
        ]);
    }

    public function pathway(string $pathway)
    {
        $this->ensurePreview();
        $record = NewcomerEditorialState::previewRecords('pathways')[$pathway] ?? null;
        abort_unless($record, 404);

        return $this->page('newcomers.resources', '/move-to-manitoba/pathways/'.$pathway, [
            'heading' => $record['title'], 'summary' => $record['summary'], 'sources' => $this->sources($record['sources']), 'pathways' => [],
            'discussionTerm' => $record['title'],
            'journey' => $this->journey(config('newcomer_pathway_steps.'.$pathway, [])),
            'pathwayGuide' => true,
        ]);
    }

    public function checklist(string $stage)
    {
        $this->ensurePreview();
        $record = config('newcomer_checklists')[$stage] ?? null;
        abort_unless($record, 404);

        return $this->page('newcomers.checklist', '/move-to-manitoba/checklists/'.$stage, [
            'stage' => $stage, 'record' => $record, 'groups' => collect($record['groups'])->map(fn ($group) => [
                'title' => $group['title'], 'items' => collect($group['items'])->map(fn ($item) => [
                    'text' => $item[0], 'source' => config('newcomers.sources')[$item[1]],
                ]),
            ]),
        ]);
    }

    public function section(string $section)
    {
        $this->ensurePreview();
        if ($section === 'pathways') {
            return $this->page('newcomers.resources', '/move-to-manitoba/pathways', [
                'heading' => 'Immigration pathways', 'summary' => 'Compare official program resources. Country of citizenship alone does not determine eligibility.',
                'sources' => $this->sources(['programs', 'mpnp', 'nominee']), 'pathways' => NewcomerEditorialState::previewRecords('pathways'),
            ]);
        }
        $record = config('newcomers.sections')[$section] ?? null;
        abort_unless($record, 404);

        return $this->page('newcomers.resources', '/move-to-manitoba/'.$section, [
            'heading' => $record['title'], 'summary' => $record['summary'], 'sources' => $this->sources($record['sources']), 'pathways' => [],
            'localResources' => $section === 'settle' ? $this->localResources(request()) : [],
            'contactGroups' => $section === 'contacts' ? $this->journey(config('newcomer_contact_groups')) : collect(),
            'checklistStage' => in_array($section, ['prepare', 'settle'], true) ? $section : null,
            'journey' => $this->journey(config('newcomers.journeys.'.$section, [])),
        ]);
    }

    private function journey(array $steps)
    {
        return collect($steps)->map(fn ($step) => [
            'title' => $step['title'], 'summary' => $step['summary'], 'sources' => $this->sources($step['sources']),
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
