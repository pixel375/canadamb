<?php

namespace App\Support;

use FilesystemIterator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use ZipArchive;

final class MessageDocuments
{
    public const MAX_BYTES = 4 * 1024 * 1024;

    private const PREFIX = "\x1Edocument:";

    private const TYPES = [
        'pdf' => 'application/pdf', 'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt' => 'application/vnd.oasis.opendocument.text', 'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation', 'rtf' => 'application/rtf', 'csv' => 'text/csv',
    ];

    public static function enabled(): bool
    {
        return (bool) config('network.message_documents') && Schema::hasTable('message_documents');
    }

    public static function inspect(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $content = $file->isValid() && $file->getSize() <= self::MAX_BYTES
            ? file_get_contents($file->getPathname(), false, null, 0, self::MAX_BYTES + 1) : false;
        if (! is_string($content) || $content === '' || strlen($content) > self::MAX_BYTES) {
            self::invalid();
        }
        $mime = $file->getMimeType();
        if ($extension === 'txt') {
            // Preserve existing plain-text records and the original text limit.
            if ($mime !== 'text/plain' || strlen($content) > 60_000 || ! self::plainText($content)) {
                self::invalid();
            }

            return ['content' => $content, 'bytes' => strlen($content), 'sha256' => hash('sha256', $content), 'created_at' => now()];
        }

        $valid = match ($extension) {
            'pdf' => $mime === 'application/pdf' && str_starts_with($content, '%PDF-'),
            'doc', 'xls', 'ppt' => str_starts_with($content, hex2bin('d0cf11e0a1b11ae1'))
                && in_array($mime, [self::TYPES[$extension], 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'], true),
            'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp' => self::officeZip($file, $extension),
            'rtf' => str_starts_with($content, '{\\rtf') && in_array($mime, ['text/rtf', 'application/rtf'], true)
                && ! preg_match('/\\\\(?:object|objdata|objemb|objlink)\b/i', $content),
            'csv' => in_array($mime, ['text/plain', 'text/csv', 'application/csv'], true) && self::plainText($content),
            default => false,
        };
        if (! $valid || ! self::safeDirectory()) {
            self::invalid();
        }
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($file->getClientOriginalName()));
        $name = substr(pathinfo($name, PATHINFO_FILENAME), 0, 100).'.'.$extension;
        $path = 'documents/'.Str::uuid().'.bin';

        return ['content' => self::PREFIX.json_encode(['path' => $path, 'name' => $name, 'extension' => $extension], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'bytes' => strlen($content), 'sha256' => hash('sha256', $content), 'created_at' => now(), 'payload' => $content];
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['document' => 'Choose a valid PDF, Word, Excel, PowerPoint, OpenDocument, RTF, CSV or text file up to 4 MB (plain text up to 60 KB).']);
    }

    private static function plainText(string $content): bool
    {
        return mb_check_encoding($content, 'UTF-8')
            && ! preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{0080}-\x{009F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $content)
            && ! preg_match('/<\?(?:php|=)|<\s*(?:script|html|svg|iframe|object)\b|<!doctype\s+html/i', $content);
    }

    private static function officeZip(UploadedFile $file, string $extension): bool
    {
        if (! class_exists(ZipArchive::class)) {
            return false;
        }
        $archive = new ZipArchive;
        if ($archive->open($file->getPathname(), ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            return false;
        }
        try {
            if ($archive->numFiles > 1000) {
                return false;
            }
            $total = 0;
            $entries = [];
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                if (! $entry || ($entry['encryption_method'] ?? 0) !== 0
                    || preg_match('~(?:^|/)\.\.(?:/|$)|^/|\\\\|vbaProject\.bin|activeX/|embeddings/|Scripts/~i', $entry['name'])) {
                    return false;
                }
                $name = strtolower($entry['name']);
                if (isset($entries[$name]) || preg_match('/[\x00-\x1f\x7f]|^[a-z]:/i', $name)) {
                    return false;
                }
                $entries[$name] = $entry['size'];
                $total += $entry['size'];
                if ($total > 40 * 1024 * 1024) {
                    return false;
                }
            }

            $hasPart = fn (string $name): bool => $archive->locateName($name) !== false && ($entries[strtolower($name)] ?? 0) > 0;

            return match ($extension) {
                'docx' => $hasPart('[Content_Types].xml') && $hasPart('word/document.xml'),
                'xlsx' => $hasPart('[Content_Types].xml') && $hasPart('xl/workbook.xml'),
                'pptx' => $hasPart('[Content_Types].xml') && $hasPart('ppt/presentation.xml'),
                default => $archive->getFromName('mimetype', 128) === self::TYPES[$extension] && $hasPart('content.xml'),
            };
        } finally {
            $archive->close();
        }
    }

    private static function metadata(string $content): ?array
    {
        if (! str_starts_with($content, self::PREFIX)) {
            return null;
        }
        $data = json_decode(substr($content, strlen(self::PREFIX)), true);
        abort_unless(is_array($data) && is_string($data['path'] ?? null) && self::validPath($data['path'])
            && isset(self::TYPES[$data['extension'] ?? '']) && is_string($data['name'] ?? null)
            && preg_match('/^[A-Za-z0-9._ -]{1,110}$/D', $data['name']), 404);

        return $data;
    }

    private static function safeDirectory(): bool
    {
        $path = Storage::disk(MessageAttachments::DISK)->path('documents');

        return MessageAttachments::safeDirectory() && ! is_link($path) && (! file_exists($path) || is_dir($path));
    }

    private static function validPath(string $path): bool
    {
        return (bool) preg_match('~^documents/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.bin$~D', $path);
    }

    public static function store(array &$document): ?string
    {
        if (! isset($document['payload'])) {
            return null;
        }
        $path = self::metadata($document['content'])['path'];
        $disk = Storage::disk(MessageAttachments::DISK);
        if (! self::safeDirectory()) {
            self::invalid();
        }
        try {
            $stored = $disk->put($path, $document['payload']);
        } catch (FilesystemException) {
            $stored = false;
        }
        if (! $stored) {
            try {
                self::discard($path);
            } catch (FilesystemException) {
                // The existing orphan cleanup can retry this private file later.
            }
            throw ValidationException::withMessages(['document' => 'Could not store the document. Try again.']);
        }
        unset($document['payload']);

        return $path;
    }

    public static function discard(?string $path): void
    {
        if ($path && self::validPath($path) && self::safeDirectory()) {
            Storage::disk(MessageAttachments::DISK)->delete($path);
        }
    }

    public static function download(object $document, bool $report = false)
    {
        $metadata = self::metadata($document->content);
        $content = $document->content;
        $type = 'text/plain; charset=utf-8';
        $name = $report ? 'reported-document.txt' : 'canadamb-document.txt';
        if ($metadata) {
            $disk = Storage::disk(MessageAttachments::DISK);
            $path = $disk->path($metadata['path']);
            abort_unless(self::safeDirectory() && is_file($path) && ! is_link($path)
                && filesize($path) === (int) $document->bytes && $document->bytes <= self::MAX_BYTES, 404);
            $content = file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
            $type = self::TYPES[$metadata['extension']];
            $name = $metadata['name'];
        }
        abort_unless(is_string($content) && strlen($content) === (int) $document->bytes && hash_equals($document->sha256, hash('sha256', $content)), 404);

        return response($content, 200, [
            'Content-Type' => $type, 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    // Database cascades may remove a metadata row. Remove only old, verified
    // unreferenced private files, never an in-flight upload or a symlink.
    public static function pruneOrphans(): int
    {
        if (! Schema::hasTable('message_documents') || ! self::safeDirectory()) {
            return 0;
        }
        $directory = Storage::disk(MessageAttachments::DISK)->path('documents');
        if (! is_dir($directory)) {
            return 0;
        }
        $removed = 0;
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
            $path = 'documents/'.$file->getFilename();
            if ($file->isFile() && ! $file->isLink() && self::validPath($path) && $file->getMTime() < now()->subDays(2)->timestamp
                && ! DB::table('message_documents')->where('content', 'like', self::PREFIX.'{"path":"'.$path.'",%')->exists()) {
                self::discard($path);
                if (++$removed >= 200) {
                    break;
                }
            }
        }

        return $removed;
    }

    public static function quotaExceeded(int $sender, int $conversation): bool
    {
        // Caller holds the same ordered participant locks used for replies.
        $query = DB::table('message_documents')->join('messages', 'messages.id', '=', 'message_documents.message_id');
        $daily = (clone $query)->where('messages.sender_id', $sender)->where('message_documents.created_at', '>=', now()->subDay());
        $thread = $query->where('messages.conversation_id', $conversation);

        return $daily->lockForUpdate()->limit(10)->pluck('message_documents.id')->count() >= 10
            || $thread->lockForUpdate()->limit(50)->pluck('message_documents.id')->count() >= 50;
    }
}
