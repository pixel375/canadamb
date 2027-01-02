<?php

use App\Http\Controllers\BusinessController;
use App\Http\Controllers\PublicController;
use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\Domain;
use App\Models\Location;
use App\Models\User;
use App\Support\BusinessDirectory;
use App\Support\PublicSitemap;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'session.driver' => 'array']);
app('session.store')->start();
app('view')->share('errors', new ViewErrorBag);

function auditCheck(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function auditRequest(Domain $domain, string $path, array $filters = [], ?User $member = null): Request
{
    $request = Request::create('https://'.$domain->host.$path, 'GET', $filters);
    $request->attributes->set('site', $domain->site);
    $request->setLaravelSession(app('session.store'));
    app()->instance('request', $request);
    $request->setUserResolver(fn () => $member);
    $route = app('router')->getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);
    return $request;
}

function mustBeMissing(Closure $probe): void
{
    try {
        $probe();
    } catch (ModelNotFoundException) {
        return;
    } catch (HttpExceptionInterface $exception) {
        auditCheck($exception->getStatusCode() === 404, 'Non-visible detail did not return 404');
        return;
    }
    throw new RuntimeException('Non-visible profile became accessible');
}

$scope = [
    'altona-gaapv' => ['Altona', 4227],
    'beausejour-gabyk' => ['Beausejour', 3123],
    'brandon' => ['Brandon', 50532],
    'carman-gaekx' => ['Carman', 2970],
    'dauphin' => ['Dauphin', 8034],
    'flin-flon' => ['Flin Flon', 4640],
    'gimli-gajfm' => ['Gimli', 2345],
    'custom-83fadbdb800673f558bd67cb9793e68564af8e8898af2189d083ac406de511a2' => ['Killarney', 2499],
    'la-salle-gaofz' => ['La Salle', 2471],
    'lorette-gaple' => ['Lorette', 3230],
    'minnedosa-garku' => ['Minnedosa', 2407],
    'mitchell-garqy' => ['Mitchell', 3136],
    'custom-b1fc11821dd1c47e36c95bf77678dd21180a5e002a663426575befd9cf768610' => ['Morden', 9103],
    'neepawa-gasyi' => ['Neepawa', 4938],
    'niverville-gatgy' => ['Niverville', 5593],
    'oakbank-gatug' => ['Oakbank', 5041],
    'portage-la-prairie' => ['Portage la Prairie', 12944],
    'selkirk-gayry' => ['Selkirk', 9761],
    'ste-anne-gaxxf' => ['Ste. Anne', 2891],
    'steinbach' => ['Steinbach', 17589],
    'stonewall-gbaqh' => ['Stonewall', 5046],
    'stony-mountain-gbarx' => ['Stony Mountain', 2160],
    'swan-river-gbbdr' => ['Swan River', 3989],
    'the-pas-gbboh' => ['The Pas', 7302],
    'thompson' => ['Thompson', 12329],
    'virden' => ['Virden', 2904],
    'winkler' => ['Winkler', 15335],
    'winnipeg' => ['Winnipeg', 758515],
];

