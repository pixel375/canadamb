<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Support\BusinessDirectory;
use App\Support\Community;
use App\Support\JobBoard;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\Marketplace;
use App\Support\NetworkSettings;
use App\Support\NetworkUrl;
use App\Support\NewcomerGuide;
use App\Support\PublicProperties;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class MoveToManitobaController extends Controller
{
    public function guide(Request $request, NetworkSettings $settings, string $section = 'overview')
    {
        $this->ensurePreview();
        $site = $request->attributes->get('site');
        $page = NewcomerGuide::page($section, $settings->published());

        return $this->page('newcomers.index', $page['path'], [
            'page' => $page,
            'section' => $section,
            'pages' => config('newcomer_guide'),
            'localResources' => $section === 'daily-life' ? $this->localResources($request) : [],
            'discussionsEnabled' => app(Community::class)->enabled($site, 'community'),
        ]);
    }

    public function legacy(Request $request): Response
    {
        $this->ensurePreview();
        $section = in_array($request->route('legacy'), ['contacts', 'settle'], true) ? 'daily-life' : 'overview';

        return $this->privateResponse(redirect(config('newcomer_guide.'.$section.'.path'), 301));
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

    private function ensurePreview(): void
    {
        // Existing network password protection applies to all preview pages.
        abort_unless(config('network.prelaunch'), 404);
    }

    private function page(string $view, string $path, array $data): Response
    {
        return $this->privateResponse(response()->view($view, $data + ['canonical' => NetworkUrl::to(NetworkUrl::main(), $path)]));
    }

    private function privateResponse(Response $response): Response
    {
        $response->headers->add([
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);

        return $response;
    }
}
