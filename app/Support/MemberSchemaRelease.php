<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Dormant release boundary. No route, command, workflow or ordinary release
 * calls this class. Trust anchors must be provisioned independently on-host.
 */
final class MemberSchemaRelease
{
    public const RESTORE_SCOPE = 'member-schema-on-host-restore-v1';

    public const APPROVAL_SCOPE = 'member-schema-only-approval-v1';

    private static function reject(): never
    {
        throw new RuntimeException('Member schema authorization refused.');
    }

    private static function privateFile(string $path): string
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false || ! is_file($path) || is_link($path) || realpath($path) !== $path
            || ($stat['mode'] & 0777) !== 0600 || $stat['nlink'] !== 1 || $stat['size'] > 65536) {
            self::reject();
        }
        $bytes = file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            self::reject();
        }

        return $bytes;
    }

    private static function digest(string $path): string
    {
        if (! is_file($path) || is_link($path) || realpath($path) !== $path) {
            self::reject();
        }
        $digest = hash_file('sha256', $path);
        if ($digest === false) {
            self::reject();
        }

        return $digest;
    }

    private static function directory(string $path): void
    {
        if (! is_dir($path) || is_link($path) || realpath($path) !== $path || (fileperms($path) & 0777) !== 0700) {
            self::reject();
        }
    }

    // Verify exact signed bytes, not reserialized JSON. Distinct trust anchors
    // separate the restoration operator from the schema approval authority.
    private static function signed(string $payload, string $signature, string $key): array
    {
        if (strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! sodium_crypto_sign_verify_detached($signature, $payload, $key)) {
            self::reject();
        }
        $record = json_decode($payload, true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($record) || array_is_list($record)) {
            self::reject();
        }

        return $record;
    }

    private static function exact(array $record, array $expected): void
    {
        if (count($record) !== count($expected) || array_intersect_key($record, $expected) !== $expected) {
            self::reject();
        }
    }

    private static function sha(mixed $value, int $length = 64): bool
    {
        return is_string($value) && strlen($value) === $length && ctype_xdigit($value) && strtolower($value) === $value;
    }

    // Public, read-only cryptographic validator shared by synthetic CI and the
    // dormant release entry. Context is independently derived by the caller.
    public static function authenticate(array $context, string $restoreBytes, string $restoreSignature, string $restoreKey, string $approvalBytes, string $approvalSignature, string $approvalKey, int $now): array
    {
        if (hash_equals($restoreKey, $approvalKey)) {
            self::reject();
        }
        $restore = self::signed($restoreBytes, $restoreSignature, $restoreKey);
        $approval = self::signed($approvalBytes, $approvalSignature, $approvalKey);
        $restoredAt = $restore['restored_at'] ?? null;
        $expires = $approval['expires_at'] ?? null;
        $issued = $approval['issued_at'] ?? null;
        $nonce = $approval['nonce'] ?? null;
        if (! self::sha($context['candidate'] ?? null, 40) || ! self::sha($context['source_release'] ?? null, 40)
            || $context['candidate'] === $context['source_release']
            || ! self::sha($context['baseline_sha256'] ?? null) || ! self::sha($context['preflight_sha256'] ?? null)
            || ! self::sha($context['database_digest'] ?? null) || ! self::sha($context['media_digest'] ?? null)
            || ! is_string($context['database'] ?? null) || $context['database'] === ''
            || ($context['files'] ?? null) !== MemberProfileTransition::manifest()
            || ! is_int($restoredAt) || $restoredAt > $now || $restoredAt < $now - 900
            || ! is_int($issued) || $issued < $restoredAt || $issued > $now
            || ! is_int($expires) || $expires <= $now || $expires > $restoredAt + 900
            || ! self::sha($nonce, 32)
            || ! self::sha($restore['isolation_sha256'] ?? null) || ! self::sha($restore['run_identity'] ?? null, 32)) {
            self::reject();
        }
        self::exact($restore, ['scope' => self::RESTORE_SCOPE] + $context + [
            'restored_at' => $restoredAt, 'database_restored' => true, 'media_restored' => true,
            'on_host' => true, 'isolated' => true, 'isolation_sha256' => $restore['isolation_sha256'],
            'run_identity' => $restore['run_identity'],
        ]);
        self::exact($approval, ['scope' => self::APPROVAL_SCOPE] + $context + [
            'restore_sha256' => hash('sha256', $restoreBytes),
            'nonce' => $nonce, 'issued_at' => $issued, 'expires_at' => $expires,
        ]);

        return [
            'scope' => MemberProfileTransition::SCOPE,
            'commit' => $context['candidate'],
            'manifest_sha256' => MemberProfileTransition::fingerprint($context['files']),
            'baseline_sha256' => $context['baseline_sha256'],
            'nonce' => $nonce,
        ];
    }

    // No production caller exists yet. Explicit opt-in is additional to, never
    // a replacement for, the existing maintenance and signed evidence gates.
    public static function execute(): array
    {
        if (getenv('CANADAMB_MEMBER_SCHEMA_ONLY') !== 'approved-v1' || ! app()->isProduction()) {
            self::reject();
        }
        PrelaunchFeatureRelease::requireProductionMaintenance();
        $release = base_path();
        $candidate = basename($release);
        $app = dirname($release, 2);
        $source = getenv('CANADAMB_APPROVED_CURRENT_SHA');
        if (! self::sha($source, 40) || $source === $candidate || realpath($app.'/current') !== $app.'/releases/'.$source
            || ! is_file($app.'/releases/'.$source.'/storage/framework/down')) {
            self::reject();
        }
        $trust = $app.'/member-schema-trust';
        $state = $app.'/member-schema-state';
        self::directory($trust);
        self::directory($state);
        // Take both existing deployment locks ourselves. Future integration
        // must invoke this as a separate stage, not under inherited locks.
        $locks = [];
        try {
            foreach ([$app.'/update.lock', $app.'/release.lock'] as $path) {
                if (! is_file($path) || is_link($path) || realpath($path) !== $path) {
                    self::reject();
                }
                $lock = fopen($path, 'r+');
                if ($lock === false) {
                    self::reject();
                }
                $locks[] = $lock;
                if (! flock($lock, LOCK_EX | LOCK_NB)) {
                    self::reject();
                }
            }
            PrelaunchFeatureRelease::requireProductionMaintenance();
            if (realpath($app.'/current') !== $app.'/releases/'.$source
                || ! is_file($app.'/releases/'.$source.'/storage/framework/down')) {
                self::reject();
            }
            $database = DB::connection()->getDatabaseName();
            if (! preg_match('/^[A-Za-z0-9_]{1,64}$/D', $database) || DB::connection()->transactionLevel() !== 0) {
                self::reject();
            }
            $backup = $app.'/shared/backups/'.$candidate;
            $baseline = MemberProfileTransition::history();
            $context = [
                'candidate' => $candidate, 'source_release' => $source, 'database' => $database,
                'baseline_sha256' => MemberProfileTransition::fingerprint($baseline),
                'files' => MemberProfileTransition::manifest(),
                'preflight_sha256' => self::digest($release.'/.last-preflight'),
                'database_digest' => self::digest($backup.'/'.$database.'.sql'),
                'media_digest' => self::digest($backup.'/storage.tar.gz'),
            ];
            $receipt = self::authenticate($context,
                self::privateFile($state.'/restore.json'), self::privateFile($state.'/restore.sig'), self::privateFile($trust.'/restore.pub'),
                self::privateFile($state.'/approval.json'), self::privateFile($state.'/approval.sig'), self::privateFile($trust.'/approval.pub'),
                time());
            $used = $state.'/used-'.$receipt['nonce'];
            if (file_exists($used) || is_link($used)) {
                self::reject();
            }
            $before = MemberProfileTransition::assess($candidate, $baseline, $receipt, $receipt, false, 'before');
            if (! $before['compatible']) {
                self::reject();
            }
            self::consume($state, $receipt);
            $paths = array_map(fn ($path) => 'database/'.$path.'.php', array_keys(MemberProfileTransition::BLOBS));
            if (Artisan::call('migrate', ['--path' => $paths, '--force' => true]) !== 0) {
                throw new RuntimeException('Member schema migration failed; preserve maintenance and reconcile.');
            }
            $after = MemberProfileTransition::assess($candidate, $baseline, $receipt, $receipt, true, 'after');
            if (! $after['compatible']) {
                throw new RuntimeException('Member schema postcondition failed; preserve maintenance and reconcile.');
            }

            return $after;
        } finally {
            foreach (array_reverse($locks) as $lock) {
                fclose($lock);
            }
        }
    }

    // Atomic creation is the irreversible consumption point. No deletion on
    // failure, no down migration and no automatic resume/cutover.
    public static function consume(string $directory, array $receipt): void
    {
        self::directory($directory);
        if (! self::sha($receipt['nonce'] ?? null, 32)) {
            self::reject();
        }
        $path = $directory.'/used-'.$receipt['nonce'];
        $marker = @fopen($path, 'x');
        if ($marker === false) {
            self::reject();
        }
        try {
            if (! chmod($path, 0600) || fwrite($marker, MemberProfileTransition::fingerprint($receipt)) !== 64
                || ! fflush($marker) || ! fsync($marker)) {
                self::reject();
            }
        } finally {
            fclose($marker);
        }
    }
}
