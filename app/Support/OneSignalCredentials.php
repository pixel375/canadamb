<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

final class OneSignalCredentials
{
    public static function path(): string
    {
        return storage_path('app/private/onesignal-credentials-v1.json');
    }

    public static function validIdentity(string $pem): bool
    {
        if (strlen($pem) > 4096 || ! str_contains($pem, 'PRIVATE KEY-----')) {
            return false;
        }
        $key = @openssl_pkey_get_private($pem);

        return $key && (openssl_pkey_get_details($key)['ec']['curve_name'] ?? null) === 'prime256v1';
    }

    public static function validApi(string $key): bool
    {
        return preg_match('/^[A-Za-z0-9_=-]{20,512}$/D', $key) === 1;
    }

    private static function read(): array
    {
        $path = self::path();
        clearstatcache(true, $path);
        if (is_link(dirname($path)) || is_link($path)) {
            throw new RuntimeException('Credential storage unavailable.');
        }
        if (! file_exists($path)) {
            return ['schema' => 1, 'apps' => []];
        }
        if (! is_file($path) || (fileperms($path) & 0777) !== 0600 || filesize($path) > 524288) {
            throw new RuntimeException('Credential storage unavailable.');
        }
        $state = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($state) || ($state['schema'] ?? null) !== 1 || ! is_array($state['apps'] ?? null) || count($state) !== 2 || count($state['apps']) > 34) {
            throw new RuntimeException('Credential storage unavailable.');
        }
        foreach ($state['apps'] as $host => $pair) {
            if (! is_string($host) || ! is_array($pair) || count($pair) !== 2
                || ! is_string($pair['identity'] ?? null) || ! is_string($pair['api'] ?? null)
                || ! self::validIdentity(Crypt::decryptString($pair['identity'])) || ! self::validApi(Crypt::decryptString($pair['api']))) {
                throw new RuntimeException('Credential storage unavailable.');
            }
        }

        return $state;
    }

    public static function status(): array
    {
        try {
            $state = self::read();
            $configured = [];
            foreach (array_keys(OneSignalIdentity::apps()) as $host) {
                $configured[$host] = isset($state['apps'][$host]);
            }

            return ['available' => true, 'configured' => $configured, 'version' => hash('sha256', json_encode($state, JSON_THROW_ON_ERROR))];
        } catch (Throwable) {
            return ['available' => false, 'configured' => [], 'version' => null];
        }
    }

    public static function identity(string $host): ?string
    {
        if (! OneSignalIdentity::appId($host)) {
            return null;
        }

        try {
            $pair = self::read()['apps'][$host] ?? null;

            return $pair ? Crypt::decryptString($pair['identity']) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function api(string $host): ?string
    {
        if (! OneSignalIdentity::appId($host)) {
            return null;
        }

        try {
            $pair = self::read()['apps'][$host] ?? null;

            return $pair ? Crypt::decryptString($pair['api']) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function change(string $host, string $action, string $version, ?string $identity, ?string $api): void
    {
        if (! OneSignalIdentity::appId($host) || ! in_array($action, ['replace', 'remove'], true)
            || ($action === 'replace' && (! self::validIdentity($identity ?? '') || ! self::validApi($api ?? '')))) {
            throw new RuntimeException('Invalid credential change.');
        }
        $path = self::path();
        $directory = dirname($path);
        if (! is_dir($directory) || is_link($directory) || is_link($path) || is_link($path.'.lock')) {
            throw new RuntimeException('Credential storage unavailable.');
        }
        $lock = @fopen($path.'.lock', 'c');
        if (! $lock) {
            throw new RuntimeException('Credential storage unavailable.');
        }
        try {
            if (! chmod($path.'.lock', 0600) || ! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Credential storage unavailable.');
            }
            $state = self::read();
            if (! hash_equals(hash('sha256', json_encode($state, JSON_THROW_ON_ERROR)), $version)) {
                throw new RuntimeException('Credential configuration changed.');
            }
            if ($action === 'replace') {
                $state['apps'][$host] = ['identity' => Crypt::encryptString($identity), 'api' => Crypt::encryptString($api)];
            } else {
                unset($state['apps'][$host]);
            }
            $bytes = json_encode($state, JSON_THROW_ON_ERROR);
            if (strlen($bytes) > 524288 || count($state['apps']) > 34) {
                throw new RuntimeException('Credential storage limit reached.');
            }
            $temporary = tempnam($directory, '.onesignal-');
            if ($temporary === false) {
                throw new RuntimeException('Credential storage unavailable.');
            }
            try {
                if (! chmod($temporary, 0600) || file_put_contents($temporary, $bytes) !== strlen($bytes) || ! rename($temporary, $path)) {
                    throw new RuntimeException('Credential write unconfirmed.');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        } finally {
            fclose($lock);
        }
    }
}
