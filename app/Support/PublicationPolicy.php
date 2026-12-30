<?php

namespace App\Support;

use App\Models\Site;
use App\Models\User;

final class PublicationPolicy
{
    public const TYPES = [
        'listings' => 'Marketplace listings',
        'discussions' => 'Discussions',
        'replies' => 'Comments and replies',
        'events' => 'Calendar events',
        'businesses' => 'Business profiles',
        'business_media' => 'Business photos',
        'business_branches' => 'Business branches',
        'business_updates' => 'Business updates',
        'jobs' => 'Jobs',
        'properties' => 'Real Estate',
        'member_profiles' => 'Member biographies',
        'member_avatars' => 'Member photos',
    ];

    // A null action is unavailable. "inherit" preserves the policy linkage of earlier releases.
    public const DEFAULTS = [
        'listings' => ['manual', 'manual', 'inherit'],
        'discussions' => ['manual', 'manual', null],
        'replies' => ['manual', 'inherit', null],
        'events' => ['manual', 'manual', null],
        'businesses' => ['manual', 'verified', null],
        'business_media' => ['manual', 'manual', null],
        'business_branches' => ['manual', 'manual', 'manual'],
        'business_updates' => ['verified', 'inherit', null],
        'jobs' => ['verified', 'inherit', 'inherit'],
        'properties' => ['verified', 'inherit', 'inherit'],
        'member_profiles' => ['verified', 'verified', null],
        'member_avatars' => ['verified', 'verified', null],
    ];

    public const ACTIONS = ['create' => 'New', 'edit' => 'Edits', 'renew' => 'Renewals'];

    public const MODES = ['manual' => 'Manual approval', 'established' => 'Verified members (7+ days)', 'verified' => 'Email-verified members'];

    public static function key(string $type, string $action): string
    {
        return $action === 'create' ? $type : $type.'_'.$action;
    }

    public static function fields(bool $local = false): array
    {
        $fields = [];
        foreach (self::DEFAULTS as $type => $defaults) {
            if ($local && in_array($type, ['member_profiles', 'member_avatars'], true)) {
                continue;
            }
            foreach (array_keys(self::ACTIONS) as $index => $action) {
                if ($defaults[$index] !== null) {
                    $fields[self::key($type, $action)] = self::TYPES[$type].' · '.self::ACTIONS[$action];
                }
            }
        }

        return $fields;
    }

    public static function selection(array $settings, string $type, string $action): string
    {
        $index = array_search($action, array_keys(self::ACTIONS), true);
        $default = $index === false ? 'manual' : (self::DEFAULTS[$type][$index] ?? 'manual');
        $mode = $settings['publication_policy'][self::key($type, $action)] ?? $default;

        return is_string($mode) && (isset(self::MODES[$mode]) || ($action !== 'create' && $mode === 'inherit')) ? $mode : 'manual';
    }

    public static function mode(array $settings, string $type, string $action = 'create'): string
    {
        $mode = self::selection($settings, $type, $action);

        return $mode === 'inherit' ? self::selection($settings, $type, 'create') : $mode;
    }

    public static function eligible(string $mode, User $user): bool
    {
        return $user->hasVerifiedEmail() && ! AccountRestrictions::blocked($user->id)
            && ($mode === 'verified' || ($mode === 'established' && $user->created_at?->lte(now()->subDays(7))));
    }

    public static function localManual(?Site $site, string $type, string $action): bool
    {
        $overrides = $site?->overrides['manual_publication'] ?? [];

        return ($overrides[self::key($type, $action)] ?? $overrides[$type] ?? false) === true;
    }

    public static function allows(string $type, User $user, ?int $locationId, string $action = 'create'): bool
    {
        return self::allowsForLocations($type, $user, $locationId === null ? [] : [$locationId], $action);
    }

    public static function allowsForLocations(string $type, User $user, array $locationIds, string $action): bool
    {
        if (! isset(self::TYPES[$type]) || ! self::eligible(self::mode(app(NetworkSettings::class)->published(), $type, $action), $user)) {
            return false;
        }

        // Use the content locations regardless of the submitting portal.
        return $locationIds === [] || ! Site::whereIn('location_id', $locationIds)->get(['overrides'])
            ->contains(fn (Site $site) => self::localManual($site, $type, $action));
    }
}
