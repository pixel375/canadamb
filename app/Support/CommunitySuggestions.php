<?php

namespace App\Support;

use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CommunitySuggestions
{
    public static function name(mixed $value): string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 150
            || preg_match('/[\p{C}]/u', $value)) {
            throw ValidationException::withMessages(['custom_community' => 'Enter a valid Manitoba city, town or community name.']);
        }
        $name = Str::squish($value);
        if ($name === '' || ! preg_match("/^(?=.*\\p{L})[\\p{L}\\p{M}\\p{N} .’'\\-]+$/uD", $name)) {
            throw ValidationException::withMessages(['custom_community' => 'Enter a valid Manitoba city, town or community name.']);
        }

        return $name;
    }

    public static function key(string $name): string
    {
        return hash('sha256', Str::lower(Str::squish($name)));
    }

    public static function matches(string $name): Collection
    {
        $key = self::key($name);

        // Match exact normalized names, not substring or accent-folded
        // database collation. Never silently select one of two places.
        return Location::selectable()->orderBy('id')->get(['id', 'name'])
            ->filter(fn (Location $location) => self::key($location->name) === $key)->values();
    }

    // Internal preparation only. No HTTP routes or production activation
    // until the additive schema and pending signup/publication flow are reviewed.
    public static function submit(User $member, mixed $value): array
    {
        $name = self::name($value);
        $key = self::key($name);

        return DB::transaction(function () use ($member, $name, $key) {
            $locked = User::lockForUpdate()->findOrFail($member->id);
            abort_unless($locked->hasVerifiedEmail() && ! AccountRestrictions::blocked($locked->id, true), 403);
            Location::where('slug', 'manitoba')->lockForUpdate()->firstOrFail();
            $matches = self::matches($name);
            if ($matches->count() > 1) {
                throw ValidationException::withMessages(['custom_community' => 'More than one community has this name. Select the correct community from the list.']);
            }
            if ($matches->count() === 1) {
                return ['location_id' => $matches->first()->id, 'suggestion_id' => null];
            }
            $suggestion = DB::table('community_suggestions')->where('name_key', $key)->lockForUpdate()->first();
            if ($suggestion && $suggestion->status !== 'pending') {
                throw ValidationException::withMessages(['custom_community' => 'This community name has already been reviewed. Choose an available community or contact support.']);
            }
            if ($suggestion && DB::table('community_suggestion_members')->where('suggestion_id', $suggestion->id)->where('user_id', $locked->id)->exists()) {
                return ['location_id' => null, 'suggestion_id' => $suggestion->id];
            }
            if (DB::table('community_suggestion_members')->where('user_id', $locked->id)->count() >= 5) {
                throw ValidationException::withMessages(['custom_community' => 'You have reached the community request limit. Contact support if necessary.']);
            }
            $id = $suggestion?->id ?? DB::table('community_suggestions')->insertGetId([
                'name' => $name, 'name_key' => $key, 'status' => 'pending', 'created_at' => now(),
            ]);
            DB::table('community_suggestion_members')->insert(['suggestion_id' => $id, 'user_id' => $locked->id, 'created_at' => now()]);

            return ['location_id' => null, 'suggestion_id' => $id];
        });
    }

    public static function ranked()
    {
        return DB::table('community_suggestions as suggestion')
            ->join('community_suggestion_members as request', 'request.suggestion_id', '=', 'suggestion.id')
            ->join('users as member', 'member.id', '=', 'request.user_id')
            ->where('suggestion.status', 'pending')->whereNotNull('member.email_verified_at')
            ->when(\Illuminate\Support\Facades\Schema::hasTable('account_restrictions'), fn ($query) => $query->whereNotExists(fn ($blocked) => $blocked
                ->selectRaw('1')->from('account_restrictions')->whereColumn('account_restrictions.user_id', 'member.id')->whereIn('account_restrictions.status', ['suspended', 'banned'])))
            ->groupBy('suggestion.id', 'suggestion.name', 'suggestion.created_at')
            ->select('suggestion.id', 'suggestion.name', 'suggestion.created_at')->selectRaw('COUNT(*) as request_count')
            ->orderByDesc('request_count')->orderBy('suggestion.created_at')->orderBy('suggestion.id');
    }
}
