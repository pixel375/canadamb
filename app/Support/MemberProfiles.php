<?php

namespace App\Support;

use App\Models\Site;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MemberProfiles
{
    private const DEFAULTS = [
        'biography' => null, 'hide_all' => false, 'marketplace' => true,
        'discussions' => true, 'businesses' => true, 'active_properties' => true, 'sold_properties' => true,
        'revision' => 0,
    ];

    public static function enabled(): bool
    {
        if (! config('network.member_profiles')) {
            return false;
        }
        abort_unless(Schema::hasTable('member_profile_preferences'), 503);

        return true;
    }

    // Honor stored hide choices even if new profile editing is switched off.
    public static function preferences(int $member, bool $lock = false): array
    {
        if (! Schema::hasTable('member_profile_preferences')) {
            return self::DEFAULTS;
        }
        $query = DB::table('member_profile_preferences')->where('user_id', $member);
        $row = $lock ? $query->lockForUpdate()->first() : $query->first();
        if (! $row) {
            return self::DEFAULTS;
        }
        $values = array_intersect_key((array) $row, self::DEFAULTS);
        foreach (self::DEFAULTS as $key => $default) {
            if (is_bool($default)) {
                $values[$key] = (bool) $values[$key];
            }
        }
        $values['revision'] = (int) $values['revision'];

        return array_replace(self::DEFAULTS, $values);
    }

    public static function version(array $preferences): string
    {
        return hash('sha256', json_encode($preferences, JSON_THROW_ON_ERROR));
    }

    public static function shows(array $preferences, string $category): bool
    {
        return ! $preferences['hide_all'] && ($preferences[$category] ?? false) === true;
    }

    public static function update(User $member, Request $request): bool
    {
        abort_unless(self::enabled(), 404);
        $data = $request->validate(['profile_version' => 'required|string|size:64',
            'biography' => 'nullable|string|max:500',
            'hide_all' => 'sometimes|boolean', 'marketplace' => 'sometimes|boolean', 'discussions' => 'sometimes|boolean',
            'businesses' => 'sometimes|boolean', 'active_properties' => 'sometimes|boolean', 'sold_properties' => 'sometimes|boolean']);

        return DB::transaction(function () use ($member, $data) {
            User::lockForUpdate()->findOrFail($member->id);
            $previous = self::preferences($member->id, true);
            abort_unless(hash_equals(self::version($previous), $data['profile_version']), 409);
            $values = ['biography' => $data['biography'] ?? null, 'revision' => $previous['revision'] + 1, 'updated_at' => now()];
            foreach (self::DEFAULTS as $key => $default) {
                if (is_bool($default)) {
                    $values[$key] = (bool) ($data[$key] ?? false);
                }
            }
            // Restricted/unverified members may still hide activity, but may not
            // create new public biography content or broaden visibility.
            if (! BusinessActors::eligible($member->id)) {
                $values['biography'] = $previous['biography'];
                foreach (self::DEFAULTS as $key => $default) {
                    if (is_bool($default)) {
                        $values[$key] = $key === 'hide_all' ? $previous[$key] || $values[$key] : $previous[$key] && $values[$key];
                    }
                }
            }
            $queued = false;
            if ($values['biography'] !== $previous['biography']) {
                $action = blank($previous['biography']) ? 'create' : 'edit';
                if (filled($values['biography']) && ! PublicationPolicy::allows('member_profiles', $member, null, $action)) {
                    ProfilePublicationReviews::queue('biography', $member->id, $member->id,
                        ProfilePublicationReviews::biographyVersion($previous['biography']), ['biography' => $values['biography']]);
                    $values['biography'] = $previous['biography'];
                    $queued = true;
                } else {
                    ProfilePublicationReviews::discard('biography', $member->id);
                }
            } elseif (blank($values['biography']) && blank($data['biography'] ?? null)) {
                ProfilePublicationReviews::discard('biography', $member->id);
            }
            DB::table('member_profile_preferences')->updateOrInsert(['user_id' => $member->id], $values);
            Audit::record('user.public-profile-updated', $member->id);

            return $queued;
        }, attempts: 3);
    }

    public static function businesses(BusinessDirectory $directory, Site $site, int $member)
    {
        if (! Schema::hasColumns('business_verifications', ['confirmed_at', 'invalidated_at'])) {
            return null;
        }

        return $directory->visible($site)->whereHas('members', fn ($query) => $query->whereKey($member)->where('business_memberships.role', 'owner'))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('business_verifications')
                ->whereColumn('business_verifications.business_id', 'businesses.id')->where('business_verifications.user_id', $member)
                ->whereNotNull('confirmed_at')->whereNull('invalidated_at')->tap(fn ($query) => ModerationAccess::recordedReviewer($query, 'business_verifications.reviewer_id', 'business_verifications.user_id', 'business-verification', 'business_verifications.id')))
            ->orderBy('name')->orderBy('id')->paginate(12, pageName: 'business_page')->appends(LocationScope::detailParams());
    }
}
