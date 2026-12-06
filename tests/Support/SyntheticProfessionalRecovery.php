<?php

namespace Tests\Support;

use App\Support\ProfessionalProfileReadiness;
use App\Support\StagedActivationPlan;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\Process;

final class SyntheticProfessionalRecovery
{
    private const CONNECTION = 'synthetic_professional_restore';

    private const TABLES = [
        'migrations', 'users', 'sites', 'domains', 'locations', 'businesses', 'business_memberships', 'business_claims',
        'configuration_revisions', 'network_configuration', 'audit_logs', 'property_listings', 'property_photos',
        'property_publications', 'property_publication_photos', 'content_reports', 'real_estate_agent_profiles',
        'business_verifications', 'member_profile_preferences', 'member_avatars', 'agent_property_links',
        'property_automatic_publications', 'property_publication_history',
    ];

    public static function enabled(): bool
    {
        return getenv('CANADAMB_SYNTHETIC_RECOVERY') === '1';
    }

    private static function source(): array
    {
        $connection = DB::connection();
        $config = $connection->getConfig();
        $sqlite = $connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:';
        $maria = $connection->getDriverName() === 'mariadb' && $connection->getDatabaseName() === 'canadamb_qa'
            && ($config['host'] ?? null) === '127.0.0.1' && (string) ($config['port'] ?? '') === '3306'
            && ($config['username'] ?? null) === 'canadamb_qa' && ($config['password'] ?? null) === 'canadamb_qa'
            && empty($config['unix_socket']) && empty($config['url']);
        if (! self::enabled() || ! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true'
            || (! $sqlite && ! $maria) || $connection->transactionLevel() !== 0) {
            throw new RuntimeException('Synthetic recovery requires the isolated CI fixture database.');
        }

        return $config;
    }

