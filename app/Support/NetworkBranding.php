<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class NetworkBranding
{
    private const DIRECTORY = 'network-branding';

    private static function directory(): ?string
    {
        if (config('filesystems.disks.local.driver') !== 'local') {
            return null;
        }
        $root = rtrim(Storage::disk('local')->path(''), DIRECTORY_SEPARATOR);
        $directory = $root.DIRECTORY_SEPARATOR.self::DIRECTORY;
        foreach ([$root, $directory] as $path) {
            if (is_link($path) || (file_exists($path) && ! is_dir($path))) {
                return null;
            }
        }

        return $directory;
    }

    public static function storeHeader(UploadedFile $file): string
    {
        return self::store($file, false);
    }

    public static function storeIcon(UploadedFile $file): string
    {
        return self::store($file, true);
    }

    private static function store(UploadedFile $file, bool $icon): string
    {
        $field = $icon ? 'icon_master' : 'header_logo';
        $path = $file->getRealPath();
        $dimensions = $path ? @getimagesize($path) : false;
        if (! $dimensions || $dimensions[2] !== IMAGETYPE_PNG || $dimensions[0] < 32 || $dimensions[1] < 32
            || $dimensions[0] > 2048 || $dimensions[1] > 2048 || $file->getSize() > 4_194_304) {
            throw ValidationException::withMessages([$field => 'Upload a PNG between 32 and 2048 pixels per side, up to 4 MB.']);
        }
        if ($icon && ($dimensions[0] !== $dimensions[1] || $dimensions[0] < 128)) {
            throw ValidationException::withMessages([$field => 'Choose a square PNG of at least 128 × 128 pixels. 512 pixels or larger is recommended.']);
        }
        $image = @imagecreatefrompng($path);
        if ($image === false) {
            throw ValidationException::withMessages([$field => 'The PNG could not be decoded.']);
        }
        $scale = min(1, 512 / max(imagesx($image), imagesy($image)));
        $canvas = imagecreatetruecolor((int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale));
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, imagesx($canvas), imagesy($canvas), imagesx($image), imagesy($image));
        ob_start();
        $encoded = imagepng($canvas, null, 9);
        $bytes = ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($image);
        $directory = self::directory();
        if (! $encoded || ! is_string($bytes) || $bytes === '' || $directory === null
            || (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory))
            || self::directory() === null) {
            throw ValidationException::withMessages([$field => 'Branding storage is temporarily unavailable.']);
        }
        $hash = hash('sha256', $bytes);
        $target = $directory.DIRECTORY_SEPARATOR.$hash.'.png';
        if (self::readHeader($hash) !== null) {
            return $hash;
        }
        if (file_exists($target) || is_link($target)) {
            throw ValidationException::withMessages([$field => 'Branding storage is temporarily unavailable.']);
        }
        $temporary = tempnam($directory, '.upload-');
        if ($temporary === false) {
            throw ValidationException::withMessages([$field => 'Could not save the logo.']);
        }
        try {
            if (file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes) || ! @rename($temporary, $target)) {
                throw ValidationException::withMessages([$field => 'Could not save the logo.']);
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        return $hash;
    }

    public static function readHeader(mixed $hash): ?string
    {
        $directory = self::directory();
        if ($directory === null || ! is_string($hash) || ! preg_match('/^[a-f0-9]{64}$/D', $hash)) {
            return null;
        }
        $path = $directory.DIRECTORY_SEPARATOR.$hash.'.png';
        if (! is_file($path) || is_link($path) || filesize($path) > 2_000_000) {
            return null;
        }
        $bytes = @file_get_contents($path, false, null, 0, 2_000_001);

        return is_string($bytes) && hash_equals($hash, hash('sha256', $bytes)) ? $bytes : null;
    }

    public static function iconBackground(array $settings): string
    {
        $color = $settings['icon_background'] ?? null;

        return is_string($color) && preg_match('/^#[a-fA-F0-9]{6}$/D', $color) ? $color : '#112339';
    }

    public static function iconVersion(array $settings): string
    {
        $hash = $settings['icon_master'] ?? null;

        return self::readHeader($hash) === null ? '2' : hash('sha256', $hash.self::iconBackground($settings));
    }

    public static function iconBytes(array $settings, int $size, bool $maskable = false): ?string
    {
        if (! in_array($size, [32, 180, 192, 512], true)) {
            return null;
        }
        $bytes = self::readHeader($settings['icon_master'] ?? null);
        $source = $bytes === null ? false : @imagecreatefromstring($bytes);
        if ($source === false || imagesx($source) !== imagesy($source)) {
            return null;
        }
        $canvas = imagecreatetruecolor($size, $size);
        if ($maskable || $size === 180) {
            $hex = substr(self::iconBackground($settings), 1);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))));
        } else {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        }
        // A square occupying 56% of the canvas fits entirely within the
        // maskable safe circle (80% of the canvas diameter).
        $side = $maskable ? (int) floor($size * .56) : $size;
        $offset = (int) floor(($size - $side) / 2);
        imagecopyresampled($canvas, $source, $offset, $offset, 0, 0, $side, $side, imagesx($source), imagesy($source));
        ob_start();
        $encoded = imagepng($canvas, null, 9);
        $result = ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($source);

        return $encoded && is_string($result) && $result !== '' ? $result : null;
    }

    public static function headerUrl(array $settings): ?string
    {
        $hash = $settings['header_logo'] ?? null;

        return self::readHeader($hash) === null ? null : '/branding/header.png?v='.$hash;
    }
}
