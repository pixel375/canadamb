<?php

namespace App\Support;

use GdImage;

final class OgImageRenderer
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    private const REVISION = 'og-jpeg-v1';

    private const MAX_BYTES = 8 * 1024 * 1024;

    private const MAX_PIXELS = 16_000_000;

    private const REFRESH_AFTER = 86400;

    private const PRUNE_AFTER = 30 * 86400;

    public function version(string $source): ?string
    {
        if (! function_exists('imagejpeg') || ($identity = $this->sourceIdentity($source)) === null) {
            return null;
        }

        return $this->supportedDimensions(@getimagesize($identity[0])) ? $identity[1] : null;
    }

    public function render(string $source, string $expectedVersion): ?string
    {
        $identity = $this->sourceIdentity($source);
        if (! function_exists('imagejpeg') || $identity === null || $identity[1] !== $expectedVersion) {
            return null;
        }

        $directory = $this->shard(substr($expectedVersion, 0, 2));
        if (! $this->safeDirectory($directory)
            || (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory))
            || ! $this->safeDirectory($directory)) {
            return null;
        }

        $destination = $directory.'/'.$expectedVersion.'.jpg';
        if ($this->cached($destination)) {
            return $this->sourceIdentity($source) === $identity ? $destination : null;
        }

        $lock = $this->lock($directory, LOCK_EX);
        if ($lock === null) {
            return null;
        }

        try {
            if ($this->sourceIdentity($source) !== $identity) {
                return null;
            }
            if ($this->cached($destination, true)) {
                return $destination;
            }

            return $this->generate($source, $identity, $destination);
        } finally {
            fclose($lock);
        }
    }

    public function prune(int $limit = 500): int
    {
        // An hourly job rotates through all 256 shards while each run has a fixed scan budget.
        $now = now()->timestamp;
        $directory = $this->shard(sprintf('%02x', intdiv($now, 3600) % 256));
        if ($limit <= 0 || ! $this->safeDirectory($directory) || ! is_dir($directory)) {
            return 0;
        }
        $lock = $this->lock($directory, LOCK_EX | LOCK_NB);
        if ($lock === null) {
            return 0;
        }

        try {
            $handle = @opendir($directory);
            if ($handle === false) {
                return 0;
            }

            $removed = 0;
            $remaining = min($limit, 500);
            $cutoff = $now - self::PRUNE_AFTER;
            try {
                while ($remaining-- > 0 && ($name = readdir($handle)) !== false) {
                    if (! preg_match('/^(?:[a-f0-9]{64}\.jpg|\.pending-[a-zA-Z0-9]+)$/D', $name)) {
                        continue;
                    }
                    $path = $directory.'/'.$name;
                    $stat = $this->regularFileStat($path);
                    if ($stat !== null && $stat['mtime'] <= $cutoff && @unlink($path)) {
                        $removed++;
                    }
                }
            } finally {
                closedir($handle);
            }

            return $removed;
        } finally {
            fclose($lock);
        }
    }

    /** @return array{string, string}|null */
    private function sourceIdentity(string $source): ?array
    {
        if (! str_starts_with($source, DIRECTORY_SEPARATOR) || str_contains($source, "\0")) {
            return null;
        }
        $stat = $this->regularFileStat($source);
        if ($stat === null) {
            return null;
        }

        // Shared media retain their version when the application release path changes.
        $path = realpath($source);
        $version = $path === false ? null : $this->fileVersion($path, $stat);

        return $version === null ? null : [$path, $version];
    }

    private function fileVersion(string $path, array|false $stat): ?string
    {
        if ($stat === false || ($stat['mode'] & 0o170000) !== 0o100000
            || $stat['size'] <= 0 || $stat['size'] > self::MAX_BYTES) {
            return null;
        }

        // Uploaded media are immutable. Inode and change times also detect replacement
        // of the local files that keep a fixed path.
        return hash('sha256', implode("\0", [
            self::REVISION, $path, $stat['dev'], $stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime'],
        ]));
    }

    private function regularFileStat(string $path): ?array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);

        return $stat !== false && ($stat['mode'] & 0o170000) === 0o100000 ? $stat : null;
    }

    private function supportedDimensions(array|false $dimensions): bool
    {
        return $dimensions !== false
            && $dimensions[0] > 0 && $dimensions[1] > 0
            && $dimensions[0] * $dimensions[1] <= self::MAX_PIXELS
            && in_array($dimensions[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true);
    }

    private function shard(string $prefix): string
    {
        return storage_path('app/og-image-cache/'.$prefix);
    }

    private function safeDirectory(string $directory): bool
    {
        return ! is_link(dirname($directory)) && ! is_link($directory);
    }

    /** @return resource|null */
    private function lock(string $directory, int $operation)
    {
        $path = $directory.'/.lock';
        $lock = is_link($path) ? false : @fopen($path, 'c');
        if ($lock === false) {
            return null;
        }
        if (! flock($lock, $operation)) {
            fclose($lock);

            return null;
        }

        return $lock;
    }

    private function cached(string $path, bool $refresh = false): bool
    {
        $stat = $this->regularFileStat($path);
        if ($stat === null || $stat['size'] === 0) {
            return false;
        }
        $due = $stat['mtime'] <= time() - self::REFRESH_AFTER;
        $dimensions = $due && ! $refresh ? false : @getimagesize($path);
        if ($dimensions === false || $dimensions[0] !== self::WIDTH || $dimensions[1] !== self::HEIGHT
            || $dimensions[2] !== IMAGETYPE_JPEG) {
            return false;
        }

        return ! $due || @touch($path);
    }

    /** @param array{string, string} $identity */
    private function generate(string $source, array $identity, string $destination): ?string
    {
        [$path, $version] = $identity;
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            return null;
        }

        try {
            if ($this->fileVersion($path, fstat($stream)) !== $version) {
                return null;
            }

            $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
            if (! is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_BYTES
                || $this->fileVersion($path, fstat($stream)) !== $version) {
                return null;
            }

            $dimensions = @getimagesizefromstring($bytes);
            if (! $this->supportedDimensions($dimensions)) {
                return null;
            }
            $image = @imagecreatefromstring($bytes);
            unset($bytes);
            if ($image === false) {
                return null;
            }
            if ($dimensions[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $image = $this->orient($image, $stream);
                if ($image === false) {
                    return null;
                }
            }
            $canvas = $this->compose($image);
            if ($canvas === null) {
                return null;
            }

            $directory = dirname($destination);
            $temporary = @tempnam($directory, '.pending-');
            if ($temporary === false) {
                return null;
            }
            try {
                if (realpath(dirname($temporary)) !== realpath($directory)
                    || ! @imagejpeg($canvas, $temporary, 85) || ! $this->cached($temporary)
                    || $this->fileVersion($path, fstat($stream)) !== $version
                    || $this->sourceIdentity($source) !== $identity || ! @rename($temporary, $destination)) {
                    return null;
                }

                return $destination;
            } finally {
                @unlink($temporary);
            }
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    private function orient(GdImage $image, $stream): GdImage|false
    {
        rewind($stream);
        $metadata = @exif_read_data($stream, 'IFD0', true, false);
        $orientation = (int) ($metadata['IFD0']['Orientation'] ?? 1);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    private function compose(GdImage $image): ?GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $blur = imagecreatetruecolor(120, 63);
        if ($canvas === false || $blur === false) {
            return null;
        }

        // Crop only the background. Blurring a small version produces a soft fill
        // without filtering the full-size canvas.
        $cropWidth = min($width, max(1, (int) round($height * self::WIDTH / self::HEIGHT)));
        $cropHeight = min($height, max(1, (int) round($width * self::HEIGHT / self::WIDTH)));
        imagefill($blur, 0, 0, imagecolorallocate($blur, 255, 255, 255));
        $cropX = intdiv($width - $cropWidth, 2);
        $cropY = intdiv($height - $cropHeight, 2);
        imagecopyresampled($blur, $image, 0, 0, $cropX, $cropY, imagesx($blur), imagesy($blur), $cropWidth, $cropHeight);
        for ($pass = 0; $pass < 8; $pass++) {
            imagefilter($blur, IMG_FILTER_GAUSSIAN_BLUR);
        }
        imagecopyresampled($canvas, $blur, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, imagesx($blur), imagesy($blur));

        $scale = min(self::WIDTH / $width, self::HEIGHT / $height);
        $fitWidth = max(1, (int) round($width * $scale));
        $fitHeight = max(1, (int) round($height * $scale));
        $left = intdiv(self::WIDTH - $fitWidth, 2);
        $top = intdiv(self::HEIGHT - $fitHeight, 2);
        imagecopyresampled($canvas, $image, $left, $top, 0, 0, $fitWidth, $fitHeight, $width, $height);

        return $canvas;
    }
}
