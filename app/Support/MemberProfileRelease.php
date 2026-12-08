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

    public const VERIFICATION = 'verification';

    private const MEMBER = 'member';

    private static function batch(string $batch): array
    {
        return match ($batch) {
            self::MEMBER => [self::PATHS, 'required-member-profile-activation', 'member-profiles-avatars-v1'],
            self::VERIFICATION => [[
                'review-agent-migrations/2026_12_05_000034_create_real_estate_agent_profiles' => '0fc8d20bfb3f5d891aed69a937e192aa049b1717',
                'review-business-migrations/2026_12_06_000035_create_business_verifications' => 'd4f613798229b066e4a24763e349705dcc545d71',
            ], 'required-professional-verification-activation', 'professional-verification-v1'],
            default => throw new RuntimeException('Unknown professional activation batch.'),
        };
    }

    public static function approved(string $batch = self::MEMBER): bool
    {
        [, $request, $marker] = self::batch($batch);
        $path = base_path('deploy/'.$request);

        return is_file($path) && ! is_link($path) && file_get_contents($path) === $marker."\n";
    }

    public static function markerPresent(string $batch = self::MEMBER): bool
    {
        [, , $marker] = self::batch($batch);
        $path = storage_path('app/private/'.$marker);

        return self::approved($batch) && ! is_link(dirname($path)) && ! is_link($path) && is_file($path)
            && file_get_contents($path) === $marker."\n";
    }

    public static function names(string $batch = self::MEMBER): array
    {
        [$paths] = self::batch($batch);

        return array_map('basename', array_keys($paths));
    }

    public static function recognizedNames(): array
    {
        return array_merge(
            self::approved() ? self::names() : [],
            self::approved(self::VERIFICATION) ? self::names(self::VERIFICATION) : [],
        );
    }

    // Called by the staged guard. No dependency on the staged guard itself.
    public static function blockers(): array
    {
        return array_merge(
            self::approved() ? self::batchBlockers(self::MEMBER) : [],
            self::approved(self::VERIFICATION) ? self::batchBlockers(self::VERIFICATION) : [],
        );
    }

    private static function batchBlockers(string $batch): array
    {
        [$paths] = self::batch($batch);
        foreach ($paths as $path => $blob) {
            $file = database_path($path.'.php');
            $bytes = is_file($file) && ! is_link($file) ? file_get_contents($file) : false;
            if ($bytes === false || ! hash_equals($blob, sha1('blob '.strlen($bytes)."\0".$bytes))) {
                return ['Reviewed professional migration bytes differ.'];
            }
        }
        $review = ProfessionalProfileReadiness::inspect();
        $rows = array_intersect_key($review['migrations'], array_flip(self::names($batch)));
        $recorded = array_filter($rows, fn ($row) => $row['recorded']);
        if (count($rows) !== 2 || collect($rows)->contains(fn ($row) => $row['drift'])
            || (count($recorded) !== 0 && count($recorded) !== 2)
            || collect($recorded)->contains(fn ($row) => ! $row['schema_ready'])
            || ((self::markerPresent($batch) || collect($rows)->contains(fn ($row) => $row['configured'])) && count($recorded) !== 2)) {
            return ['Professional activation schema incomplete or inconsistent.'];
        }

        return [];
    }

    public static function applyReviewed(string $batch = self::MEMBER): void
    {
        if (! self::approved($batch) || self::blockers() !== []) {
            throw new RuntimeException('Professional activation scope or schema differs.');
        }
        if ($batch === self::VERIFICATION && (! self::markerPresent() || ! ProfessionalProfileReadiness::inspect()['prerequisites']['business_claims'])) {
            throw new RuntimeException('Member activation and business claims must already be ready.');
        }
        PrelaunchFeatureRelease::checkedPlan(PrelaunchFeatureRelease::MANIFEST, complete: true);
        $table = config('database.migrations.table', 'migrations');
        $before = DB::table($table)->orderBy('id')->get(['id', 'migration', 'batch'])->map(fn ($row) => (array) $row)->all();
        $names = self::names($batch);
        $existing = array_values(array_intersect(array_column($before, 'migration'), $names));
        if ($existing === []) {
            [$reviewed] = self::batch($batch);
            $paths = array_map(fn ($path) => 'database/'.$path.'.php', array_keys($reviewed));
            if (Artisan::call('migrate', ['--path' => $paths, '--force' => true]) !== 0) {
                throw new RuntimeException('Professional migration failed; retain maintenance.');
            }
            $after = DB::table($table)->orderBy('id')->get(['id', 'migration', 'batch'])->map(fn ($row) => (array) $row)->all();
            if (array_slice($after, 0, count($before)) !== $before || array_column(array_slice($after, count($before)), 'migration') !== $names) {
                throw new RuntimeException('Unexpected professional migration history; retain maintenance.');
            }
        } elseif ($existing !== $names) {
            throw new RuntimeException('Unexpected professional migration history; retain maintenance.');
        }
        if (self::blockers() !== [] || ! collect(ProfessionalProfileReadiness::inspect()['migrations'])->only($names)->every(fn ($row) => $row['schema_ready'])) {
            throw new RuntimeException('Professional schema incomplete; retain maintenance.');
        }
        PrelaunchFeatureRelease::checkedPlan(PrelaunchFeatureRelease::MANIFEST, complete: true);
    }

    public static function enableReviewed(string $batch = self::MEMBER): void
    {
        PrelaunchFeatureRelease::requireProductionMaintenance();
        if (! self::approved($batch) || self::blockers() !== [] || ! collect(ProfessionalProfileReadiness::inspect()['migrations'])->only(self::names($batch))->every(fn ($row) => $row['schema_ready'])) {
            throw new RuntimeException('Professional schema not ready.');
        }
        [, , $marker] = self::batch($batch);
        $path = storage_path('app/private/'.$marker);
        if (! is_dir(dirname($path)) || is_link(dirname($path)) || is_link($path) || (file_exists($path) && ! self::markerPresent($batch))) {
            throw new RuntimeException('Professional activation marker unsafe.');
        }
        if (self::markerPresent($batch)) {
            return;
        }
        $temporary = tempnam(dirname($path), '.member-profiles-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot persist professional activation.');
        }
        try {
            if (! chmod($temporary, 0600) || file_put_contents($temporary, $marker."\n") === false || ! rename($temporary, $path)) {
                throw new RuntimeException('Cannot persist professional activation.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
