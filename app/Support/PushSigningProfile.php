<?php

namespace App\Support;

use RuntimeException;

final class PushSigningProfile
{
    public static function path(): string
    {
        return storage_path('app/private/vapid-signing-v1.json');
    }

    // The persistent file is outside the public tree. Never log its contents.
    public static function read(string $path): ?array
    {
        clearstatcache(true, $path);
        if (is_link(dirname($path)) || is_link($path) || ! is_file($path)
            || (fileperms($path) & 0777) !== 0600 || filesize($path) > 8192) {
            return null;
        }
        $profile = json_decode((string) file_get_contents($path), true);
        if (! is_array($profile) || ($profile['schema'] ?? null) !== 1) {
            return null;
        }
        if ($profile === ['schema' => 1, 'mode' => 'external']) {
            return $profile;
        }
        if (count($profile) !== 5 || ($profile['mode'] ?? null) !== 'managed'
            || ! is_string($profile['public'] ?? null) || ! is_string($profile['private'] ?? null)
            || ! is_string($profile['subject'] ?? null)) {
            return null;
        }

        return $profile;
    }

    public static function apply(array $settings, string $path): array
    {
        $profile = self::read($path);
        if (! $profile) {
            return $settings;
        }
        $keys = ['push_public_key', 'push_private_key', 'push_subject'];
        $count = count(array_filter($keys, fn ($key) => filled($settings[$key] ?? null)));
        if ($profile['mode'] === 'managed' && $count === 0) {
            $settings['push_public_key'] = $profile['public'];
            $settings['push_private_key'] = $profile['private'];
            $settings['push_subject'] = $profile['subject'];
        } elseif ($profile['mode'] !== 'external' || $count !== 3) {
            return $settings;
        }
        if (($settings['prelaunch'] ?? false) && ! ($settings['staging'] ?? false)) {
            $settings['private_push_test'] = true;
        }

        return $settings;
    }

    public static function generate(string $subject): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (! $key || ! openssl_pkey_export($key, $pem)) {
            throw new RuntimeException('Push signing key generation failed.');
        }
        $ec = openssl_pkey_get_details($key)['ec'] ?? [];
        if (($ec['curve_name'] ?? null) !== 'prime256v1' || ! isset($ec['x'], $ec['y'])) {
            throw new RuntimeException('Unexpected push signing curve.');
        }
        $point = chr(4).str_pad($ec['x'], 32, chr(0), STR_PAD_LEFT).str_pad($ec['y'], 32, chr(0), STR_PAD_LEFT);

        return ['schema' => 1, 'mode' => 'managed', 'public' => rtrim(strtr(base64_encode($point), '+/', '-_'), '='), 'private' => base64_encode($pem), 'subject' => $subject];
    }

    public static function create(string $path, array $profile): void
    {
        if (! is_dir(dirname($path)) || is_link(dirname($path)) || file_exists($path) || is_link($path)) {
            throw new RuntimeException('Private signing profile already exists or path is unsafe.');
        }
        $temporary = tempnam(dirname($path), '.vapid-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create signing profile.');
        }
        try {
            $bytes = json_encode($profile, JSON_THROW_ON_ERROR).PHP_EOL;
            // Atomic no-overwrite publication: an existing file is never rotated.
            if (! chmod($temporary, 0600) || file_put_contents($temporary, $bytes) !== strlen($bytes)
                || ! link($temporary, $path)) {
                throw new RuntimeException('Could not persist private signing profile.');
            }
        } finally {
            unlink($temporary);
        }
    }
}
