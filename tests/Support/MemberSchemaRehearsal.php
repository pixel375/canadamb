<?php

namespace Tests\Support;

use App\Support\MemberProfileTransition;
use Closure;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Synthetic-only execution boundary. No app command, deployment integration,
 * production trust anchor, receipt signing service or activation capability.
 */
final class MemberSchemaRehearsal
{
    public function __construct(private readonly string $directory, private readonly string $candidate, private readonly string $sourceRelease) {}

    private function databaseIdentity(): string
    {
        $connection = DB::connection();
        $config = $connection->getConfig();
        $sqlite = $connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:';
        $maria = $connection->getDriverName() === 'mariadb' && $connection->getDatabaseName() === 'canadamb_qa'
            && ($config['host'] ?? null) === '127.0.0.1' && (string) ($config['port'] ?? '') === '3306'
            && ($config['username'] ?? null) === 'canadamb_qa' && ($config['password'] ?? null) === 'canadamb_qa'
            && empty($config['unix_socket']) && empty($config['url']);
        if (! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true'
            || (! $sqlite && ! $maria) || $connection->transactionLevel() !== 0) {
            throw new RuntimeException('Member runner requires isolated CI fixture database.');
        }

        return $sqlite ? 'sqlite:memory' : 'mariadb:127.0.0.1:3306/canadamb_qa';
    }

    private function recoveryEvidence(array $baseline): array
    {
        $database = $this->databaseIdentity();
        if (! preg_match('/^[a-f0-9]{40}$/D', $this->candidate)
            || ! preg_match('/^[a-f0-9]{40}$/D', $this->sourceRelease)) {
            throw new RuntimeException('Invalid fixture release identity.');
        }

        return [
            'candidate' => $this->candidate,
            'source_release' => $this->sourceRelease,
            'database' => $database,
            'baseline_sha256' => MemberProfileTransition::fingerprint($baseline),
            'files' => MemberProfileTransition::manifest(),
        ];
    }

    // In this rehearsal the trusted record comes from the independent fixture
    // harness, never the presented receipt. Native DB restore and media checks
    // are separate from receipt comparison; neither assertion is live evidence.
    public function execute(array $baseline, array $trusted, array $presented, ?Closure $interrupt = null): array
    {
        $expected = $this->recoveryEvidence($baseline);
        if (! is_dir($this->directory) || is_link($this->directory) || realpath($this->directory) !== $this->directory) {
            throw new RuntimeException('Unsafe fixture receipt directory.');
        }
        $lockPath = $this->directory.'/schema.lock';
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Cannot open schema lock.');
        }
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Schema rehearsal lock busy.');
            }
            $now = now()->getTimestamp();
            if ($trusted !== $presented
                || array_intersect_key($trusted, $expected) !== $expected
                || array_diff_key($trusted, $expected + array_fill_keys(['nonce', 'restored_at', 'database_digest', 'media_digest', 'database_restored', 'media_restored'], true)) !== []
                || ! is_string($trusted['nonce'] ?? null) || ! preg_match('/^[a-f0-9]{32}$/D', $trusted['nonce'])
                || ! is_int($trusted['restored_at'] ?? null) || $trusted['restored_at'] > $now || $trusted['restored_at'] < $now - 900
                || ($trusted['database_restored'] ?? null) !== true || ($trusted['media_restored'] ?? null) !== true
                || ! is_string($trusted['database_digest'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $trusted['database_digest'])
                || ! is_string($trusted['media_digest'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $trusted['media_digest'])) {
                throw new RuntimeException('Invalid or stale trusted recovery evidence.');
            }
            $receipt = [
                'scope' => MemberProfileTransition::SCOPE,
                'commit' => $this->candidate,
                'manifest_sha256' => MemberProfileTransition::fingerprint($expected['files']),
                'baseline_sha256' => $expected['baseline_sha256'],
                'nonce' => $trusted['nonce'],
            ];
            $used = $this->directory.'/used-'.$trusted['nonce'];
            if (file_exists($used) || is_link($used)) {
                throw new RuntimeException('Schema rehearsal receipt already consumed.');
            }
            // Reject any partial or already-upgraded schema, even with fresh evidence.
            $before = MemberProfileTransition::assess($this->candidate, $baseline, $receipt, $receipt, false, 'before');
            if (! $before['compatible']) {
                throw new RuntimeException('Incompatible member transition baseline.');
            }
            // Exclusive creation burns the receipt before the first DDL. Never
            // delete it on failure. A different nonce cannot excuse partial DDL.
            $marker = fopen($used, 'x');
            if ($marker === false) {
                throw new RuntimeException('Cannot exclusively consume receipt.');
            }
            try {
                if (! chmod($used, 0600) || fwrite($marker, hash('sha256', json_encode($trusted, JSON_THROW_ON_ERROR))) !== 64
                    || ! fflush($marker) || ! fsync($marker)) {
                    throw new RuntimeException('Cannot persist consumed receipt.');
                }
            } finally {
                fclose($marker);
            }

            if ($interrupt) {
                $interrupt('before');
            }
            // Laravel records both migrations in the same ordered batch. Inject
            // an exception after the first migration history entry, not mid-DDL.
            $paths = array_map(fn ($path) => 'database/'.$path.'.php', array_keys(MemberProfileTransition::BLOBS));
            // MigrationEnded is emitted before the ledger write. Instead use
            // the next MigrationStarted event to simulate a between-step stop.
            $events = app('events');
            $listener = function () use ($interrupt): void {
                if ($interrupt) {
                    if (DB::table(config('database.migrations.table', 'migrations'))->where('migration', basename(array_key_first(MemberProfileTransition::BLOBS)))->exists()) {
                        $interrupt('between');
                    }
                }
            };
            $eventClass = MigrationStarted::class;
            $events->listen($eventClass, $listener);
            try {
                if (Artisan::call('migrate', ['--path' => $paths, '--force' => true]) !== 0) {
                    throw new RuntimeException('Schema rehearsal migration failed; reconcile.');
                }
            } finally {
                // The fixture harness owns the event dispatcher for this test.
                $events->forget($eventClass);
            }
            $after = MemberProfileTransition::assess($this->candidate, $baseline, $receipt, $receipt, true, 'after');
            if (! $after['compatible']) {
                throw new RuntimeException('Member transition postcondition failed: '.implode('; ', $after['problems']));
            }

            return $after;
        } finally {
            fclose($lock);
        }
    }
}
