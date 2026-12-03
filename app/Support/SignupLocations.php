<?php

namespace App\Support;

use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SignupLocations
{
    public static function enabled(): bool
    {
        return (bool) config('network.signup_locations') && Schema::hasTable('user_signup_locations');
    }

    public static function otherRuralEnabled(): bool
    {
        return self::enabled() && CommunitySuggestions::enabled() && Schema::hasTable('pending_signup_communities');
    }

    public static function customRegistration(array $input, ?Site $site): bool
    {
        return ($input['location_id'] ?? null) === 'other-rural' && $site?->isNetwork() && self::otherRuralEnabled();
    }

    public static function recordCustomRegistration(User $user, array $input): void
    {
        Validator::make($input, ['location_public' => 'accepted'])->validate();
        $result = CommunitySuggestions::submitRegistration($user, $input['custom_community'] ?? null);
        if ($result['location_id'] !== null) {
            DB::table('user_signup_locations')->insert(['user_id' => $user->id, 'location_id' => $result['location_id'], 'created_at' => now()]);
        } else {
            DB::table('pending_signup_communities')->insert(['user_id' => $user->id, 'suggestion_id' => $result['suggestion_id'], 'created_at' => now()]);
        }
    }

    public static function pending(int $member): ?object
    {
        if (! Schema::hasTable('pending_signup_communities') || ! Schema::hasTable('community_suggestions')) {
            return null;
        }

        return DB::table('pending_signup_communities as pending')
            ->join('community_suggestions as suggestion', 'suggestion.id', '=', 'pending.suggestion_id')
            ->leftJoin('locations as location', 'location.id', '=', 'suggestion.location_id')
            ->where('pending.user_id', $member)
            ->first(['suggestion.name', 'suggestion.status', 'suggestion.location_id', 'location.name as approved_name', 'location.selectable', 'location.province', 'pending.created_at']);
    }

    public static function confirmPending(User $member, int $locationId): void
    {
        abort_unless(self::otherRuralEnabled(), 404);
        DB::transaction(function () use ($member, $locationId) {
            $locked = User::lockForUpdate()->findOrFail($member->id);
            abort_unless($locked->hasVerifiedEmail() && ! AccountRestrictions::blocked($locked->id, true), 403);
            Location::where('slug', 'manitoba')->lockForUpdate()->firstOrFail();
            $pending = self::pending($locked->id);
            abort_unless($pending && ! DB::table('user_signup_locations')->where('user_id', $locked->id)->exists(), 409);
            $location = Location::selectable()->whereKey($locationId)->lockForUpdate()->first();
            if (! $location || ($pending->status !== 'rejected' && ($pending->status !== 'approved' || (int) $pending->location_id !== $locationId))) {
                throw ValidationException::withMessages(['location_id' => 'Choose the reviewed community, or select an available community if your request was rejected.']);
            }
            DB::table('user_signup_locations')->insert(['user_id' => $locked->id, 'location_id' => $locationId, 'created_at' => now()]);
            DB::table('pending_signup_communities')->where('user_id', $locked->id)->delete();
            Audit::record('identity.signup-community-confirmed', $locked->id, context: ['location_id' => $locationId]);
        });
    }

    public static function choices(): Collection
    {
        return Location::selectable()->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }

    public static function forRegistration(array $input, ?Site $site): ?int
    {
        if (! config('network.signup_locations')) {
            return null;
        }
        abort_unless(self::enabled() && $site, 503);
        $data = Validator::make($input, [
            'location_id' => $site->isNetwork() ? 'required|integer|min:1' : 'nullable|integer|min:1',
            'location_public' => 'accepted',
        ])->validate();
        $id = $site->isNetwork() ? (int) $data['location_id'] : (int) $site->location_id;
        if (! $site->isNetwork() && isset($data['location_id']) && (int) $data['location_id'] !== $id) {
            throw ValidationException::withMessages(['location_id' => 'Register on CanadaMB.ca if you live outside this community.']);
        }
        if (! Location::selectable()->whereKey($id)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['location_id' => 'Select an available Manitoba community.']);
        }

        return $id;
    }

    public static function publicName(int $member): ?string
    {
        if (! self::enabled()) {
            return null;
        }

        return DB::table('user_signup_locations')->join('locations', 'locations.id', '=', 'user_signup_locations.location_id')
            ->where('user_signup_locations.user_id', $member)->where('locations.province', 'MB')->where('locations.selectable', true)->value('locations.name');
    }
}
