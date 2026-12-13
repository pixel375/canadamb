<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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

    public static function cardDetails(Listing $item): array
    {
        $attributes = $item->getAttribute('attributes') ?? [];
        $fields = match ($item->category) {
            'cars' => ['year', 'make', 'model', 'mileage'],
            'rvs' => ['year', 'make', 'model', 'length'],
            'farm' => ['year', 'make', 'model', 'hours'],
            'electronics', 'computers', 'phones', 'gaming', 'appliances', 'tools' => ['brand', 'model'],
            'powersports' => ['year', 'make', 'model', 'mileage'],
            'trailers' => ['year', 'make', 'model', 'length'],
            default => [],
        };
        $details = [];
        foreach ($fields as $field) {
            $value = $attributes[$field] ?? null;
            if (! is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            $details[] = match ($field) {
                'mileage' => is_numeric($value) ? number_format((float) $value).' km' : (string) $value,
                'hours' => is_numeric($value) ? number_format((float) $value).' hrs' : (string) $value,
                'length' => is_numeric($value) ? (string) (float) $value.' ft' : (string) $value,
                default => (string) $value,
            };
        }

        return $details;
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
