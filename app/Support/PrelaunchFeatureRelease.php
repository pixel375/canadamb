<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PrelaunchFeatureRelease
{
    // Exact owner-approved inventory, not an open-ended wildcard.
    public const MANIFEST = '5fad1141392973d841f36c9278641c03cf94c8c0c2ecc7d7cc4676378bc16e4d';

    public const MARKER = 'integrated-features-v1';

    public const FLAGS = [
        'account_restrictions',
        'announcement_delivery',
        'broadcast_previews',
        'business_access_requests',
        'business_changes',
        'business_disputes',
        'business_inquiry_controls',
        'business_profile_media',
        'commercial_planning_records',
        'commercial_trial_export',
        'content_reports',
        'direct_messaging',
        'event_date_only',
        'event_discussions',
        'event_series_identity',
        'extended_messaging',
        'job_searches',
        'local_moderation',
        'marketplace_search_alerts',
        'marketplace_searches',
        'message_attachments',
        'message_documents',
        'news_candidate_review',
        'notification_preferences',
        'owner_notifications',
        'privacy_requests',
        'property_drafts',
        'push_devices',
        'push_delivery',
        'recurring_events',
        'reply_links',
        'signup_locations',
    ];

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
        $plan = StagedActivationPlan::inspect();
        if (! hash_equals(self::MANIFEST, $manifest)
            || ! hash_equals(self::MANIFEST, $plan['manifest_sha256'])
            || $plan['core_count'] !== 29 || $plan['commercial_count'] !== 2
            || $plan['blockers'] !== []) {
            throw new RuntimeException('Reviewed feature manifest or schema state differs. No further changes authorized.');
        }
        if ($complete) {
            foreach ($plan['migrations'] as $item) {
                if (! $item['recorded'] || ! $item['schema_ready']) {
                    throw new RuntimeException('A reviewed migration is not independently recorded and schema-ready.');
                }
            }
        }

        return $plan;
    }

    // Called only from the guarded release command or a disposable database test.
    public static function migrateReviewed(string $manifest): void
    {
        $plan = self::checkedPlan($manifest);
        foreach (['core', 'commercial'] as $group) {
            $paths = [];
            foreach ($plan['migrations'] as $name => $item) {
                if ($item['group'] === $group && ! $item['recorded']) {
                    $paths[] = 'database/proposed-migrations/'.$name.'.php';
                }
            }
            if ($paths !== [] && Artisan::call('migrate', ['--path' => $paths, '--force' => true]) !== 0) {
                throw new RuntimeException('Reviewed migration batch failed; keep maintenance in place.');
            }
            self::checkedPlan($manifest);
        }
        self::checkedPlan($manifest, complete: true);
    }

    public static function requireProductionMaintenance(): void
    {
        $sha = basename(base_path());
        $database = getenv('CANADAMB_PRODUCTION_CONFIRMED');
        $pause = dirname(base_path(), 2).'/update.pause';
        if (! app()->isProduction() || ! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || getenv('CANADAMB_DEPLOYMENT_MODE') !== 'production-update'
            || ! preg_match('/^[a-f0-9]{40}$/D', $sha)
            || getenv('CANADAMB_ACTIVATION_CONFIRMED') !== $sha
            || ! is_string($database) || $database === '' || DB::connection()->getDatabaseName() !== $database
            || ! is_file(base_path('.last-preflight')) || ! is_file(storage_path('framework/down'))
            || ! is_file($pause) || is_link($pause)) {
            throw new RuntimeException('Requires the exact reviewed private production release, confirmed database, verified preflight and maintenance pause.');
        }
    }

    public static function enableReviewed(string $manifest): void
    {
        self::requireProductionMaintenance();
        self::checkedPlan($manifest, complete: true);
        $path = self::markerPath();
        if (! is_dir(dirname($path)) || is_link(dirname($path)) || is_link($path)
            || (file_exists($path) && ! self::markerPresent())) {
            throw new RuntimeException('Private feature profile marker is unsafe or differs; reconcile before continuing.');
        }
        if (self::markerPresent()) {
            return;
        }
        // A fixed nonsecret marker is shared by future releases. Never edit or log the private .env.
        $temporary = tempnam(dirname($path), '.feature-profile-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create private feature profile receipt.');
        }
        try {
            if (! chmod($temporary, 0600) || file_put_contents($temporary, self::MANIFEST.PHP_EOL) === false
                || ! rename($temporary, $path)) {
                throw new RuntimeException('Could not persist private feature activation receipt.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
