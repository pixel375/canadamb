<?php

namespace App\Support;

use App\Http\Middleware\RestrictPrelaunch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Read-only candidate validation. Not a production approval, receipt store,
 * migration runner or feature switch. The frozen ordinary guard stays intact.
 */
final class MemberProfileTransition
{
    public const SCOPE = 'member-profile-avatars-schema-v1';

    public const BLOBS = [
        'review-profile-migrations/2026_12_06_000036_create_member_profile_preferences' => 'a36f9fc2a613b2cc22c6c8f8bf68f4c040562ed3',
        'review-avatar-migrations/2026_12_06_000037_create_member_avatars' => '92f053d45b531e8bc3fd741043641caea9327d0b',
    ];

    public static function manifest(): array
    {
        $manifest = [];
        foreach (self::BLOBS as $path => $blob) {
            $file = database_path($path.'.php');
            $bytes = is_file($file) && ! is_link($file) && ! is_link(dirname($file)) ? file_get_contents($file) : false;
            if ($bytes === false || ! hash_equals($blob, sha1('blob '.strlen($bytes)."\0".$bytes))) {
                throw new RuntimeException('Member migration differs from reviewed bytes.');
            }
            $manifest[$path] = hash('sha256', $bytes);
        }

        return $manifest;
    }

    public static function history(): array
    {
        return DB::table(config('database.migrations.table', 'migrations'))->orderBy('id')->get(['id', 'migration', 'batch'])->map(fn ($row) => [
            'id' => (int) $row->id, 'migration' => $row->migration, 'batch' => (int) $row->batch,
        ])->all();
    }

    public static function fingerprint(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    // The caller must independently authenticate trusted evidence and commit
    // identity. This method compares evidence, never authenticates or consumes it.
    public static function assess(string $commit, array $baseline, ?array $trusted, ?array $presented, bool $consumed, string $phase): array
    {
        $problems = [];
        $after = $phase === 'after';
        if (! in_array($phase, ['before', 'after'], true)) {
            $problems[] = 'Unknown member transition phase.';
        }
        if ($consumed !== $after) {
            $problems[] = 'Member transition receipt consumption mismatch.';
        }
        $expected = [
            'scope' => self::SCOPE,
            'commit' => $commit,
            'manifest_sha256' => self::fingerprint(self::manifest()),
            'baseline_sha256' => self::fingerprint($baseline),
        ];
        if (! preg_match('/^[a-f0-9]{40}$/D', $commit) || ! $trusted || $trusted !== $presented
            || array_diff_key($trusted, $expected + ['nonce' => true]) !== []
            || array_intersect_key($trusted, $expected) !== $expected
            || ! is_string($trusted['nonce'] ?? null) || trim($trusted['nonce']) === '') {
            $problems[] = 'Missing or mismatched member transition evidence.';
        }

        $names = array_map('basename', array_keys(self::BLOBS));
        $history = self::history();
        $baseNames = array_column($baseline, 'migration');
        $actualNames = array_column($history, 'migration');
        $expectedNames = $after ? [...$baseNames, ...$names] : $baseNames;
        if ($baseline === [] || array_intersect($baseNames, $names) !== []
            || $actualNames !== $expectedNames || array_slice($history, 0, count($baseline)) !== $baseline
            || count($actualNames) !== count(array_unique($actualNames))) {
            $problems[] = 'Incomplete, unexpected or reordered member migration history.';
        }
        if ($after && $baseline !== []) {
            $batch = max(array_column($baseline, 'batch')) + 1;
            foreach (array_slice($history, count($baseline)) as $row) {
                if ($row['batch'] !== $batch) {
                    $problems[] = 'Unexpected member migration batch.';
                    break;
                }
            }
        }

        $review = ProfessionalProfileReadiness::inspect();
        $plan = StagedActivationPlan::inspect();
        $guard = $plan['blockers'];
        if ($guard !== ($after ? ['Unrecognized recorded migration; reconcile history'] : [])
            || $plan['manifest_sha256'] !== PrelaunchFeatureRelease::MANIFEST
            || $plan['core_count'] !== 29 || $plan['commercial_count'] !== 2
            || $plan['other_rural_review']['manifest_sha256'] !== OtherRuralRelease::MANIFEST
            || ! $plan['other_rural_review']['schema_ready']
            || collect($plan['migrations'])->contains(fn ($row) => ! $row['recorded'] || ! $row['schema_ready'])) {
            $problems[] = 'Frozen guard or approved baseline differs.';
        }
        if ($review['blockers'] !== [] || $review['report_index_transition']['state'] !== 'Legacy schema intact'
            || in_array(false, $review['prerequisites'], true)) {
            $problems[] = 'Professional review baseline differs.';
        }
        foreach ($review['migrations'] as $name => $row) {
            $required = $after && in_array($name, $names, true);
            if ($row['recorded'] !== $required || $row['schema_ready'] !== $required || $row['drift']) {
                $problems[] = 'Unexpected professional migration state: '.$name;
            }
        }
        if ($after) {
            foreach (array_keys(self::BLOBS) as $path) {
                [$table, , $columns, $unique, $foreign] = ProfessionalProfileReadiness::PROPOSALS[$path];
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $indexes = Schema::getIndexes($table);
                $actualUnique = array_values(array_map(fn ($index) => $index['columns'], array_filter($indexes, fn ($index) => $index['unique'] || $index['primary'])));
                sort($actualUnique);
                sort($unique);
                if (Schema::getColumnListing($table) !== $columns || $actualUnique !== $unique
                    || ! collect($indexes)->contains(fn ($index) => $index['primary'] && $index['columns'] === ['user_id'])
                    || count(Schema::getForeignKeys($table)) !== count($foreign)) {
                    $problems[] = 'Unexpected member table shape: '.$table;
                }
            }
        }
        if (! config('network.prelaunch') || config('network.staging')
            || config('network.public_registration_enabled') || config('network.public_indexing_enabled')
            || ! RestrictPrelaunch::validHash(config('network.prelaunch_password_hash'))
            || collect($review['flags'])->contains(fn ($flag) => $flag['configured'])) {
            $problems[] = 'Private transition switches not preserved.';
        }

        return ['compatible' => $problems === [], 'problems' => $problems,
            'ordinary_guard_accepts' => $guard === [], 'production_authorized' => false];
    }
}
