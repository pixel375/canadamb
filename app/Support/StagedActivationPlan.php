<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class StagedActivationPlan
{
    public static function inspect(): array
    {
        $features = StagedFeatures::inspect();
        $migrations = [];
        $blockers = [];
        $files = [];
        foreach (glob(database_path('proposed-migrations/*.php')) ?: [] as $path) {
            $name = basename($path, '.php');
            $files[$name] = hash_file('sha256', $path);
        }
        ksort($files);
        foreach ($features as $flag => $feature) {
            $name = $feature['migration'];
            $migrations[$name] ??= ['group' => $feature['group'], 'sha256' => $files[$name] ?? null, 'state' => $feature['state'], 'schema_ready' => $feature['schema_ready'], 'flags' => []];
            $migrations[$name]['flags'][$flag] = ['configured' => $feature['configured'], 'ready' => $feature['ready']];
            if ($feature['drift'] || ($feature['configured'] && ! $feature['ready'])) {
                $blockers[] = 'Schema or activation mismatch: '.$flag;
            }
            if ($feature['group'] === 'unclassified') {
                $blockers[] = 'Unclassified proposal: '.$name;
            }
        }
        ksort($migrations);
        $ids = array_map(fn ($name) => explode('_', $name)[3] ?? '', array_keys($migrations));
        $expected = array_merge(StagedFeatures::CORE_IDS, StagedFeatures::COMMERCIAL_IDS);
        sort($ids);
        sort($expected);
        if ($ids !== $expected) {
            $blockers[] = 'Proposal membership differs from the frozen Section K inventory';
        }
        foreach (array_diff(array_keys($files), array_keys($migrations)) as $unknown) {
            $blockers[] = 'Unreviewed proposal file: '.$unknown;
        }
        foreach (array_diff(array_keys($migrations), array_keys($files)) as $missing) {
            $blockers[] = 'Missing proposal file: '.$missing;
        }
        $table = config('database.migrations.table', 'migrations');
        if (! Schema::hasTable($table)) {
            $blockers[] = 'Missing migration history';
        } else {
            $history = DB::table($table)->pluck('migration')->all();
            $known = array_merge(array_keys($migrations), array_map(fn ($path) => basename($path, '.php'), glob(database_path('migrations/*.php')) ?: []));
            if (array_diff($history, $known) !== []) {
                $blockers[] = 'Unrecognized recorded migration; reconcile history';
            }
        }
        if (config('network.commercial_trial_export') && ! ($features['commercial_planning_records']['configured'] && $features['commercial_planning_records']['ready'])) {
            $blockers[] = 'Commercial trial export requires recorded and enabled commercial planning';
        }

        return [
            'mode' => 'read-only; no approval or activation',
            'core_count' => count(array_filter($migrations, fn ($item) => $item['group'] === 'core')),
            'commercial_count' => count(array_filter($migrations, fn ($item) => $item['group'] === 'commercial')),
            'manifest_sha256' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR)),
            'migrations' => $migrations,
            'blockers' => array_values(array_unique($blockers)),
        ];
    }
}
