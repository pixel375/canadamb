<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MemberProfileRelease
{
    public const PATHS = [
        'review-profile-migrations/2026_12_06_000036_create_member_profile_preferences' => 'a36f9fc2a613b2cc22c6c8f8bf68f4c040562ed3',
        'review-avatar-migrations/2026_12_06_000037_create_member_avatars' => '92f053d45b531e8bc3fd741043641caea9327d0b',
    ];

    public static function approved(): bool
    {
        return is_file(base_path('deploy/required-member-profile-activation'))
            && ! is_link(base_path('deploy/required-member-profile-activation'))
            && file_get_contents(base_path('deploy/required-member-profile-activation')) === "member-profiles-avatars-v1\n";
    }

    public static function markerPresent(): bool
    {
        $path = storage_path('app/private/member-profiles-avatars-v1');

        return self::approved() && ! is_link(dirname($path)) && ! is_link($path) && is_file($path)
            && file_get_contents($path) === "member-profiles-avatars-v1\n";
    }

    public static function names(): array
    {
        return array_map('basename', array_keys(self::PATHS));
    }

    // Called by the staged guard. No dependency on the staged guard itself.
    public static function blockers(): array
    {
        if (! self::approved()) {
            return [];
        }
        foreach (self::PATHS as $path => $blob) {
            $file = database_path($path.'.php');
            $bytes = is_file($file) && ! is_link($file) ? file_get_contents($file) : false;
            if ($bytes === false || ! hash_equals($blob, sha1('blob '.strlen($bytes)."\0".$bytes))) {
                return ['Reviewed member migration bytes differ.'];
            }
        }
        $review = ProfessionalProfileReadiness::inspect();
        $rows = array_intersect_key($review['migrations'], array_flip(self::names()));
        $recorded = array_filter($rows, fn ($row) => $row['recorded']);
        if (count($rows) !== 2 || collect($rows)->contains(fn ($row) => $row['drift'])
            || (count($recorded) !== 0 && count($recorded) !== 2)
            || collect($recorded)->contains(fn ($row) => ! $row['schema_ready'])
            || ((self::markerPresent() || config('network.member_profiles') || config('network.member_avatars')) && count($recorded) !== 2)) {
            return ['Member profile activation schema incomplete or inconsistent.'];
        }

        return [];
    }

    public static function applyReviewed(): void
    {
        if (! self::approved() || self::blockers() !== []) {
            throw new RuntimeException('Member profile activation scope or schema differs.');
        }
        PrelaunchFeatureRelease::checkedPlan(PrelaunchFeatureRelease::MANIFEST, complete: true);
        $table = config('database.migrations.table', 'migrations');
        $before = DB::table($table)->orderBy('id')->get(['id', 'migration', 'batch'])->map(fn ($row) => (array) $row)->all();
        $names = self::names();
        if (array_intersect(array_column($before, 'migration'), $names) === []) {
            $paths = array_map(fn ($path) => 'database/'.$path.'.php', array_keys(self::PATHS));
            if (Artisan::call('migrate', ['--path' => $paths, '--force' => true]) !== 0) {
                throw new RuntimeException('Member migration failed; retain maintenance.');
            }
            $after = DB::table($table)->orderBy('id')->get(['id', 'migration', 'batch'])->map(fn ($row) => (array) $row)->all();
            if (array_slice($after, 0, count($before)) !== $before || array_column(array_slice($after, count($before)), 'migration') !== $names) {
                throw new RuntimeException('Unexpected member migration history; retain maintenance.');
            }
        }
        if (self::blockers() !== [] || ! collect(ProfessionalProfileReadiness::inspect()['migrations'])->only($names)->every(fn ($row) => $row['schema_ready'])) {
            throw new RuntimeException('Member schema incomplete; retain maintenance.');
        }
        PrelaunchFeatureRelease::checkedPlan(PrelaunchFeatureRelease::MANIFEST, complete: true);
    }

    public static function enableReviewed(): void
    {
        PrelaunchFeatureRelease::requireProductionMaintenance();
        if (! self::approved() || self::blockers() !== [] || ! collect(ProfessionalProfileReadiness::inspect()['migrations'])->only(self::names())->every(fn ($row) => $row['schema_ready'])) {
            throw new RuntimeException('Member schema not ready.');
        }
        $path = storage_path('app/private/member-profiles-avatars-v1');
        if (! is_dir(dirname($path)) || is_link(dirname($path)) || is_link($path) || (file_exists($path) && ! self::markerPresent())) {
            throw new RuntimeException('Member activation marker unsafe.');
        }
        if (self::markerPresent()) {
            return;
        }
        $temporary = tempnam(dirname($path), '.member-profiles-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot persist member activation.');
        }
        try {
            if (! chmod($temporary, 0600) || file_put_contents($temporary, "member-profiles-avatars-v1\n") === false || ! rename($temporary, $path)) {
                throw new RuntimeException('Cannot persist member activation.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
