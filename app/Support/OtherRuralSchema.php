<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class OtherRuralSchema
{
    public const MIGRATIONS = [
        '2026_12_02_000032_create_community_suggestions' => [
            'community_suggestions' => [
                ['id', 'name', 'name_key', 'status', 'location_id', 'reviewer_id', 'reviewed_at', 'review_note', 'created_at'],
                [['id'], ['name_key']],
                [['location_id', 'locations', 'restrict'], ['reviewer_id', 'users', 'set null']],
            ],
            'community_suggestion_members' => [
                ['suggestion_id', 'user_id', 'created_at'],
                [['suggestion_id', 'user_id']],
                [['suggestion_id', 'community_suggestions', 'cascade'], ['user_id', 'users', 'cascade']],
            ],
        ],
        '2026_12_02_000033_create_pending_signup_communities' => [
            'pending_signup_communities' => [
                ['user_id', 'suggestion_id', 'created_at'],
                [['user_id']],
                [['user_id', 'users', 'cascade'], ['suggestion_id', 'community_suggestions', 'restrict']],
            ],
        ],
    ];

    public static function inspect(): array
    {
        $historyTable = config('database.migrations.table', 'migrations');
        $history = Schema::hasTable($historyTable) ? DB::table($historyTable)->pluck('migration')->all() : [];
        $files = [];
        $rows = [];
        $blockers = [];
        foreach (self::MIGRATIONS as $migration => $tables) {
            $path = database_path('review-migrations/'.$migration.'.php');
            $files[$migration] = is_file($path) && ! is_link($path) ? hash_file('sha256', $path) : false;
            if (! $files[$migration]) {
                $blockers[] = 'Missing or unreadable Other/Rural review migration: '.$migration;
            }
            $recorded = in_array($migration, $history, true);
            $present = false;
            $problems = [];
            foreach ($tables as $table => [$columns, $unique, $foreign]) {
                if (! Schema::hasTable($table)) {
                    $problems[] = 'Missing table: '.$table;

                    continue;
                }
                $present = true;
                if (! Schema::hasColumns($table, $columns)) {
                    $problems[] = 'Missing required columns: '.$table;
                }
                $indexes = Schema::getIndexes($table);
                foreach ($unique as $key) {
                    if (! collect($indexes)->contains(fn ($index) => ($index['unique'] || $index['primary']) && $index['columns'] === $key)) {
                        $problems[] = 'Missing unique key: '.$table.' ('.implode(', ', $key).')';
                    }
                }
                $references = Schema::getForeignKeys($table);
                foreach ($foreign as [$column, $target, $delete]) {
                    if (! collect($references)->contains(fn ($key) => $key['columns'] === [$column] && $key['foreign_table'] === $target
                        && $key['foreign_columns'] === ['id'] && strtolower($key['on_delete'] ?? '') === $delete)) {
                        $problems[] = 'Missing or incorrect foreign key: '.$table.'.'.$column;
                    }
                }
            }
            $ready = $recorded && $problems === [];
            $drift = ($recorded || $present) && ! $ready;
            if ($drift) {
                $blockers[] = 'Other/Rural schema drift: '.$migration;
            }
            $rows[$migration] = ['recorded' => $recorded, 'schema_ready' => $ready, 'drift' => $drift, 'problems' => $recorded || $present ? $problems : []];
        }
        $actual = array_map(fn ($path) => basename($path, '.php'), glob(database_path('review-migrations/*.php')) ?: []);
        foreach (array_diff($actual, array_keys(self::MIGRATIONS)) as $unknown) {
            $blockers[] = 'Unclassified review migration: '.$unknown;
        }
        foreach (array_keys(self::MIGRATIONS) as $name) {
            if (is_file(database_path('migrations/'.$name.'.php')) || is_file(database_path('proposed-migrations/'.$name.'.php'))) {
                $blockers[] = 'Other/Rural review migration duplicated outside review directory: '.$name;
            }
        }
        ksort($files);
        $complete = collect($rows)->every(fn ($row) => $row['schema_ready']);
        $configured = (bool) config('network.community_suggestions');
        if ($configured && (! $complete || ! SignupLocations::enabled())) {
            $blockers[] = 'Other/Rural enabled without complete recorded schema and signup locations';
        }

        return [
            'manifest_sha256' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR)),
            'configured' => $configured,
            'schema_ready' => $complete,
            'migrations' => $rows,
            'blockers' => $blockers,
        ];
    }
}
