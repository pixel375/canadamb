<?php

namespace App\Support;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\Site;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class BusinessOwnership
{
    public static function claimBranches(Business $business, Site $site): Collection
    {
        return $business->openLocations()->with('location')
            ->when($site->location_id, fn ($query, $location) => $query->where('location_id', $location))
            ->orderBy('id')->get();
    }

    public static function snapshot(Collection $branches): array
    {
        return $branches->sortBy('id')->values()->map(fn (BusinessLocation $branch) => [
            'id' => (int) $branch->id, 'location_id' => (int) $branch->location_id, 'address' => $branch->address,
        ])->all();
    }

    public static function scope(object $claim): array
    {
        return json_decode($claim->branch_scope ?? '[]', true, flags: JSON_THROW_ON_ERROR);
    }

    // The caller holds the business and claim locks. Keep membership at business
    // level by granting only a profile that contains exactly the approved branches.
    public static function award(Business $business, object $claim, int $reviewer): Business
    {
        $scope = self::scope($claim);
        $ids = array_column($scope, 'id');
        $branches = $business->locations()->orderBy('id')->lockForUpdate()->get();
        $selected = $branches->whereIn('id', $ids)->filter(fn (BusinessLocation $branch) => $branch->isOpen());
        if ($scope === [] || self::snapshot($selected) !== $scope || $business->members()->exists()) {
            throw ValidationException::withMessages(['decision' => 'These locations have changed or already belong to an owner.']);
        }

        $award = $business;
        if ($selected->count() < $branches->count()) {
            $award = Business::create($business->only(['name', 'category', 'description', ...BusinessLocation::DETAIL_FIELDS]) + [
                'slug' => BusinessDirectory::slug($business->name), 'status' => 'active',
            ]);
            self::move($business, $award, $selected);
            BusinessVerification::moveClaim($award->id, (int) $claim->id);
        }
        BusinessVerification::invalidateOwnership($award->id, (int) $claim->id);
        $award->members()->attach($claim->user_id, ['role' => 'owner']);
        BusinessInquirySettings::reset($award->id);
        BusinessChanges::invalidateContact($award->id);

        $count = 0;
        DB::table('business_claims')->where('business_id', $business->id)->where('id', '!=', $claim->id)->where('status', 'pending')
            ->select('id', 'user_id', 'branch_scope')->chunkById(100, function ($claims) use ($ids, &$count) {
                foreach ($claims as $other) {
                    $requested = array_column(self::scope($other), 'id');
                    if ($requested && ! array_intersect($requested, $ids)) {
                        continue;
                    }
                    DB::table('business_claims')->where('id', $other->id)->update(['status' => 'superseded', 'updated_at' => now()]);
                    OwnerNotifications::record($other->user_id, 'business-claim', $other->id, 'superseded');
                    $count++;
                }
            });
        if ($count) {
            Audit::record('business.claims-superseded', $reviewer, context: ['business' => $business->id, 'count' => $count]);
        }

        return $award;
    }

    public static function consolidate(int $targetId, int $sourceId, int $reviewer, string $targetVersion, string $sourceVersion, string $evidence): void
    {
        DB::transaction(function () use ($targetId, $sourceId, $reviewer, $targetVersion, $sourceVersion, $evidence) {
            $profiles = Business::whereKey([$targetId, $sourceId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $target = $profiles->get($targetId);
            $source = $profiles->get($sourceId);
            abort_unless($target && $source && $targetId !== $sourceId, 404);
            BusinessActors::reviewer($reviewer);
            abort_unless(hash_equals($target->profileVersion(), $targetVersion) && hash_equals($source->profileVersion(), $sourceVersion), 409);
            $branches = $source->locations()->orderBy('id')->lockForUpdate()->get();
            $destination = $target->locations()->orderBy('id')->lockForUpdate()->get();
            if (! in_array($target->status, ['active', 'pending'], true) || ! in_array($source->status, ['active', 'pending'], true)
                || $source->status === 'active' && $target->status !== 'active'
                || $branches->isEmpty() || $destination->isEmpty() || $branches->contains(fn (BusinessLocation $branch) => ! $branch->source_id || ! $branch->external_key)) {
                throw ValidationException::withMessages(['source' => 'Select an imported profile and a compatible destination profile.']);
            }

            $owners = $source->members()->pluck('business_memberships.role', 'users.id')->all();
            if ($owners && $owners != $target->members()->pluck('business_memberships.role', 'users.id')->all()) {
                throw ValidationException::withMessages(['source' => 'These profiles have different owners or management access.']);
            }
            $profiles = [$targetId, $sourceId];
            if (DB::table('business_claims')->whereIn('business_id', $profiles)->where('status', 'pending')->exists()
                || Schema::hasTable('business_disputes') && DB::table('business_disputes')->whereIn('business_id', $profiles)->whereIn('status', ['pending', 'escalated'])->exists()
                || Schema::hasTable('business_access_requests') && DB::table('business_access_requests')->whereIn('business_id', $profiles)
                    ->whereIn('status', ['pending', 'accepted'])->where('expires_at', '>', now())->exists()
                || Schema::hasTable('business_change_requests') && DB::table('business_change_requests')->whereIn('business_id', $profiles)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['source' => 'Resolve pending ownership and branch requests first.']);
            }
            $addresses = $destination->mapWithKeys(fn (BusinessLocation $branch) => [self::premisesKey($branch) => true]);
            foreach ($branches as $branch) {
                $key = self::premisesKey($branch);
                if ($addresses->has($key) || BusinessDirectory::branchAtAddress($target->name, $branch->address, $branch->location_id, $branch->id)) {
                    throw ValidationException::withMessages(['source' => 'These profiles contain the same address. Resolve the duplicate premises before consolidating.']);
                }
                $addresses->put($key, true);
            }

            self::move($source, $target, $branches);
            Business::where('consolidated_into_id', $sourceId)->update(['consolidated_into_id' => $targetId]);
            $source->forceFill(['status' => 'merged', 'consolidated_into_id' => $targetId])->save();
            Audit::record('business.profiles-consolidated', $reviewer, context: [
                'source' => $sourceId, 'business' => $targetId, 'branch_ids' => $branches->modelKeys(), 'evidence' => $evidence,
            ]);
        }, attempts: 3);
    }

    private static function premisesKey(BusinessLocation $branch): string
    {
        return $branch->location_id.':'.BusinessDirectory::addressKey('', $branch->address);
    }

    private static function move(Business $source, Business $target, Collection $branches): void
    {
        foreach ($branches as $branch) {
            $details = [];
            foreach ($source->only(BusinessLocation::DETAIL_FIELDS) as $field => $value) {
                if ($branch->$field === null && $value !== $target->$field) {
                    $details[$field] = $value;
                }
            }
            $branch->update(['business_id' => $target->id] + $details);
            ProfilePublicationReviews::discard('branch', $branch->id);
        }
        $source->touch();
        $target->touch();
    }
}
