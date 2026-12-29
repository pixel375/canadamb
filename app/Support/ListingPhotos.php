<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ListingPhotos
{
    private const PRIVATE_DIRECTORIES = [
        'property-drafts', 'business-media', 'member-avatars', 'discussion-photos', OgFallbackImages::DIRECTORY,
    ];

    private static function safeDirectory(string $diskName, string $directory): bool
    {
        if (config('filesystems.disks.'.$diskName.'.driver') !== 'local') {
            return false;
        }
        if ($directory === 'attachments') {
            return $diskName === MessageAttachments::DISK && MessageAttachments::safeDirectory();
        }
        if ($directory !== 'listings' && ($diskName !== 'local' || ! in_array($directory, self::PRIVATE_DIRECTORIES, true))) {
            return false;
        }
        $disk = Storage::disk($diskName);
        // The shared storage/app parent link is intentional.
        $root = rtrim($disk->path(''), DIRECTORY_SEPARATOR);
        foreach ([$root, $disk->path($directory)] as $folder) {
            if (is_link($folder) || (file_exists($folder) && ! is_dir($folder))) {
                return false;
            }
        }

        return true;
    }

    private static function validPath(string $directory, string $path, bool $thumbnail): bool
    {
        $suffix = $thumbnail ? '-preview' : '';

        return (bool) preg_match('~^'.preg_quote($directory, '~').'/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}'.$suffix.'[.]webp$~D', $path);
    }

    public static function readablePath(string $diskName, string $directory, string $path, bool $thumbnail): bool
    {
        if (! self::safeDirectory($diskName, $directory) || ! self::validPath($directory, $path, $thumbnail)) {
            return false;
        }
        $file = Storage::disk($diskName)->path($path);

        return is_file($file) && ! is_link($file);
    }

    public function store(array $files, string $directory = 'listings', ?string $disk = null): array
    {
        if ($files === []) {
            return [];
        }
        $disk ??= config('network.media_disk');
        $field = in_array($directory, ['attachments', 'business-media', 'member-avatars', OgFallbackImages::DIRECTORY], true) ? 'photo' : 'photos';
        if (! self::safeDirectory($disk, $directory)) {
            throw ValidationException::withMessages([$field => 'Photo storage is temporarily unavailable.']);
        }
        $paths = [];
        try {
            foreach ($files as $index => $file) {
                $id = Str::uuid()->toString();
                $paths[] = [
                    'image_path' => "$directory/$id.webp",
                    ...($directory === OgFallbackImages::DIRECTORY ? [] : ['thumbnail_path' => "$directory/$id-preview.webp"]),
                    'position' => $index,
                ];
                $image = $this->decode($file);
                $this->write($image, $paths[$index]['image_path'], $directory === 'member-avatars' ? 480 : 1600, $disk);
                if (isset($paths[$index]['thumbnail_path'])) {
                    $this->write($image, $paths[$index]['thumbnail_path'], $directory === 'member-avatars' ? 192 : 480, $disk);
                }
            }
        } catch (Throwable $exception) {
            $this->delete($paths, $disk, $directory);
            if ($exception instanceof ValidationException && $field !== 'photos') {
                throw ValidationException::withMessages([$field => $exception->validator->errors()->first()]);
            }
            if ($exception instanceof RuntimeException) {
                report($exception);
                throw ValidationException::withMessages([$field => 'Could not save the photo. Please select it again and retry.']);
            }
            throw $exception;
        }

        return $paths;
    }

    public function delete(array $paths, ?string $disk = null, string $directory = 'listings'): void
    {
        if ($paths === []) {
            return;
        }
        $disk ??= config('network.media_disk');
        foreach ($paths as $photo) {
            foreach (['image_path' => false, 'thumbnail_path' => true] as $key => $thumbnail) {
                $path = $photo[$key] ?? null;
                if (is_string($path) && self::readablePath($disk, $directory, $path, $thumbnail)) {
                    try {
                        if (! Storage::disk($disk)->delete($path)) {
                            report(new RuntimeException('Could not remove a generated photo file.'));
                        }
                    } catch (RuntimeException $exception) {
                        // Preserve the original submission failure or committed update.
                        // The existing media inventory can identify leftover files.
                        report($exception);
                    }
                }
            }
        }
    }

    private function decode(UploadedFile $file): GdImage
    {
        $path = $file->getRealPath();
        $dimensions = $path ? @getimagesize($path) : false;
        if (! $dimensions || $dimensions[0] * $dimensions[1] > 16_000_000) {
            throw ValidationException::withMessages(['photos' => 'Each photo must be below 16 megapixels.']);
        }
        $image = match ($dimensions[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        if (! $image) {
            throw ValidationException::withMessages(['photos' => 'Upload a readable JPEG, PNG or WebP photo.']);
        }

        // Re-encoding strips metadata, so apply JPEG orientation before resizing.
        // EXIF is optional on shared hosting; ordinary JPEG decoding still works.
        if ($dimensions[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $metadata = @exif_read_data($path, 'IFD0', true, false);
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
            if ($angle !== 0) {
                $rotated = imagerotate($image, $angle, 0);
                if (! $rotated) {
                    throw ValidationException::withMessages(['photos' => 'Could not orient the uploaded photo.']);
                }
                $image = $rotated;
            }
        }

        return $image;
    }

    private function write(GdImage $image, string $path, int $limit, ?string $disk): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $limit / max($width, $height));
        $canvas = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, imagesx($canvas), imagesy($canvas), $width, $height);
        $stream = fopen('php://temp', 'w+b');
        try {
            if (! imagewebp($canvas, $stream, 84) || ftell($stream) === 0) {
                throw new RuntimeException('Could not encode the listing photo.');
            }
            rewind($stream);
            $disk ??= config('network.media_disk');
            if (! self::safeDirectory($disk, dirname($path)) || is_link(Storage::disk($disk)->path($path))
                || ! Storage::disk($disk)->put($path, $stream)) {
                throw new RuntimeException('Could not store the listing photo.');
            }
        } finally {
            fclose($stream);
        }
    }
}
