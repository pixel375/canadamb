<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Site;
use App\Support\BoundedPages;
use App\Support\BusinessDirectory;
use App\Support\Community;
use App\Support\CommunitySuggestions;
use App\Support\CustomCommunities;
use App\Support\JobBoard;
use App\Support\KeywordSearch;
use App\Support\LocationScope;
use App\Support\Marketplace;
use App\Support\NetworkSettings;
use App\Support\NetworkUrl;
use App\Support\News;
use App\Support\PublicProperties;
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

        return view('home', $this->homeData($site, $marketplace, $request->query('location')));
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

    public function homeData(Site $site, Marketplace $marketplace, mixed $preferred = null): array
    {
        $location = LocationScope::forBrowsing($site, $preferred);
        // Select the same diverse set of cards before loading display-only relationships.
        $latest = $marketplace->enabled($site)
            ? $marketplace->visible($site)->without(['location', 'categoryRecord', 'media'])->when($location, fn ($query) => $query->where('location_id', $location->id))
                ->latest('published_at')->orderByDesc('id')->limit(50)->get()
            : collect();
        $differentSellers = $latest->unique('user_id');
        $cards = $differentSellers->concat($latest->diff($differentSellers))->take(5);
        if ($cards->isNotEmpty()) {
            $cards->load(['location', 'media']);
        }
        $directory = app(BusinessDirectory::class);
        $updates = $directory->enabled($site) ? $directory->updates($location?->id)->without(['branch.business', 'branch.location'])->with('branch')->limit(50)->get() : collect();
        $differentBusinesses = $updates->unique(fn ($update) => $update->branch->business_id);
        $updateCards = $differentBusinesses->concat($updates->diff($differentBusinesses))->take(5);
        if ($updateCards->isNotEmpty()) {
            $updateCards->loadMissing(['branch.business', 'branch.location']);
        }
        $news = app(News::class);
        $community = app(Community::class);
        $jobs = app(JobBoard::class);

        return [
            'location' => $location, 'latest' => $cards,
            'businessUpdates' => $updateCards,
            'articles' => $news->enabled($site) ? $news->visible($location?->id)->limit(4)->get() : collect(),
            'recentDiscussions' => $community->enabled($site, 'community')
                ? $community->threads($location?->id)->latest('last_activity_at')->latest('id')->limit(4)->get() : collect(),
            'upcomingEvents' => $community->enabled($site, 'events')
                ? $community->upcoming($community->events($location?->id))->oldest('starts_at')->oldest('id')->limit(4)->get() : collect(),
            'latestJobs' => $jobs->enabled($site)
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

            return view('communities', compact('site', 'portals', 'choices', 'preferredCommunity', 'selectedCommunity', 'otherRural', 'communityLinks'));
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

    public function sitemap(Request $request, Marketplace $marketplace, BusinessDirectory $businesses, News $news)
    {
        // Public browsing and verified signup do not authorize publishing a
        // crawler inventory. Even an unlocked preview cannot bypass this.
        if (config('network.prelaunch') || config('network.staging') || ! config('network.public_indexing_enabled')) {
            return response('Sitemap is not available.', 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
                'X-Robots-Tag' => 'noindex, nofollow',
            ]);
        }

        $site = $request->attributes->get('site');
        $urls = [NetworkUrl::to($site)];
        $urls[] = NetworkUrl::to($site, '/communities');
        foreach (['/faq', '/about', '/contact', '/safety', '/privacy-overview', '/photo-credits'] as $path) {
            $urls[] = NetworkUrl::to($site, $path);
        }
        // Seven record modules; 7,000 each stays below 50,000 URLs even with landing pages.
        // Add segmented sitemaps before raising this conservative bound.
        $moduleLimit = 7000;
        if ($marketplace->enabled($site)) {
            $overridable = in_array('marketplace', app(NetworkSettings::class)->published()['permitted_module_overrides'], true);
            $listings = $marketplace->visible($site);
            if ((clone $listings)->exists()) {
                $urls[] = NetworkUrl::to($site, '/marketplace');
            }
            $listings->where(function ($query) use ($site, $overridable) {
                if ($site->isNetwork()) {
                    $query->whereDoesntHave('location.site', fn ($local) => $local->where('status', 'active')->when(
                        $overridable, fn ($community) => $community->where(fn ($settings) => $settings
                            ->whereNull('overrides->modules->marketplace')->orWhere('overrides->modules->marketplace', true)),
                    ));
                }
            })->orderBy('id')->limit($moduleLimit);
            foreach ($listings->cursor() as $listing) {
                $urls[] = NetworkUrl::to($site, '/marketplace/'.$listing->id);
            }
        }
        if (PublicProperties::moduleEnabled($site) && config('network.real_estate_public_listings')) {
            $properties = PublicProperties::visible($site)->with('location.site.domain')->orderBy('id');
            if ($properties->exists()) {
                $urls[] = NetworkUrl::to($site, '/real-estate');
            }
            foreach ($properties->lazy(250)->take($moduleLimit) as $property) {
                if (PublicProperties::canonicalSite($property)->id === $site->id) {
                    $urls[] = NetworkUrl::to($site, '/real-estate/'.$property->id);
                }
            }
        }
        if ($businesses->enabled($site)) {
            $profiles = $businesses->visible($site)->with('openLocations.location.site.domain')->orderBy('id')->limit($moduleLimit);
            if ($profiles->exists()) {
                $urls[] = NetworkUrl::to($site, '/businesses');
            }
            foreach ($profiles->lazy(250)->take($moduleLimit) as $business) {
                if ($businesses->canonicalSite($business)->id === $site->id) {
                    $urls[] = NetworkUrl::to($site, '/businesses/'.$business->slug);
                }
            }
        }
        if ($news->enabled($site)) {
            $articles = $news->visible($site->location_id)->with('location.site.domain')->reorder('id')->limit($moduleLimit);
            if ($articles->exists()) {
                $urls[] = NetworkUrl::to($site, '/news');
            }
            foreach ($articles->lazy(250)->take($moduleLimit) as $article) {
                if ($news->canonicalSite($article)->id === $site->id) {
                    $urls[] = NetworkUrl::to($site, '/news/'.$article->id);
                }
            }
        }
        $community = app(Community::class);
        foreach (['community' => $community->threads($site->location_id), 'events' => $community->upcoming($community->events($site->location_id))] as $module => $query) {
            if (! $community->enabled($site, $module) || ! $query->exists()) {
                continue;
            }
            $urls[] = NetworkUrl::to($site, '/'.$module);
            foreach ($query->with('location.site.domain')->orderBy('id')->lazy(250)->take($moduleLimit) as $item) {
                if ($community->canonicalSite($item, $module)->id === $site->id) {
                    $urls[] = NetworkUrl::to($site, '/'.$module.'/'.$item->id);
                }
            }
        }
        $jobs = app(JobBoard::class);
        if ($jobs->enabled($site)) {
            $postings = $jobs->visible($site->location_id);
            if ($postings->exists()) {
                $urls[] = NetworkUrl::to($site, '/jobs');
            }
            foreach ($postings->with('branch.location.site.domain')->orderBy('id')->lazy(250)->take($moduleLimit) as $job) {
                if ($jobs->canonicalSite($job)->id === $site->id) {
                    $urls[] = NetworkUrl::to($site, '/jobs/'.$job->id);
                }
            }
        }

        $urls = array_values(array_unique($urls));

        return response()->view('sitemap', compact('urls'))->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(Request $request)
    {
        $site = $request->attributes->get('site');

        if (config('network.prelaunch') || config('network.staging') || ! config('network.public_indexing_enabled')) {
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