    public static function snapshot(): array
    {
        $tables = [];
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                $tables[$table] = null;

                continue;
            }
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->all();
            sort($rows, SORT_STRING);
            $tables[$table] = ['columns' => Schema::getColumnListing($table), 'count' => count($rows),
                'sha256' => ProfessionalTransitionReview::fingerprint($rows)];
        }
        $review = ProfessionalProfileReadiness::inspect();
        $historyProblems = [];
        if (Schema::hasTable('property_publication_history')) {
            foreach (DB::table('property_publication_history')->orderBy('id')->get() as $row) {
                $historyProblems = array_merge($historyProblems, ProfessionalTransitionReview::historicalEvidenceProblems($row));
            }
        }

        return ['tables' => $tables, 'history' => ProfessionalTransitionReview::history(),
            'review_schema_ready' => $review['schema_ready'], 'review_blockers' => $review['blockers'],
            'report_transition' => $review['report_index_transition'], 'ordinary_guard' => StagedActivationPlan::inspect()['blockers'],
            'history_problems' => $historyProblems];
    }

    private static function client(array $arguments, ?string $input = null): string
    {
        $process = new Process($arguments, null, ['MYSQL_PWD' => 'canadamb_qa'], $input, 90);
        $process->run();
        if (! $process->isSuccessful()) {
            // Do not print SQL or row contents in CI failures.
            throw new RuntimeException('Synthetic MariaDB backup or restore client failed: '.$process->getExitCode());
        }

        return $process->getOutput();
    }

    private static function checkedBytes(string $file, string $digest): string
    {
        $bytes = file_get_contents($file);
        if ($bytes === false || $bytes === '' || ! hash_equals($digest, hash('sha256', $bytes))) {
            throw new RuntimeException('Synthetic backup digest mismatch.');
        }

        return $bytes;
    }

    private static function usingTarget(array $config, Closure $callback): mixed
    {
        $sourceName = DB::getDefaultConnection();
        config(['database.connections.'.self::CONNECTION => $config]);
        DB::purge(self::CONNECTION);
        DB::setDefaultConnection(self::CONNECTION);
        Schema::clearResolvedInstance('db.schema');
        try {
            return $callback();
        } finally {
            DB::setDefaultConnection($sourceName);
            Schema::clearResolvedInstance('db.schema');
            DB::purge(self::CONNECTION);
            config(['database.connections.'.self::CONNECTION => null]);
        }
    }

    // Returns only synthetic comparisons. Source is never restored or modified.
    public static function rehearse(string $phase): array
    {
        $source = self::source();
        if (! in_array($phase, ['baseline', 'populated'], true)) {
            throw new RuntimeException('Unknown synthetic recovery phase.');
        }
        $expected = self::snapshot();
        $sqlite = $source['driver'] === 'sqlite';
        $directory = sys_get_temp_dir().'/cmb-synthetic-'.bin2hex(random_bytes(12));
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Cannot create isolated recovery directory.');
        }
        $backup = $directory.'/backup';
        $targetFile = $directory.'/restored.sqlite';
        $corrupt = $directory.'/truncated';
        $target = 'canadamb_qa_professional_'.$phase;
        $connection = $source;
        $connection['url'] = null;
        $connection['database'] = $sqlite ? $targetFile : $target;
        $client = ['--protocol=TCP', '--host=127.0.0.1', '--port=3306', '--user=canadamb_qa'];
        try {
            if ($sqlite) {
                $pdo = DB::connection()->getPdo();
                $pdo->exec('VACUUM INTO '.$pdo->quote($backup));
            } else {
                $dump = self::client(array_merge(['mariadb-dump'], $client, ['--single-transaction', '--skip-lock-tables', 'canadamb_qa']));
                if (file_put_contents($backup, $dump) !== strlen($dump)) {
                    throw new RuntimeException('Synthetic SQL dump write incomplete.');
                }
            }
            $digest = hash_file('sha256', $backup);
            if ($digest === false) {
                throw new RuntimeException('Synthetic backup unreadable.');
            }
            $bytes = self::checkedBytes($backup, $digest);
            file_put_contents($corrupt, substr($bytes, 0, intdiv(strlen($bytes), 2)));
            $truncationRejected = false;
            try {
                self::checkedBytes($corrupt, $digest);
            } catch (RuntimeException $exception) {
                $truncationRejected = $exception->getMessage() === 'Synthetic backup digest mismatch.';
            }

            $restore = function () use ($sqlite, $targetFile, $backup, $digest, $client, $target): void {
                $verified = self::checkedBytes($backup, $digest);
                if ($sqlite) {
                    if (file_put_contents($targetFile, $verified, LOCK_EX) !== strlen($verified)) {
                        throw new RuntimeException('Synthetic SQLite restore incomplete.');
                    }
                } else {
                    self::client(array_merge(['mariadb'], $client, [$target]), $verified);
                }
            };
            $restore();
            $restored = self::usingTarget($connection, fn () => self::snapshot());
            // Simulate an interrupted recovery in the restored copy only.
            // A matching file hash is insufficient if its restored ledger/evidence differs.
            $interrupted = self::usingTarget($connection, function () use ($phase) {
                $last = DB::table('migrations')->orderByDesc('id')->first();
                DB::table('migrations')->where('id', $last->id)->delete();
                if ($phase === 'populated') {
                    DB::table('member_profile_preferences')->update(['hide_all' => false]);
                    $history = DB::table('property_publication_history')->first();
                    $record = json_decode($history->record, true, flags: JSON_THROW_ON_ERROR);
                    $record['automatic']['authority_audit_id'] = 0;
                    DB::table('property_publication_history')->where('id', $history->id)->update(['record' => json_encode($record, JSON_THROW_ON_ERROR)]);
                }

                return self::snapshot();
            });
            // Rebuild the same disposable target from the original verified artifact.
            $restore();
            $recovered = self::usingTarget($connection, fn () => self::snapshot());

            return ['backup_digest' => $digest, 'expected' => $expected, 'restored' => $restored, 'interrupted' => $interrupted,
                'recovered' => $recovered, 'truncation_rejected' => $truncationRejected, 'source_unchanged' => self::snapshot() === $expected];
        } finally {
            foreach ([$backup, $targetFile, $corrupt, $targetFile.'-wal', $targetFile.'-shm', $targetFile.'-journal'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory);
        }
    }
}
