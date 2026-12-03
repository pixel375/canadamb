<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;

final class OtherRuralRelease
{
    public const MANIFEST = '921a6b650ce51ad59c3af995c4c66f2fa155adc997cf84b1febc154101bbadd3';

    public const MARKER = 'other-rural-v1';

    public static function markerPath(): string
    {
        return storage_path('app/private/'.self::MARKER);
    }

    public static function markerPresent(): bool
    {
        $path = self::markerPath();

        return ! is_link(dirname($path)) && ! is_link($path) && is_file($path)
            && file_get_contents($path) === self::MANIFEST.PHP_EOL;
    }

    public static function checkedPlan(string $manifest, bool $complete = false): array
    {
        $plan = PrelaunchFeatureRelease::checkedPlan(PrelaunchFeatureRelease::MANIFEST, complete: true);
        $review = $plan['other_rural_review'];
        if (! hash_equals(self::MANIFEST, $manifest) || ! hash_equals(self::MANIFEST, $review['manifest_sha256'])
            || $review['blockers'] !== [] || ! SignupLocations::enabled()
            || ($complete && ! $review['schema_ready'])) {
            throw new RuntimeException('Other/Rural manifest, schema or signup dependency differs; no further changes authorized.');
        }

        return $review;
    }

    // Guarded console command or isolated database rehearsal only.
    public static function migrateReviewed(string $manifest): void
    {
        $review = self::checkedPlan($manifest);
        foreach ($review['migrations'] as $name => $row) {
            if (! $row['recorded'] && Artisan::call('migrate', ['--path' => ['database/review-migrations/'.$name.'.php'], '--force' => true]) !== 0) {
                throw new RuntimeException('Other/Rural migration failed; retain maintenance for reconciliation.');
            }
            self::checkedPlan($manifest);
        }
        self::checkedPlan($manifest, complete: true);
    }

    public static function enableReviewed(string $manifest): void
    {
        PrelaunchFeatureRelease::requireProductionMaintenance();
        self::checkedPlan($manifest, complete: true);
        $path = self::markerPath();
        if (! is_dir(dirname($path)) || is_link(dirname($path)) || is_link($path)
            || (file_exists($path) && ! self::markerPresent())) {
            throw new RuntimeException('Other/Rural activation marker is unsafe or differs.');
        }
        if (self::markerPresent()) {
            return;
        }
        $temporary = tempnam(dirname($path), '.other-rural-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create private Other/Rural receipt.');
        }
        try {
            if (! chmod($temporary, 0600) || file_put_contents($temporary, self::MANIFEST.PHP_EOL) === false
                || ! rename($temporary, $path)) {
                throw new RuntimeException('Could not persist private Other/Rural activation receipt.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
