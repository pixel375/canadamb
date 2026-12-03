<?php

namespace App\Support;

use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CustomCommunities
{
    public static function lookup(mixed $value): ?Location
    {
        $name = CommunitySuggestions::name($value);
        $key = CommunitySuggestions::key($name);
        $matches = Location::usable()->orderBy('id')->get()->filter(fn (Location $place) => CommunitySuggestions::key($place->name) === $key)->values();
        if ($matches->count() > 1) {
            throw ValidationException::withMessages(['custom_community' => 'More than one community has this name. Select the correct entry.']);
        }

        return $matches->first();
    }

    public static function useName(?User $member, mixed $value): Location
    {
        $name = CommunitySuggestions::name($value);
        $key = CommunitySuggestions::key($name);

        return DB::transaction(function () use ($member, $name, $key) {
            $actor = $member ? User::lockForUpdate()->findOrFail($member->id) : null;
            abort_if($actor && AccountRestrictions::blocked($actor->id, true), 403);
            $province = Location::where('slug', 'manitoba')->lockForUpdate()->firstOrFail();
            $place = self::lookup($name);
            if ($place && $place->selectable) {
                return $place;
            }
            // Do not invent another Manitoba entry for the province itself.
            if (CommunitySuggestions::key($province->name) === $key) {
                throw ValidationException::withMessages(['custom_community' => 'Enter a city, town or community rather than the province.']);
            }
            $suggestion = DB::table('community_suggestions')->where('name_key', $key)->lockForUpdate()->first();
            if (! $place && $suggestion?->status === 'approved' && $suggestion->location_id) {
                $linked = Location::usable()->find($suggestion->location_id);
                if ($linked) {
                    return $linked;
                }
            }
            if (! $place) {
                // Bound new records, not reuse of existing names. Anonymous preference
                // submissions also have CSRF and route throttling.
                if (DB::table('locations')->where('type', Location::CUSTOM_TYPE)->where('created_at', '>=', now()->subDay())->count() >= 100) {
                    throw ValidationException::withMessages(['custom_community' => 'New community limit reached. Try again later.']);
                }
                if ($actor && DB::table('community_suggestion_members')->where('user_id', $actor->id)->where('created_at', '>=', now()->subDay())->count() >= 10) {
                    throw ValidationException::withMessages(['custom_community' => 'New community limit reached. Try again later.']);
                }
                $place = self::createLocation($province, $name, $key);
            }
            if (! $suggestion) {
                $id = DB::table('community_suggestions')->insertGetId([
                    'name' => $place->name, 'name_key' => $key, 'status' => 'pending', 'location_id' => $place->id, 'created_at' => now(),
                ]);
            } else {
                $id = $suggestion->id;
                // Previously pending or rejected requests are now immediately usable.
                DB::table('community_suggestions')->where('id', $id)->update([
                    'name' => $place->name, 'location_id' => $place->id, 'status' => 'pending',
                ]);
            }
            if ($actor) {
                DB::table('community_suggestion_members')->insertOrIgnore(['suggestion_id' => $id, 'user_id' => $actor->id, 'created_at' => now()]);
            }

            return $place;
        }, attempts: 3);
    }

    private static function createLocation(Location $province, string $name, string $key): Location
    {
        $sourceName = 'CanadaMB member-entered custom communities';
        $source = DB::table('location_sources')->where('name', $sourceName)->first();
        $sourceId = $source?->id ?? DB::table('location_sources')->insertGetId([
            'name' => $sourceName, 'license' => 'User-entered label; not an authoritative geographic record', 'imported_at' => now(),
        ]);
        $display = mb_convert_case(Str::lower($name), MB_CASE_TITLE, 'UTF-8');

        return Location::create([
            'source_id' => $sourceId, 'source_key' => 'custom-community-'.$key,
            'parent_id' => $province->id, 'name' => $display, 'slug' => 'custom-'.$key,
            'type' => Location::CUSTOM_TYPE, 'province' => 'MB', 'selectable' => false,
        ]);
    }

    public static function promote(User $reviewer, int $id): void
    {
        DB::transaction(function () use ($reviewer, $id) {
            $actor = User::lockForUpdate()->findOrFail($reviewer->id);
            abort_unless($actor->hasVerifiedEmail() && in_array($actor->role, ['super_admin', 'network_admin'], true) && ! AccountRestrictions::blocked($actor->id, true), 403);
            $province = Location::where('slug', 'manitoba')->lockForUpdate()->firstOrFail();
            $suggestion = DB::table('community_suggestions')->where('id', $id)->lockForUpdate()->first();
            abort_unless($suggestion, 404);
            abort_unless($suggestion->status === 'pending', 409);
            $place = $suggestion->location_id ? Location::usable()->findOrFail($suggestion->location_id) : self::lookup($suggestion->name);
            $place ??= self::createLocation($province, CommunitySuggestions::name($suggestion->name), $suggestion->name_key);
            $place->forceFill(['selectable' => true])->save();
            DB::table('community_suggestions')->where('id', $id)->update([
                'status' => 'approved', 'location_id' => $place->id, 'reviewer_id' => $actor->id, 'reviewed_at' => now(),
            ]);
            Audit::record('community-suggestion.promoted', $actor->id, context: ['suggestion_id' => $id, 'location_id' => $place->id]);
        }, attempts: 3);
    }

    public static function ranked()
    {
        return DB::table('community_suggestions as suggestion')
            ->leftJoin('community_suggestion_members as request', 'request.suggestion_id', '=', 'suggestion.id')
            ->where('suggestion.status', 'pending')
            ->groupBy('suggestion.id', 'suggestion.name', 'suggestion.created_at')
            ->select('suggestion.id', 'suggestion.name', 'suggestion.created_at')
            ->selectRaw('COUNT(DISTINCT request.user_id) as request_count')
            ->orderByDesc('request_count')->orderBy('suggestion.created_at')->orderBy('suggestion.id');
    }
}
