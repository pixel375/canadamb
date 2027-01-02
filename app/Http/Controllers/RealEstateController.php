<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Support\AgentPortfolios;
use App\Support\BrowseReturn;
use App\Support\ContentReports;
use App\Support\HomepagePreferences;
use App\Support\LocationScope;
use App\Support\NetworkUrl;
use App\Support\PropertyInquiry;
use App\Support\PropertySaves;
use App\Support\PublicProperties;
use App\Support\PublicSitemap;
use App\Support\RealEstateSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class RealEstateController extends Controller
{
    public function index(Request $request)
    {
        $filters = RealEstateSearch::filters($request);
        $site = $request->attributes->get('site');
        $locations = $site->isNetwork() ? Location::selectable()->orderBy('name')->get() : collect();
        $selectedLocation = $site->isNetwork() && isset($filters['location'])
            ? LocationScope::forBrowsing($site, $filters['location'])
            : null;
        if ($site->isNetwork() === false) {
            unset($filters['location']);
        }

        abort_unless(PublicProperties::moduleEnabled($site), 404);
        $query = RealEstateSearch::matching($site, $filters)->with(PublicProperties::relations($site));
        $items = $query->paginate(18)->appends(LocationScope::preserveAll($filters));
        $publicEnabled = PublicProperties::enabled($site);

        $browseContext = BrowseReturn::capture($request, 'from_properties', $filters, $items->currentPage());

        return response()->view('real-estate.index', compact('browseContext', 'items', 'filters', 'locations', 'selectedLocation', 'publicEnabled'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function show(Request $request, int $property)
    {
        $item = $this->visible($request)->findOrFail($property);
        $canonical = NetworkUrl::to(PublicProperties::canonicalSite($item), '/real-estate/'.$item->id);

        $site = $request->attributes->get('site');
        $related = HomepagePreferences::shows($request->user(), 'real-estate')
            ? $this->visible($request)->whereKeyNot($item->id)->where('transaction', $item->transaction)
                ->where('location_id', $item->location_id)->orderByRaw('CASE WHEN property_type = ? THEN 0 ELSE 1 END', [$item->property_type])
                ->latest('approved_at')->orderByDesc('id')->limit(4)->get()
            : collect();
        // Only verified members see the save action; reuse its display
        // availability instead of checking the feature again in Blade.
        $canSave = $request->user()?->hasVerifiedEmail() && PropertySaves::enabled($site);
        $saved = $canSave && PropertySaves::owned($request)->where('kind', 'property')->where('property_listing_id', $item->id)->exists();

        $agentCard = AgentPortfolios::card($item);
        $canManage = $request->user()?->hasVerifiedEmail()
            && PropertyListing::whereKey($item->id)->where('owner_id', $request->user()->id)->exists();
        $canReport = $request->user()?->hasVerifiedEmail() && ContentReports::propertyReportingEnabled() && ! $canManage;
        $structuredData = PublicSitemap::available() ? [
            '@context' => 'https://schema.org',
            '@type' => 'RealEstateListing',
            'name' => $item->title,
            'description' => $item->description,
            'url' => $canonical,
            'contentLocation' => ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress',
                'addressLocality' => $item->location->name, 'addressRegion' => 'MB', 'addressCountry' => 'CA']],
            'offers' => ['@type' => 'Offer', 'price' => $item->price_cents / 100, 'priceCurrency' => 'CAD'],
        ] : null;
        if ($structuredData !== null && ($photo = $item->photos->first())) {
            $structuredData['image'] = $canonical.'/photo/'.$photo->id.'?size=full';
        }
        if ($structuredData !== null && $item->transaction === 'rent') {
            $structuredData['offers']['priceSpecification'] = [
                '@type' => 'UnitPriceSpecification', 'price' => $item->price_cents / 100, 'priceCurrency' => 'CAD', 'unitCode' => 'MON',
            ];
        }

        $canInquire = $request->user() && PropertyInquiry::advertiser($item->id, $request->user()) !== null;

        $browseContext = BrowseReturn::read($request, 'from_properties');
        $browseReturn = BrowseReturn::url($browseContext);

        return response()->view('real-estate.show', compact('browseContext', 'browseReturn', 'item', 'canonical', 'related', 'saved', 'canSave', 'agentCard', 'canManage', 'structuredData', 'canReport', 'canInquire'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function markSold(Request $request, int $property)
    {
        $data = $request->validate(['version' => 'required|string|size:64', 'confirm_sold' => 'accepted',
            'show_sold' => 'sometimes|boolean']);
        AgentPortfolios::markSold($request->attributes->get('site'), $request->user(), $property, $data['version'], (bool) ($data['show_sold'] ?? false));

        return redirect(LocationScope::detailUrl('/account/profile'))->with('status', 'Property marked sold and removed from active listings.');
    }

    public function photo(Request $request, int $property, int $photo)
    {
        $site = $request->attributes->get('site');
        $item = PublicProperties::visible($site)->findOrFail($property);

        return PropertyDraftController::privatePhoto($item, $photo, $request->query('size') === 'full', approvedOnly: true);
    }

    /**
     * No live property can appear without an explicit separate rollout flag.
     * The existing draft and review flows NEVER assign the published status.
     */
    private function visible(Request $request): Builder
    {
        $site = $request->attributes->get('site');
        abort_unless(PublicProperties::moduleEnabled($site), 404);

        return PublicProperties::visible($site)->with(PublicProperties::relations($site));
    }
}
