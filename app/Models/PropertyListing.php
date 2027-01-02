<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['owner_id', 'location_id', 'title', 'description', 'transaction', 'property_type', 'seller_type', 'price_cents',
    'bedrooms', 'bathrooms', 'floor_area', 'acreage', 'year_built', 'available_on', 'pets_allowed', 'private_address', 'legal_land_description'])]
class PropertyListing extends Model
{
    protected $attributes = ['status' => 'draft'];

    public const TYPES = ['house' => 'Detached house', 'townhouse' => 'Townhouse', 'condo' => 'Condominium',
        'apartment' => 'Apartment', 'room' => 'Room', 'duplex' => 'Duplex', 'manufactured-home' => 'Manufactured home',
        'acreage' => 'Acreage', 'farm' => 'Farm', 'vacant-land' => 'Vacant land',
        'commercial' => 'Commercial', 'industrial' => 'Industrial', 'other' => 'Other'];

    public const SELLERS = ['owner' => 'Owner', 'landlord' => 'Landlord', 'agent' => 'Agent', 'brokerage' => 'Brokerage', 'builder' => 'Builder'];

    public const DETAIL_FIELDS = ['bedrooms', 'bathrooms', 'floor_area', 'acreage', 'year_built', 'available_on', 'pets_allowed'];

    public static function detailFields(string $type, string $transaction): array
    {
        $residential = ! in_array($type, ['commercial', 'industrial', 'vacant-land'], true);
        $built = $type !== 'vacant-land';
        $lot = ! in_array($type, ['apartment', 'condo', 'room'], true);

        return array_keys(array_filter([
            'bedrooms' => $residential,
            'bathrooms' => $residential,
            'floor_area' => $built,
            'acreage' => $lot,
            'year_built' => $built,
            'available_on' => $transaction === 'rent',
            'pets_allowed' => $residential && $transaction === 'rent',
        ]));
    }

    public function displayPrice(): string
    {
        return '$'.number_format($this->price_cents / 100, $this->price_cents % 100 === 0 ? 0 : 2)
            .($this->transaction === 'rent' ? ' / month' : '');
    }

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'pets_allowed' => 'boolean', 'available_on' => 'date'];
    }

    public function contentVersion(): string
    {
        return hash('sha256', $this->contentFingerprint().'|'.($this->latestLifecycleEvent()?->id ?? 0));
    }

    // The stable fingerprint preserves compatibility with earlier authority declarations.
    public function contentFingerprint(): string
    {
        $attributes = $this->getRawOriginal();
        ksort($attributes);
        $photos = $this->photos()->get(['id', 'position', 'image_path', 'thumbnail_path'])->toArray();

        return hash('sha256', json_encode([$attributes, $photos], JSON_THROW_ON_ERROR));
    }

    public function latestLifecycleEvent(): ?object
    {
        return DB::table('audit_logs')->whereIn('action', ['property-draft.created', 'property-draft.revised', 'property-draft.authority-declared',
            'property-draft.review', 'property-draft.request-changes', 'property-draft.review-withdrawn', 'property-draft.withdrawn',
            'property-publication.authority-confirmed', 'property-publication.published', 'property-publication.withdrawn',
            'property-publication.retired-for-revision', 'property-publication.completed', 'property.agent-reported-sold', 'property.sold-visibility-updated'])
            ->where('context->property', $this->id)->latest('id')->first(['id', 'action', 'actor_id', 'context', 'created_at']);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(PropertyPhoto::class)->orderBy('position');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
