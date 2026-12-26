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

    public const PROPERTY_FOUNDATION = 'property-foundation';

    public const PROPERTY_PREVIEW = 'property-preview';

    private const MEMBER = 'member';

    private static function batch(string $batch): array
    {
        return match ($batch) {
            self::MEMBER => [self::PATHS, 'required-member-profile-activation', 'member-profiles-avatars-v1'],
            self::VERIFICATION => [[
                'review-agent-migrations/2026_12_05_000034_create_real_estate_agent_profiles' => '0fc8d20bfb3f5d891aed69a937e192aa049b1717',
                'review-business-migrations/2026_12_06_000035_create_business_verifications' => 'd4f613798229b066e4a24763e349705dcc545d71',
            ], 'required-professional-verification-activation', 'professional-verification-v1'],
            self::PROPERTY_FOUNDATION => [[
                'review-portfolio-migrations/2026_12_06_000038_create_agent_property_links' => 'f98b4de20070d3d2c5b9803e704fd5a05b778391',
                'review-publication-migrations/2026_12_06_000039_create_property_automatic_publications' => 'c50bf67f93c9f093e24765d44c84fd495db39189',
                'review-publication-migrations/2026_12_06_000040_create_property_publication_history' => 'f8e6740f6fc4a6948c77e5b4c98ac5200b3125a0',
            ], 'required-property-foundation-activation', 'property-foundation-v1'],
            self::PROPERTY_PREVIEW => [[
                'review-property-report-migrations/2026_12_06_000041_extend_content_report_generations' => '6b54f66ce785d98e15009cb8923c43f9f4b6b9ca',
            ], 'required-private-property-preview', 'private-property-preview-v1'],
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
            self::approved(self::PROPERTY_FOUNDATION) ? self::names(self::PROPERTY_FOUNDATION) : [],
            self::approved(self::PROPERTY_PREVIEW) ? self::names(self::PROPERTY_PREVIEW) : [],
        );
    }

    // Called by the staged guard. No dependency on the staged guard itself.
    public static function blockers(): array
    {
        $review = null;
        $blockers = [];
        foreach ([self::MEMBER, self::VERIFICATION, self::PROPERTY_FOUNDATION, self::PROPERTY_PREVIEW] as $batch) {
            if (self::approved($batch)) {
                $review ??= ProfessionalProfileReadiness::inspect();
                array_push($blockers, ...self::batchBlockers($batch, $review));
            }
        }

        return $blockers;
    }

    private static function batchBlockers(string $batch, array $review): array
    {
        [$paths] = self::batch($batch);
        foreach ($paths as $path => $blob) {
            $file = database_path($path.'.php');
            $bytes = is_file($file) && ! is_link($file) ? file_get_contents($file) : false;
            if ($bytes === false || ! hash_equals($blob, sha1('blob '.strlen($bytes)."\0".$bytes))) {
                return ['Reviewed professional migration bytes differ.'];
            }
        }
        $rows = array_intersect_key($review['migrations'], array_flip(self::names($batch)));
        $recorded = array_filter($rows, fn ($row) => $row['recorded']);
        $expected = count($paths);
        if (count($rows) !== $expected || collect($rows)->contains(fn ($row) => $row['drift'])
            || (count($recorded) !== 0 && count($recorded) !== $expected)
            || collect($recorded)->contains(fn ($row) => ! $row['schema_ready'])
            || ((self::markerPresent($batch) || collect($rows)->contains(fn ($row) => $row['configured'])) && count($recorded) !== $expected)) {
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
        if ($batch === self::PROPERTY_FOUNDATION) {
            $review = ProfessionalProfileReadiness::inspect();
            $agent = $review['flags']['agent_profiles'];
            if (! self::markerPresent(self::VERIFICATION) || ! $agent['configured'] || ! $agent['dependencies_ready']
                || ! $review['prerequisites']['property_snapshots'] || ! $review['prerequisites']['authority_audit_and_policy']) {
                throw new RuntimeException('The active verification batch and existing property/audit schema must be ready.');
            }
        }
        if ($batch === self::PROPERTY_PREVIEW) {
            PrelaunchFeatureRelease::requireProductionMaintenance();
            $report = ProfessionalProfileReadiness::inspect();
            if (! self::markerPresent(self::PROPERTY_FOUNDATION) || ! $report['flags']['agent_portfolios']['configured']
                || ! $report['flags']['agent_portfolios']['dependencies_ready'] || ! $report['flags']['property_publication_lifecycle']['configured']
                || ! $report['flags']['property_publication_lifecycle']['dependencies_ready']
                || ! in_array($report['report_index_transition']['state'], ['Legacy schema intact', 'Generation schema recorded'], true)
                || config('network.real_estate_public_listings') || config('network.property_saves')) {
                throw new RuntimeException('Private property preview prerequisites or report index state differ.');
            }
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
        // Repeat the complete plan after this batch has changed migration state.
        if ($existing === []) {
            PrelaunchFeatureRelease::checkedPlan(PrelaunchFeatureRelease::MANIFEST, complete: true);
        }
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
