<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\BoundedPages;
use App\Support\BusinessDirectory;
use App\Support\Community;
use App\Support\CommunitySuggestions;
use App\Support\CustomCommunities;
use App\Support\HomepagePreferences;
use App\Support\JobBoard;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\Marketplace;
use App\Support\NetworkUrl;
use App\Support\News;
use App\Support\PublicProperties;
use App\Support\PublicSitemap;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicController extends Controller
{
    public function home(Request $request, Marketplace $marketplace)
    {
        $site = $request->attributes->get('site');
        $preferred = LocationScope::preferred($site, $request->cookie(LocationScope::PREFERENCE_COOKIE));
        if ($preferred && ! $request->query->has('location')) {
            return redirect(LocationScope::browseUrl($site, '/', $preferred))->header('Cache-Control', 'private, no-store');
        }

        $response = response()->view('home', $this->homeData($site, $marketplace, $request->query('location'), $request->user()));

        return $request->user() ? $response->header('Cache-Control', 'private, no-store') : $response;
    }

    public function requestCommunity(Request $request)
    {
        abort_unless($request->attributes->get('site')->isNetwork() && CommunitySuggestions::enabled(), 404);
        $name = CommunitySuggestions::name($request->input('custom_community'));
        $location = CustomCommunities::useName($request->user(), $name);

        return response()->json([
            'status' => 'available', 'location_id' => $location->id, 'name' => $location->name,
            'exact' => CommunitySuggestions::key($location->name) === CommunitySuggestions::key($name),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function rememberCommunity(Request $request)
    {
        $site = $request->attributes->get('site');
        abort_unless($site->isNetwork(), 404);
        $data = $request->validate(['location' => 'nullable|string|max:150']);
        $slug = $data['location'] ?? null;
        if ($slug === 'other-rural') {
            abort_unless(CommunitySuggestions::enabled(), 403);
            $slug = CustomCommunities::useName($request->user(), $request->input('custom_community'))->slug;
        }
        $place = LocationScope::preferred($site, $slug);
        if ($slug !== null && ! $place) {
            throw ValidationException::withMessages(['location' => 'Choose a supported Manitoba community.']);
        }

        $response = redirect($place ? LocationScope::browseUrl($site, '/', $place) : '/')->header('Cache-Control', 'private, no-store');

        return $place
            ? $response->withCookie(cookie(LocationScope::PREFERENCE_COOKIE, $place->slug, 525600, '/', null, $request->isSecure(), true, false, 'lax'))
            : $response->withoutCookie(LocationScope::PREFERENCE_COOKIE, '/');
    }

    public function homeData(Site $site, Marketplace $marketplace, mixed $preferred = null, ?User $member = null): array
    {
        $location = LocationScope::forBrowsing($site, $preferred);
        $homeShows = fn (string $section) => HomepagePreferences::shows($member, $section);
        // Select the same diverse set of cards before loading display-only relationships.
        $latest = $homeShows('marketplace') && $marketplace->enabled($site)
            ? $marketplace->visible($site)->without(['location', 'categoryRecord', 'media'])->when($location, fn ($query) => $query->where('location_id', $location->id))
                ->latest('published_at')->orderByDesc('id')->limit(50)->get()
            : collect();
        $differentSellers = $latest->unique('user_id');
        $cards = $differentSellers->concat($latest->diff($differentSellers))->take(5);
        if ($cards->isNotEmpty()) {
            $cards->load(['location', 'media']);
        }
        $directory = app(BusinessDirectory::class);
        $updates = $homeShows('business-updates') && $directory->enabled($site) ? $directory->updates($location?->id)->without(['branch.business', 'branch.location'])->with('branch')->limit(50)->get() : collect();
        $differentBusinesses = $updates->unique(fn ($update) => $update->branch->business_id);
        $updateCards = $differentBusinesses->concat($updates->diff($differentBusinesses))->take(5);
        if ($updateCards->isNotEmpty()) {
            $updateCards->loadMissing(['branch.business', 'branch.location']);
        }
        $news = app(News::class);
        $newsEnabled = $news->enabled($site);
        $community = app(Community::class);
        $jobs = app(JobBoard::class);

        return [
            'location' => $location, 'latest' => $cards,
            'businessUpdates' => $updateCards,
            'latestProperties' => $homeShows('real-estate') && PublicProperties::enabled($site)
                ? PublicProperties::recent($site, $location?->id) : collect(),
            'newsEnabled' => $newsEnabled,
            'newsComingSoon' => $news->comingSoon(), 'homeShows' => $homeShows,
            'articles' => $newsEnabled && $homeShows('news') && ! $news->comingSoon() ? $news->homepageArticles($site, $location?->id) : collect(),
            'recentDiscussions' => $homeShows('community') && $community->enabled($site, 'community')
                ? $community->threads($location?->id)->latest('last_activity_at')->latest('id')->limit(4)->get() : collect(),
            'upcomingEvents' => $homeShows('events') && $community->enabled($site, 'events')
                ? $community->upcoming($community->events($location?->id))->oldest('starts_at')->oldest('id')->limit(4)->get() : collect(),
            'latestJobs' => $homeShows('jobs') && $jobs->enabled($site)
                ? $jobs->visible($location?->id)->latest('published_at')->latest('id')->limit(4)->get() : collect(),
            'locations' => $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect(),
            'activePortals' => $site->isNetwork() ? Site::with(['domain', 'location'])->where('status', 'active')
                ->whereNotNull('location_id')->whereHas('domain')->whereHas('location', fn ($query) => $query->selectable())
                ->when($location, fn ($query) => $query->orderByRaw('CASE WHEN location_id = ? THEN 0 ELSE 1 END', [$location->id]))
                ->orderBy('name')->orderBy('id')->limit(8)->get() : collect(),
        ];
    }

    public function communities(Request $request)
    {
        $site = $request->attributes->get('site');
        if (! $request->is('api/*')) {
            $portals = Site::with(['domain', 'location'])->where('status', 'active')->whereNotNull('location_id')
                ->whereHas('domain')->whereHas('location', fn ($query) => $query->selectable())
                ->whereKeyNot($site->id)->orderBy('name')->orderBy('id')->get();
            $choices = $site->isNetwork() ? Location::selectable()->orderBy('name')->orderBy('id')->get() : collect();
            $preferredCommunity = LocationScope::preferred($site, $request->cookie(LocationScope::PREFERENCE_COOKIE));

            $selectedCommunity = LocationScope::currentBrowsing($site);
            $otherRural = $site->isNetwork() && CommunitySuggestions::enabled();

            $community = app(Community::class);
            $marketplaceEnabled = app(Marketplace::class)->enabled($site);
            $communityLinks = array_filter([
                '/marketplace' => $marketplaceEnabled ? 'Marketplace' : null,
                '/real-estate' => $marketplaceEnabled && PublicProperties::enabled($site) ? 'Real estate' : null,
                '/businesses' => app(BusinessDirectory::class)->enabled($site) ? 'Businesses' : null,
                '/community' => $community->enabled($site, 'community') ? 'Discussions' : null,
                '/events' => $community->enabled($site, 'events') ? 'Events' : null,
                '/jobs' => app(JobBoard::class)->enabled($site) ? 'Jobs' : null,
            ]);

            $propertyLocation = $site->location_id ?? $selectedCommunity?->id;
            $properties = $propertyLocation !== null && PublicProperties::enabled($site)
                ? PublicProperties::recent($site, $propertyLocation) : collect();

            return view('communities', compact('site', 'portals', 'choices', 'preferredCommunity', 'selectedCommunity', 'otherRural', 'communityLinks', 'properties'));
        }
        abort_unless($site->isNetwork(), 404);
        BoundedPages::validate($request);
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'type' => 'nullable|string|max:40',
            'portal' => 'nullable|in:dedicated,network']);
        $locations = Location::selectable()->with('site.domain');
        foreach (KeywordSearch::patterns($filters['q'] ?? '') as $pattern) {
            $locations->where(fn ($match) => $match->whereRaw("LOWER(locations.name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereExists(fn ($alias) => $alias->selectRaw('1')->from('location_aliases')->whereColumn('location_id', 'locations.id')
                    ->whereRaw("LOWER(location_aliases.name) LIKE ? ESCAPE '!'", [$pattern])));
        }
        $activePortal = fn ($query) => $query->where('status', 'active')->whereHas('domain');
        $locations = $locations
            ->when(($filters['portal'] ?? null) === 'dedicated', fn ($query) => $query->whereHas('site', $activePortal))
            ->when(($filters['portal'] ?? null) === 'network', fn ($query) => $query->whereDoesntHave('site', $activePortal))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->orderBy('name')->orderBy('id')->paginate(24)->withQueryString();

        if ($request->is('api/*')) {
            return response()->json(['data' => $locations->map(fn (Location $location) => [
                'id' => $location->id, 'name' => $location->name, 'slug' => $location->slug, 'type' => $location->type,
            ]), 'meta' => ['page' => $locations->currentPage(), 'last_page' => $locations->lastPage(), 'total' => $locations->total()]]);
        }

        abort(404);
    }

    public function sitemap(Request $request, PublicSitemap $sitemap)
    {
        if (! PublicSitemap::available()) {
            return $this->sitemapUnavailable();
        }

        $result = $sitemap->inventory($request->attributes->get('site'));

        return response()->view($result['index'] ? 'sitemap-index' : 'sitemap', ['urls' => $result['urls']])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function sitemapSegment(Request $request, string $section, int $page, PublicSitemap $sitemap)
    {
        if (! PublicSitemap::available()) {
            return $this->sitemapUnavailable();
        }

        $urls = $sitemap->segment($request->attributes->get('site'), $section, $page);
        if ($urls === []) {
            return $this->sitemapUnavailable();
        }

        return response()->view('sitemap', compact('urls'))->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function sitemapUnavailable()
    {
        return response('Sitemap is not available.', 404, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function robots(Request $request)
    {
        $site = $request->attributes->get('site');

        if (! PublicSitemap::available()) {
            return response("User-agent: *\nDisallow: /\n")->header('Content-Type', 'text/plain; charset=UTF-8')
                ->header('X-Robots-Tag', 'noindex, nofollow');
        }
        $directives = "User-agent: *\nDisallow: /admin\nDisallow: /account\nDisallow: /auth\nDisallow: /login\nDisallow: /register\nDisallow: /oauth\nDisallow: /reset-password\nDisallow: /forgot-password\n";
        if (! config('network.staging')) {
            $directives .= 'Sitemap: '.NetworkUrl::to($site, '/sitemap.xml')."\n";
        }

        return response($directives)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
