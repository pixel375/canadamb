<?php

namespace App\Support;

use Dotenv\Dotenv;
use InvalidArgumentException;
use RuntimeException;

final class PublicOpeningTransition
{
    public const PHASES = ['private', 'browse', 'signup', 'indexing'];

    public static function source(array $state, mixed $mailer): ?string
    {
        if ($state['network.news_polling'] || $state['network.commercial_test_checkout']) {
            return null;
        }
        if ($state['network.prelaunch']) {
            return ! $state['network.public_registration_enabled'] && ! $state['network.public_indexing_enabled']
                && ! $state['network.real_estate_public_listings'] && ! $state['network.public_activity_mail']
                && $mailer === 'array' ? 'private' : null;
        }
        if ($mailer !== 'smtp' || ($state['network.public_indexing_enabled'] && ! $state['network.public_registration_enabled'])
            || ($state['network.real_estate_public_listings'] && ! $state['network.property_saves'])) {
            return null;
        }

        return $state['network.public_indexing_enabled'] ? 'indexing' : ($state['network.public_registration_enabled'] ? 'signup' : 'browse');
    }

    public static function permits(string $source, string $target): bool
    {
        $from = array_search($source, self::PHASES, true);
        $to = array_search($target, self::PHASES, true);

        return $from !== false && $to !== false && $to > 0 && ($to === $from || $to === $from + 1);
    }

    public static function boundary(string $stage, string $sha, string $run, string $phase, bool $property, bool $activity, int $expires = 0): array
    {
        $boundary = ['stage' => $stage, 'sha' => $sha, 'run' => $run, 'phase' => $phase, 'property' => $property, 'activity' => $activity, 'expires' => $expires];
        if (! self::validBoundary($boundary)) {
            throw new InvalidArgumentException('Invalid opening boundary.');
        }

        return $boundary;
    }

    public static function validBoundary(mixed $value): bool
    {
        return is_array($value) && array_keys($value) === ['stage', 'sha', 'run', 'phase', 'property', 'activity', 'expires']
            && in_array($value['stage'], ['blocked', 'trial', 'stable'], true)
            && is_string($value['sha']) && preg_match('/^[a-f0-9]{40}$/D', $value['sha'])
            && is_string($value['run']) && preg_match('/^[1-9][0-9]{0,19}$/D', $value['run'])
            && in_array($value['phase'], self::PHASES, true)
            && is_bool($value['property']) && is_bool($value['activity'])
            && ($value['phase'] !== 'private' || (! $value['property'] && ! $value['activity'] && $value['stage'] !== 'trial'))
            && is_int($value['expires']) && ($value['stage'] === 'trial' ? $value['expires'] > 0 : $value['expires'] === 0);
    }

    public static function readBoundary(string $path): ?array
    {
        clearstatcache(true, $path);
        if (! file_exists($path) && ! is_link($path)) {
            return null;
        }
        if (! is_file($path) || is_link($path) || filesize($path) > 1024) {
            throw new RuntimeException('Invalid opening boundary file.');
        }
        $value = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (! self::validBoundary($value)) {
            throw new RuntimeException('Invalid opening boundary file.');
        }

        return $value;
    }

    public static function allowsTraffic(array $boundary, array $state, mixed $mailer, string $method, int $now, string $path = '/', bool $anonymous = true, bool $hasQuery = false): bool
    {
        if (! self::validBoundary($boundary) || $boundary['stage'] === 'blocked'
            || ($boundary['stage'] === 'trial' && ($boundary['expires'] <= $now || $boundary['expires'] > $now + 900
                || ! in_array($method, ['GET', 'HEAD'], true) || ! $anonymous || $hasQuery
                || ! in_array($path, ['/', '/marketplace', '/real-estate', '/register', '/account/messages', '/admin/readiness',
                    '/account/messages/1/documents/1', '/auth/start', '/robots.txt', '/sitemap.xml', '/app.webmanifest'], true)))) {
            return false;
        }

        return self::source($state, $mailer) === $boundary['phase']
            && $state['network.real_estate_public_listings'] === $boundary['property']
            && $state['network.public_activity_mail'] === $boundary['activity'];
    }

    /**
     * Preserve every unrelated byte, and independently parse before and after
     * to reject duplicate managed keys, interpolation changes or malformed values.
     */
    public static function rewriteEnvironment(string $original, array $assignments): string
    {
        $approved = PublicOpeningReadiness::environmentTarget('indexing', true, true);
        foreach ($assignments as $key => $value) {
            if (! array_key_exists($key, $approved) || (! is_bool($value) && ! ($key === 'CANADAMB_PUBLIC_MAILER' && $value === 'smtp'))) {
                throw new InvalidArgumentException('Invalid opening environment assignment.');
            }
        }
        $before = Dotenv::parse($original);
        $seen = [];
        $lines = preg_split('/(?<=\n)/', $original, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($lines as &$line) {
            if (! preg_match('/^\h*(?:export\h+)?([A-Z_][A-Z0-9_]*)\h*=/', $line, $parts) || ! array_key_exists($parts[1], $assignments)) {
                continue;
            }
            $key = $parts[1];
            if (isset($seen[$key])) {
                throw new RuntimeException('Duplicate managed opening assignment.');
            }
            // A managed assignment must occupy precisely one physical line.
            if (! preg_match('/^\h*(?:export\h+)?[A-Z_][A-Z0-9_]*\h*=\h*(?:"[^"\r\n]*"|\x27[^\x27\r\n]*\x27|[^\s#\x27"]*)\h*(?:#[^\r\n]*)?(?:\r?\n)?$/D', $line)) {
                throw new RuntimeException('Unsupported managed opening assignment.');
            }
            $seen[$key] = true;
            $ending = str_ends_with($line, "\r\n") ? "\r\n" : (str_ends_with($line, "\n") ? "\n" : '');
            $line = $key.'='.self::envValue($assignments[$key]).$ending;
        }
        unset($line);
        $updated = implode('', $lines);
        foreach (array_diff_key($assignments, $seen) as $key => $value) {
            if ($updated !== '' && ! str_ends_with($updated, "\n")) {
                $updated .= "\n";
            }
            $updated .= $key.'='.self::envValue($value)."\n";
        }

        $after = Dotenv::parse($updated);
        if (array_diff_key($before, $assignments) !== array_diff_key($after, $assignments)) {
            throw new RuntimeException('Unrelated environment values would change.');
        }
        foreach ($assignments as $key => $value) {
            if (($after[$key] ?? null) !== self::envValue($value)) {
                throw new RuntimeException('Opening assignment did not parse as intended.');
            }
        }

        return $updated;
    }

    private static function envValue(bool|string $value): string
    {
        return is_bool($value) ? ($value ? 'true' : 'false') : $value;
    }

    public static function atomicWrite(string $path, string $contents): void
    {
        if (is_link($path) || (file_exists($path) && ! is_file($path)) || is_link(dirname($path))) {
            throw new RuntimeException('Unsafe opening configuration location.');
        }
        $temp = tempnam(dirname($path), '.opening-');
        if ($temp === false || dirname($temp) !== dirname($path)) {
            if (is_string($temp) && is_file($temp)) {
                unlink($temp);
            }
            throw new RuntimeException('Could not prepare opening configuration.');
        }
        try {
            if (! chmod($temp, 0600) || file_put_contents($temp, $contents, LOCK_EX) !== strlen($contents) || ! rename($temp, $path)) {
                throw new RuntimeException('Could not persist opening configuration.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
