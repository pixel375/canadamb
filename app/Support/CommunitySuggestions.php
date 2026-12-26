<?php

namespace App\Support;

use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CommunitySuggestions
{
    private const NAME_SCAN_BATCH = 250;

    public static function enabled(): bool
    {
        return (bool) config('network.community_suggestions') && Schema::hasTable('community_suggestions') && Schema::hasTable('community_suggestion_members');
    }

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

    public static function matches(string $name, ?int $limit = null): Collection
    {
        $places = Location::selectable();
        $ids = self::matchingIds(clone $places, self::key($name), $limit);

        return $places->whereKey($ids)->orderBy('id')->get(['id', 'name']);
    }

    /** @return list<int> */
    public static function matchingIds(Builder $places, string $key, ?int $limit = null): array
    {
        // Match normalized names in PHP to preserve Unicode and whitespace
        // behavior across engines. Advance by ID and fetch only ID and name.
        $matches = $places->toBase()->select(['id', 'name'])->lazyById(self::NAME_SCAN_BATCH)
            ->filter(fn ($place) => self::key($place->name) === $key);
        if ($limit !== null) {
            $matches = $matches->take($limit);
        }

        return $matches->pluck('id')->all();
    }

    public static function submit(User $member, mixed $value): array
    {
        return self::intake($member, $value, false);
    }

    // Only called inside creation of a new account. Unverified requests
    // never count toward the administrator ranking until email verification.
    public static function submitRegistration(User $member, mixed $value): array
    {
        abort_unless(SignupLocations::otherRuralEnabled() && ! $member->hasVerifiedEmail(), 403);

        return self::intake($member, $value, true);
    }

    private static function intake(User $member, mixed $value, bool $registration): array
    {
        $name = self::name($value);
        $key = self::key($name);

        return DB::transaction(function () use ($member, $name, $key, $registration) {
            $locked = User::lockForUpdate()->findOrFail($member->id);
            abort_unless(($registration ? ! $locked->hasVerifiedEmail() : $locked->hasVerifiedEmail()) && ! AccountRestrictions::blocked($locked->id, true), 403);
            Location::where('slug', 'manitoba')->lockForUpdate()->firstOrFail();
            $matches = self::matches($name, 2);
            if ($matches->count() > 1) {
                throw ValidationException::withMessages(['custom_community' => 'More than one community has this name. Select the correct community from the list.']);
            }
            if ($matches->count() === 1) {
                return ['location_id' => $matches->first()->id, 'suggestion_id' => null];
            }
            $suggestion = DB::table('community_suggestions')->where('name_key', $key)->lockForUpdate()->first();
            if ($suggestion?->status === 'approved' && Location::selectable()->whereKey($suggestion->location_id)->exists()) {
                if ($registration) {
                    // An administrator-linked alternate spelling/name may differ
                    // from the public label. Require explicit member confirmation.
                    DB::table('community_suggestion_members')->insertOrIgnore([
                        'suggestion_id' => $suggestion->id, 'user_id' => $locked->id, 'created_at' => now(),
                    ]);

                    return ['location_id' => null, 'suggestion_id' => $suggestion->id];
                }

                return ['location_id' => (int) $suggestion->location_id, 'suggestion_id' => null];
            }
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

    public static function review(User $reviewer, int $id, array $data): void
    {
        DB::transaction(function () use ($reviewer, $id, $data) {
            $actor = User::lockForUpdate()->findOrFail($reviewer->id);
            abort_unless($actor->hasVerifiedEmail() && in_array($actor->role, ['super_admin', 'network_admin'], true) && ! AccountRestrictions::blocked($actor->id, true), 403);
            $province = Location::where('slug', 'manitoba')->lockForUpdate()->firstOrFail();
            $suggestion = DB::table('community_suggestions')->where('id', $id)->lockForUpdate()->first();
            abort_unless($suggestion, 404);
            abort_unless($suggestion->status === 'pending', 409);
            // Direct review must have the same verified-member eligibility
            // as the administrator queue, including after member removal.
            abort_unless(self::ranked()->where('suggestion.id', $id)->first(), 404);
            $location = null;
            if ($data['action'] === 'link') {
                $location = Location::selectable()->whereKey($data['location_id'] ?? null)->lockForUpdate()->first();
                if (! $location) {
                    throw ValidationException::withMessages(['location_id' => 'Select an available Manitoba community.']);
                }
            } elseif ($data['action'] === 'add') {
                $name = self::name($suggestion->name);
                $key = self::key($name);
                if (self::matchingIds(Location::where('province', 'MB'), $key, 1) !== []) {
                    throw ValidationException::withMessages(['action' => 'A Manitoba location already uses this name. Review it and link instead.']);
                }
                $source = DB::table('location_sources')->where('name', 'CanadaMB editorial community review')->first();
                $sourceId = $source?->id ?? DB::table('location_sources')->insertGetId([
                    'name' => 'CanadaMB editorial community review', 'license' => 'Independently verified community name; evidence recorded per review', 'imported_at' => now(),
                ]);
                $slug = (rtrim(substr(Str::slug($name), 0, 75), '-') ?: 'community').'-review-'.$id;
                if (Location::where('slug', $slug)->exists()) {
                    throw ValidationException::withMessages(['action' => 'Location identifier conflicts with an existing record. Review before adding.']);
                }
                $location = Location::create(['source_id' => $sourceId, 'source_key' => 'suggestion-'.$id,
                    'parent_id' => $province->id, 'name' => $name, 'slug' => $slug, 'type' => 'rural community',
                    'province' => 'MB', 'selectable' => true]);
            } elseif ($data['action'] !== 'reject') {
                throw ValidationException::withMessages(['action' => 'Choose a review action.']);
            }
            DB::table('community_suggestions')->where('id', $id)->update([
                'status' => $location ? 'approved' : 'rejected', 'location_id' => $location?->id,
                'reviewer_id' => $actor->id, 'reviewed_at' => now(), 'review_note' => $data['review_note'],
            ]);
            Audit::record('community-suggestion.reviewed', $actor->id, null, [
                'suggestion_id' => $id, 'action' => $data['action'], 'location_id' => $location?->id,
            ]);
        });
    }

    public static function ranked()
    {
        return DB::table('community_suggestions as suggestion')
            ->join('community_suggestion_members as request', 'request.suggestion_id', '=', 'suggestion.id')
            ->join('users as member', 'member.id', '=', 'request.user_id')
            ->where('suggestion.status', 'pending')->whereNotNull('member.email_verified_at')
            ->when(Schema::hasTable('account_restrictions'), fn ($query) => $query->whereNotExists(fn ($blocked) => $blocked
                ->selectRaw('1')->from('account_restrictions')->whereColumn('account_restrictions.user_id', 'member.id')->whereIn('account_restrictions.status', ['suspended', 'banned'])))
            ->groupBy('suggestion.id', 'suggestion.name', 'suggestion.created_at')
            ->select('suggestion.id', 'suggestion.name', 'suggestion.created_at')->selectRaw('COUNT(*) as request_count')
            ->orderByDesc('request_count')->orderBy('suggestion.created_at')->orderBy('suggestion.id');
    }
}
