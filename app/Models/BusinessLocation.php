<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['business_id', 'location_id', 'address', 'address_key', 'source_id', 'external_key', 'location_status', 'imported_at', 'last_verified_at', 'website', 'public_email', 'phone', 'hours'])]
class BusinessLocation extends Model
{
    public const DETAIL_FIELDS = ['website', 'public_email', 'phone', 'hours'];

    public function details(): array
    {
        return $this->only(self::DETAIL_FIELDS);
    }

    public function detailsVersion(): string
    {
        return hash('sha256', json_encode([$this->business_id, $this->location_id, $this->address, $this->details()], JSON_THROW_ON_ERROR));
    }

    public function publicDetails(Business $business): array
    {
        return array_replace($business->only(self::DETAIL_FIELDS), array_filter($this->details(), fn ($value) => $value !== null));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('location_status', '!=', 'closed');
    }

    public function isOpen(): bool
    {
        return $this->location_status !== 'closed';
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
