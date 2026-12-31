<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['slug', 'name', 'category', 'description', 'website', 'public_email', 'phone', 'hours', 'status'])]
class Business extends Model
{
    public function profileVersion(): string
    {
        $branches = $this->locations()->orderBy('id')->get(['id', 'location_id', 'address', 'location_status', 'source_id', 'external_key', ...BusinessLocation::DETAIL_FIELDS])->toArray();

        return hash('sha256', json_encode([$this->name, $this->category, $this->description, $this->website,
            $this->public_email, $this->phone, $this->hours, $this->status, $this->updated_at?->toIso8601String(), $branches], JSON_THROW_ON_ERROR));
    }

    public function locations(): HasMany
    {
        return $this->hasMany(BusinessLocation::class);
    }

    public function isUnclaimedImport(): bool
    {
        return $this->locations->isNotEmpty() && $this->locations->every(
            fn (BusinessLocation $branch) => $branch->source_id !== null && $branch->external_key !== null
                && $branch->location_status === 'imported_address',
        ) && $this->members()->doesntExist();
    }

    public function scopeUnclaimedImports(Builder $query): Builder
    {
        return $query->whereHas('locations')
            ->whereDoesntHave('locations', fn (Builder $branches) => $branches->where(fn (Builder $branch) => $branch
                ->whereNull('source_id')->orWhereNull('external_key')->orWhere('location_status', '!=', 'imported_address')))
            ->whereDoesntHave('members');
    }

    public function openLocations(): HasMany
    {
        return $this->locations()->open();
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'business_memberships')->withPivot('role')->withTimestamps();
    }

    public function scopeManagedBy(Builder $query, int $user, array $roles = ['owner', 'manager', 'editor']): Builder
    {
        return $query->where('businesses.status', '!=', 'merged')->whereHas('members', fn (Builder $members) => $members->whereKey($user)->whereIn('business_memberships.role', $roles));
    }
}