DB::unprepared('SET TRANSACTION READ ONLY');
DB::beginTransaction();
try {
    auditCheck(config('network.prelaunch') && !PublicSitemap::available(), 'Private prelaunch or sitemap gate changed');
    $domains = Domain::with('site.location')->whereIn('host', ['canadamb.ca', 'brandonmb.ca'])->get()->keyBy('host');
    $network = $domains->get('canadamb.ca');
    $brandon = $domains->get('brandonmb.ca');
    auditCheck($network?->site?->isNetwork() && $brandon?->site?->location?->slug === 'brandon'
        && $network->site->status === 'active' && $brandon->site->status === 'active', 'Portal scope has changed');
    foreach ($domains as $domain) {
        $domain->site->setRelation('domain', $domain);
    }
    $directory = app(BusinessDirectory::class);
    $controller = app(BusinessController::class);
    auditCheck($directory->enabled($network->site) && $directory->enabled($brandon->site), 'The directory module is disabled');

    $profiles = Business::query();
    $hasOwner = fn ($members) => $members->where('business_memberships.role', 'owner');
    $counts = [];
    foreach (['all', 'active', 'pending'] as $status) {
        $query = (clone $profiles)->when($status !== 'all', fn ($rows) => $rows->where('status', $status));
        $total = (clone $query)->count();
        $claimed = (clone $query)->whereHas('members', $hasOwner)->count();
        $unclaimed = (clone $query)->whereDoesntHave('members')->count();
        $counts[$status] = ['profiles' => $total, 'claimed' => $claimed, 'unclaimed' => $unclaimed,
            'members_without_owner' => $total - $claimed - $unclaimed];
    }
    $counts['other_statuses'] = (clone $profiles)->whereNotIn('status', ['active', 'pending'])
        ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all();

    $locations = Location::selectable()->where('province', 'MB')->whereIn('slug', array_keys($scope))->get(['id', 'slug'])->keyBy('slug');
    auditCheck($locations->count() === 28, 'A directory community no longer resolves');
    $branches = BusinessLocation::open()->whereHas('business', fn ($business) => $business->where('status', 'active'))
        ->whereIn('location_id', $locations->pluck('id'));
    $rows = (clone $branches)->selectRaw('location_id, COUNT(DISTINCT business_id) as profiles, COUNT(*) as branches')
        ->groupBy('location_id')->get()->keyBy('location_id');
    $coverage = [];
    foreach ($scope as $slug => [$name, $population]) {
        $row = $rows->get($locations[$slug]->id);
        $count = (int) ($row?->profiles ?? 0);
        $coverage[] = ['community' => $name, 'slug' => $slug, 'active_profiles' => $count,
            'open_branches' => (int) ($row?->branches ?? 0), 'population_2021' => $population,
            'profiles_per_1000' => round(1000 * $count / $population, 2),
            'thin' => $count < 5 || 1000 * $count / $population < 2];
    }

    $localId = $brandon->site->location_id;
    $winnipegId = $locations['winnipeg']->id;
    $unclaimed = fn (Domain $host) => $directory->visible($host->site)->whereDoesntHave('members')
        ->whereIn('category', array_keys(BusinessDirectory::CATEGORIES));
    $local = $unclaimed($brandon)->whereDoesntHave('openLocations', fn ($branch) => $branch->where('location_id', '!=', $localId))
        ->orderByDesc('id')->firstOrFail();
    $away = $unclaimed($network)->whereHas('openLocations', fn ($branch) => $branch->where('location_id', $winnipegId))
        ->whereDoesntHave('openLocations', fn ($branch) => $branch->where('location_id', '!=', $winnipegId))
        ->orderByDesc('id')->firstOrFail();

    $browse = function (Domain $domain, array $filters = []) use ($controller) {
        return $controller->index(auditRequest($domain, '/businesses', $filters))->getData();
    };
    $whereWinnipeg = $browse($network, ['location' => 'winnipeg']);
    $whereBrandon = $browse($network, ['location' => 'brandon']);
    $brandonPage = $browse($brandon);
    $category = $browse($network, ['category' => $away->category, 'location' => 'winnipeg']);
    auditCheck($whereWinnipeg['selectedPlace']?->id === $winnipegId
        && $whereWinnipeg['businesses']->total() === (int) $rows->get($winnipegId)?->profiles, 'Winnipeg filter count mismatch');
    auditCheck($whereBrandon['selectedPlace']?->id === $localId
        && $whereBrandon['businesses']->total() === $brandonPage['businesses']->total()
        && $brandonPage['businesses']->total() === (int) $rows->get($localId)?->profiles, 'Brandon portal filter count mismatch');
    auditCheck($brandonPage['businesses']->getCollection()->every(fn ($item) => $item->openLocations()->where('location_id', $localId)->exists()),
        'Brandon directory contains an out-of-community result');
    auditCheck($category['businesses']->total() > 0
        && $category['businesses']->total() === (int) $whereWinnipeg['categoryCounts']->get($away->category)
        && $category['businesses']->getCollection()->every(fn ($item) => $item->category === $away->category), 'Category filter mismatch');

    foreach ([[$network, $away, ['location' => 'winnipeg']], [$brandon, $local, []]] as [$domain, $business, $filters]) {
        $results = $browse($domain, $filters + ['q' => $business->name, 'category' => $business->category]);
        auditCheck($results['businesses']->getCollection()->contains('id', $business->id), 'Matching search did not return the expected profile');
        $empty = $browse($domain, $filters + ['q' => 'canadambdirectoryaudit9f82b0']);
        auditCheck($empty['businesses']->total() === 0, 'A no-match keyword returned businesses');
    }
    $path = '/businesses/'.$away->slug;
    mustBeMissing(fn () => $controller->show(auditRequest($brandon, $path), $away->slug));
    mustBeMissing(fn () => $controller->claimLocations(auditRequest($brandon, $path.'/claim-locations'), $away->slug));

    $verified = (new User)->forceFill(['id' => 0, 'email_verified_at' => now()]);
    $unverified = new User;
    $claims = [];
    foreach ([[$network, $away], [$brandon, $local]] as [$domain, $business]) {
        $path = '/businesses/'.$business->slug;
        $loggedIn = $controller->show(auditRequest($domain, $path, member: $verified), $business->slug)->getData();
        $guest = $controller->show(auditRequest($domain, $path), $business->slug)->getData();
        $unconfirmed = $controller->show(auditRequest($domain, $path, member: $unverified), $business->slug)->getData();
        $claimRequest = auditRequest($domain, $path.'/claim-locations', member: $verified);
        $middleware = $claimRequest->route()->gatherMiddleware();
        $chooser = $controller->claimLocations($claimRequest, $business->slug);
        auditCheck($loggedIn['claimable'] && $loggedIn['canClaim'], $domain->host.' verified member cannot claim an unclaimed profile');
        auditCheck($guest['claimable'] && !$guest['canClaim'] && !$unconfirmed['canClaim'], $domain->host.' guest or unverified member claim eligibility mismatch');
        auditCheck($chooser->getStatusCode() === 200 && in_array('auth', $middleware, true) && in_array('verified', $middleware, true),
            $domain->host.' claim chooser access or route middleware mismatch');
        $claims[$domain->host] = ['unclaimed_available_to_verified_member' => true, 'guest_and_unverified_cannot_claim' => true,
            'visible_claimable_profiles' => $directory->visible($domain->site)->whereDoesntHave('members')->count()];
    }

    $owned = $directory->visible($network->site)->whereHas('members', $hasOwner)->first();
    if ($owned) {
        $path = '/businesses/'.$owned->slug;
        $details = $controller->show(auditRequest($network, $path, member: $verified), $owned->slug)->getData();
        auditCheck($details['claimed'] && !$details['claimable'] && !$details['canClaim'], 'Claimed profile is available for a new claim');
        mustBeMissing(fn () => $controller->claimLocations(auditRequest($network, $path.'/claim-locations', member: $verified), $owned->slug));
    }

    $sitemap = app(PublicSitemap::class);
    $publicController = app(PublicController::class);
    $sitemapCounts = [];
    $eligibleKeys = [];
    foreach ([[$network, $away], [$brandon, $local]] as [$domain, $sample]) {
        $urls = $sitemap->segment($domain->site, 'businesses', 1);
        $slugs = array_map(fn ($url) => basename(parse_url($url, PHP_URL_PATH)), $urls);
        $visible = $directory->visible($domain->site)->pluck('slug')->all();
        $sitemapResponse = $publicController->sitemap(auditRequest($domain, '/sitemap.xml'), $sitemap);
        auditCheck($sitemapResponse->getStatusCode() === 404 && $sitemapResponse->headers->get('X-Robots-Tag') === 'noindex, nofollow',
            'Sitemap becomes available during private prelaunch');
        auditCheck(in_array($sample->slug, $slugs, true) && array_diff($slugs, $visible) === []
            && count($slugs) === count(array_unique($slugs))
            && collect($urls)->every(fn ($url) => parse_url($url, PHP_URL_HOST) === $domain->host), 'Sitemap eligibility or canonical host mismatch');
        $eligibleKeys[$domain->host] = $slugs;
        $sitemapCounts[$domain->host] = ['eligible_business_profiles' => count($slugs), 'published' => false];
    }
    auditCheck(array_intersect($eligibleKeys[$network->host], $eligibleKeys[$brandon->host]) === [],
        'Duplicate business canonical across portals');
    $split = array_unique(array_merge($eligibleKeys[$network->host], $eligibleKeys[$brandon->host]));
    auditCheck(count($split) === $directory->visible($network->site)->count(), 'Visible business profiles are missing from the sitemap eligibility inventory');

    $result = ['profile_counts' => $counts, 'community_coverage' => $coverage,
        'distinct_active_profiles_in_28_communities' => (clone $branches)->distinct()->count('business_id'),
        'search_filter_and_scope_checks' => ['canadamb_search' => true, 'brandonmb_search' => true, 'category_with_location' => true,
            'winnipeg_filter_total' => $whereWinnipeg['businesses']->total(), 'brandon_filter_total' => $brandonPage['businesses']->total(),
            'brandon_nonlocal_profile_and_claim_404' => true],
        'claims' => $claims, 'claimed_profile_reclaim_blocked' => $owned ? true : null,
        'sitemap' => $sitemapCounts, 'indexing_available' => PublicSitemap::available(), 'mode' => 'production read-only transaction and GET handlers'];
} finally {
    DB::rollBack();
}
echo 'DIRECTORY_AUDIT_JSON ', json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
