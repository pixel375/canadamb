<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Marketplace
{
    public const CATEGORIES = [
        'cars' => 'Cars & Trucks', 'powersports' => 'Motorcycles & Powersports', 'rvs' => 'RVs & Campers',
        'trailers' => 'Trailers', 'auto-parts' => 'Auto Parts', 'furniture' => 'Furniture', 'appliances' => 'Appliances',
        'home' => 'Home & Garden', 'electronics' => 'Electronics', 'computers' => 'Computers', 'phones' => 'Phones',
        'gaming' => 'Gaming', 'tools' => 'Tools', 'farm' => 'Farm Equipment', 'outdoor' => 'Outdoor Equipment',
        'hunting-trapping' => 'Hunting & Trapping', 'sports' => 'Sports', 'clothing' => 'Clothing', 'collectibles' => 'Collectibles', 'pets' => 'Pet Supplies',
        'kids' => 'Baby & Kids', 'food' => 'Food', 'other' => 'Other',
    ];

    public const CONDITIONS = ['new' => 'New', 'like-new' => 'Like new', 'good' => 'Good', 'fair' => 'Fair', 'parts' => 'For parts'];

    public const FIELDS = [
        'cars' => ['make' => 'Make', 'model' => 'Model', 'year' => 'Year', 'mileage' => 'Mileage (km)', 'fuel' => 'Fuel', 'transmission' => 'Transmission'],
        'rvs' => ['make' => 'Manufacturer', 'model' => 'Model', 'year' => 'Year', 'length' => 'Length (ft)', 'slides' => 'Slides', 'type' => 'Type'],
        'electronics' => ['brand' => 'Brand', 'model' => 'Model', 'specifications' => 'Specifications'],
        'computers' => ['brand' => 'Brand', 'model' => 'Model', 'specifications' => 'Specifications'],
        'phones' => ['brand' => 'Brand', 'model' => 'Model', 'specifications' => 'Specifications'],
        'gaming' => ['brand' => 'Brand', 'model' => 'Model', 'platform' => 'Platform'],
        'powersports' => ['make' => 'Make', 'model' => 'Model', 'year' => 'Year', 'mileage' => 'Mileage (km)'],
        'trailers' => ['make' => 'Manufacturer', 'model' => 'Model', 'year' => 'Year', 'length' => 'Length (ft)', 'type' => 'Type'],
        'appliances' => ['brand' => 'Brand', 'model' => 'Model', 'type' => 'Appliance type'],
        'tools' => ['brand' => 'Brand', 'model' => 'Model', 'type' => 'Tool type'],
        'farm' => ['make' => 'Make', 'model' => 'Model', 'year' => 'Year', 'hours' => 'Operating hours', 'attachments' => 'Attachments'],
    ];

    public static function details(Listing $item): array
    {
        $attributes = $item->getAttribute('attributes') ?? [];
        $details = [];
        foreach (self::FIELDS[$item->category] ?? [] as $field => $label) {
            $raw = $attributes[$field] ?? null;
            if (! is_string($raw) && ! is_int($raw) && ! is_float($raw)) {
                continue;
            }
            $value = Str::trim((string) $raw);
            if (in_array(strtolower($value), ['', 'n/a', 'not applicable', 'not specified', 'unknown'], true)
                || preg_match('/\A[-–—]+\z/u', $value)) {
                continue;
            }

            $details[$field] = [
                'label' => match ($field) {
                    'mileage' => 'Mileage',
                    'length' => 'Length',
                    'fuel' => 'Fuel type',
                    default => $label,
                },
                'value' => is_numeric($value) ? match ($field) {
                    'mileage' => number_format((float) $value).' km',
                    'hours' => number_format((float) $value).' h',
                    'length' => (float) $value.' ft',
                    default => $value,
                } : $value,
            ];
        }

        if ($item->category !== 'food' && isset(self::CONDITIONS[$item->condition])) {
            $details['condition'] = ['label' => 'Condition', 'value' => self::CONDITIONS[$item->condition]];
        }

        return $details;
    }

    public static function structuredData(Listing $item, string $canonical, array $details): array
    {
        $product = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $item->title,
            'description' => Str::squish(strip_tags($item->description)),
            'url' => $canonical,
            'category' => $item->categoryRecord->name,
            'offers' => [
                '@type' => 'Offer',
                'url' => $canonical,
                'price' => number_format($item->price_cents / 100, 2, '.', ''),
                'priceCurrency' => 'CAD',
                'availability' => 'https://schema.org/InStock',
            ],
        ];

        if ($photo = $item->media->first()) {
            $product['image'] = $canonical.'/photo/'.$photo->id;
        }
        $brand = $details['brand']['value'] ?? $details['make']['value'] ?? null;
        if ($brand !== null) {
            $product['brand'] = ['@type' => 'Brand', 'name' => $brand];
        }
        if (isset($details['model'])) {
            $product['model'] = $details['model']['value'];
        }
        $condition = isset($details['condition']) ? match ($item->condition) {
            'new' => 'https://schema.org/NewCondition',
            'like-new', 'good', 'fair' => 'https://schema.org/UsedCondition',
            default => null,
        } : null;
        if ($condition !== null) {
            $product['offers']['itemCondition'] = $condition;
            unset($details['condition']);
        }
        unset($details['brand'], $details['make'], $details['model']);
        if ($details !== []) {
            $product['additionalProperty'] = array_values(array_map(
                fn (array $detail) => ['@type' => 'PropertyValue', 'name' => $detail['label'], 'value' => $detail['value']],
                $details,
            ));
        }

        return $product;
    }

    public function enabled(Site $site): bool
    {
        return app(NetworkSettings::class)->forSite($site)['modules']['marketplace'] ?? false;
    }

    public function visible(Site $site): Builder
    {
        return Listing::query()->with(['location', 'categoryRecord', 'media'])->active()
            ->when($site->location_id !== null, fn (Builder $query) => $query->where('location_id', $site->location_id));
    }

    public function canonicalSite(Listing $listing): Site
    {
        if ($listing->relationLoaded('location') && $listing->location->relationLoaded('site')) {
            $site = $listing->location->site;
        } else {
            $site = Site::with('domain')->where('location_id', $listing->location_id)->first();
        }

        if ($site && $site->status === 'active' && $this->enabled($site)) {
            return $site;
        }

        return NetworkUrl::main();
    }

    public function history(Listing $listing, ?string $from, ?int $actor, ?string $reason = null): void
    {
        DB::table('listing_status_history')->insert([
            'listing_id' => $listing->id, 'actor_id' => $actor, 'previous_status' => $from,
            'status' => $listing->status, 'reason' => $reason, 'created_at' => now(),
        ]);
    }

    public function changeStatus(Listing $listing, string $status, ?int $actor, ?string $reason = null, bool $notifyOwner = true): void
    {
        $from = $listing->status;
        $listing->status = $status;
        if ($status === 'active') {
            if (! $listing->published_at) {
                $listing->published_at = now();
                $listing->expires_at = now()->addDays(30);
            } elseif (! $listing->expires_at?->isFuture()) {
                $listing->published_at = now();
                $listing->expires_at = now()->addDays(7);
            }
        }
        $listing->save();
        $this->history($listing, $from, $actor, $reason);
        if ($notifyOwner && $from !== $status && in_array($status, ['active', 'rejected', 'removed', 'expired'], true) && $actor !== $listing->user_id) {
            OwnerNotifications::record($listing->user_id, 'listing', $listing->id, $status === 'active' ? 'approved' : $status);
        }
    }
}
