<?php

namespace App\Support;

use App\Http\Middleware\RestrictPrelaunch;
use App\Models\PropertyListing;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PublicProperties
{
    public static function moduleEnabled(Site $site): bool
    {
        $modules = app(NetworkSettings::class)->forSite($site)['modules'];

        return ($modules['marketplace'] ?? false) && ($modules['real-estate'] ?? true);
    }

    public static function privatePreviewEnabled(): bool
    {
        return (bool) config('network.private_property_preview')
            && config('network.prelaunch')
            && ! config('network.public_registration_enabled')
            && ! config('network.public_indexing_enabled')
            && filled(config('app.key'))
            && RestrictPrelaunch::validHash(config('network.prelaunch_password_hash'));
    }

    public static function enabled(Site $site): bool
    {
        return (config('network.real_estate_public_listings') || self::privatePreviewEnabled()) && self::moduleEnabled($site)
            && self::schemaReady();
    }

    public static function schemaReady(): bool
    {
        return Schema::hasColumns('property_publications', ['property_listing_id', 'reviewer_id', 'location_id', 'title', 'description', 'transaction', 'property_type', 'seller_type', 'price_cents', 'bedrooms', 'bathrooms', 'floor_area', 'acreage', 'year_built', 'available_on', 'pets_allowed', 'brokerage_name', 'authority_reference', 'registration_reference', 'approved_at', 'expires_at', 'revoked_at'])
            && Schema::hasColumns('property_publication_photos', ['property_listing_id', 'property_photo_id', 'image_path', 'thumbnail_path', 'image_sha256', 'thumbnail_sha256']);
    }

    public static function visible(Site $site): Builder
    {
        if (! self::enabled($site)) {
            return PropertyListing::query()->whereRaw('1 = 0');
        }

        // Public reads use a distinct reviewed snapshot, not mutable private
        // draft text, address, contact fields or unapproved photo selections.
        $snapshot = DB::table('property_publications as publication')
            ->join('property_listings as draft', 'draft.id', '=', 'publication.property_listing_id')
            ->join('locations as place', 'place.id', '=', 'publication.location_id')
            ->where('draft.status', 'published')->whereColumn('draft.location_id', 'publication.location_id')
            ->whereNotNull('publication.approved_at')
            ->where('publication.approved_at', '<=', now())->where('publication.expires_at', '>', now())
            ->whereNull('publication.revoked_at')->whereRaw("TRIM(publication.authority_reference) <> ''")
            ->where('place.province', 'MB')->where('place.selectable', true)
            ->whereIn('publication.transaction', ['sale', 'rent'])
            ->whereIn('publication.property_type', array_keys(PropertyListing::TYPES))
            ->whereIn('publication.seller_type', array_keys(PropertyListing::SELLERS))
            ->where(fn ($query) => $query->whereNotIn('publication.seller_type', ['agent', 'brokerage'])
                ->orWhere(fn ($agent) => $agent->whereNotNull('publication.brokerage_name')->whereRaw("TRIM(publication.brokerage_name) <> ''")
                    ->whereNotNull('publication.registration_reference')->whereRaw("TRIM(publication.registration_reference) <> ''")))
            ->select(['publication.property_listing_id as id', 'publication.location_id', 'publication.title', 'publication.description',
                'publication.transaction', 'publication.property_type', 'publication.seller_type', 'publication.price_cents',
                'publication.bedrooms', 'publication.bathrooms', 'publication.floor_area', 'publication.acreage', 'publication.year_built',
                'publication.available_on', 'publication.pets_allowed', 'publication.brokerage_name', 'publication.approved_at', 'publication.expires_at']);

        PropertyPublicationProvenance::restrict($snapshot);
        AgentPortfolios::restrictProfessionalAds($snapshot);
        $snapshot->selectRaw("CASE WHEN publication.seller_type IN ('agent','brokerage') THEN draft.owner_id ELSE NULL END AS agent_member_id");

        return PropertyListing::query()->fromSub($snapshot, 'property_listings')
            ->when($site->location_id !== null, fn (Builder $query) => $query->where('location_id', $site->location_id));
    }

    public static function recent(Site $site, ?int $location): Collection
    {
        return self::visible($site)->with(self::relations($site))
            ->when($location !== null, fn (Builder $query) => $query->where('location_id', $location))
            ->latest('approved_at')->latest('id')->limit(4)->get();
    }

    public static function relations(Site $site): array
    {
        return ['location', 'photos' => function ($query) use ($site) {
            if (! self::enabled($site)) {
                // Public eager loading must never fall back to private draft photos.
                $query->whereRaw('1 = 0');

                return;
            }
            self::approvedPhotos($query);
        }];
    }

    public static function approvedPhotos($query): void
    {
        // Match the exact reviewed file paths as well as the property/photo
        // IDs. A replacement or unreviewed photo is not implicitly public.
        $query->whereExists(fn ($approved) => $approved->selectRaw('1')->from('property_publication_photos as approved_photo')
            ->whereColumn('approved_photo.property_listing_id', 'property_photos.property_listing_id')
            ->whereColumn('approved_photo.property_photo_id', 'property_photos.id')
            ->whereColumn('approved_photo.image_path', 'property_photos.image_path')
            ->whereColumn('approved_photo.thumbnail_path', 'property_photos.thumbnail_path'));
    }

    public static function canonicalSite(PropertyListing $property): Site
    {
        $property->loadMissing('location.site.domain');
        $local = $property->location?->site;

        return $local?->status === 'active' && $local->domain && self::moduleEnabled($local) ? $local : NetworkUrl::main();
    }
}
