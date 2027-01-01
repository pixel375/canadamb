<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Support\Audit;
use App\Support\BusinessActors;
use App\Support\BusinessMedia;
use App\Support\ListingPhotos;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class StageBusinessLogos extends Command
{
    protected $signature = 'businesses:stage-logos {file : Approved-source logo manifest CSV}
        {--media-directory= : Private directory of reviewed images}
        {--admin= : Authorized network administrator ID}
        {--dry-run : Validate images and current eligibility without staging}';

    protected $description = 'Stage up to 100 rights-documented logos for existing imported businesses';

    public function handle(ListingPhotos $photos): int
    {
        $stored = [];
        try {
            $admin = Validator::make(['admin' => $this->option('admin')], ['admin' => 'required|integer|min:1'])->validate()['admin'];
            abort_unless(BusinessMedia::enabled(), 409, 'Business media is unavailable.');
            BusinessActors::reviewer((int) $admin);

            $directory = realpath($this->option('media-directory') ?? '');
            if (! $this->option('media-directory') || $directory === false || ! is_dir($directory)) {
                throw new RuntimeException('Choose a private media directory.');
            }

            $manifest = $this->manifest($this->argument('file'));
            $eligible = BusinessMedia::logoCandidates()->whereKey(array_keys($manifest))->pluck('id')->flip();
            foreach ($manifest as $id => $row) {
                if (! $eligible->has($id)) {
                    $this->warn("Skipped business $id because it is unavailable or has a logo history.");

                    continue;
                }
                $path = $directory.DIRECTORY_SEPARATOR.$row['filename'];
                if (is_link($path) || ! is_file($path) || ! is_readable($path) || filesize($path) > 8 * 1024 * 1024) {
                    throw new RuntimeException("Business $id requires a readable local image under 8 MiB.");
                }
                $stored[$id] = $photos->store([new UploadedFile($path, $row['filename'], test: true)], 'business-media', 'local')[0];
            }

            if ($this->option('dry-run') || $stored === []) {
                $this->info(count($stored).' eligible logos. No media rows retained.');

                return self::SUCCESS;
            }

            $batch = (string) Str::uuid();
            $saved = DB::transaction(function () use ($stored, $manifest, $admin, $batch) {
                $saved = [];
                foreach ($stored as $id => $paths) {
                    $business = Business::lockForUpdate()->find($id);
                    BusinessActors::reviewer((int) $admin);
                    if (! $business || ! BusinessMedia::logoCandidates()->whereKey($id)->exists()) {
                        continue;
                    }
                    $media = BusinessMedia::reviewQueue()->where('business_id', $id);
                    if ((clone $media)->count() >= 30 || $media->where('status', 'pending')->count() >= 6) {
                        continue;
                    }
                    $row = $manifest[$id];
                    $mediaId = BusinessMedia::reviewQueue()->insertGetId([
                        'business_id' => $id, 'author_id' => $admin, 'kind' => 'logo', 'status' => 'pending',
                        'created_at' => now(), 'updated_at' => now(),
                    ] + BusinessMedia::fileAttributes($paths));
                    Audit::record(BusinessMedia::LOGO_STAGED, (int) $admin, context: [
                        'business' => $id, 'media' => $mediaId, 'batch' => $batch, 'provider' => $row['provider'],
                        'source_url' => $row['source_url'], 'rights_reference' => $row['rights_reference'], 'rights_policy_version' => 1,
                    ]);
                    $saved[] = $id;
                }

                return $saved;
            });

            foreach ($saved as $id) {
                unset($stored[$id]);
            }
            $this->info(count($saved).' logos staged. '.(count($manifest) - count($saved)).' skipped.');
            if ($saved) {
                $this->info('/admin/business-media?logo_batch='.$batch);
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception instanceof RuntimeException ? $exception->getMessage() : 'Logo staging failed.');

            return self::FAILURE;
        } finally {
            $photos->delete($stored, 'local', 'business-media');
        }
    }

    private function manifest(string $file): array
    {
        if (! is_file($file) || ! is_readable($file) || filesize($file) > 200_000) {
            throw new RuntimeException('Choose a readable logo CSV under 200 KB.');
        }

        $stream = fopen($file, 'rb');
        try {
            $header = ['business_id', 'filename', 'provider', 'source_url', 'rights_reference'];
            if (fgetcsv($stream, escape: '') !== $header) {
                throw new RuntimeException('Logo CSV columns must be '.implode(',', $header).'.');
            }
            $manifest = [];
            while (($values = fgetcsv($stream, escape: '')) !== false) {
                if (count($values) !== count($header) || count($manifest) >= 100) {
                    throw new RuntimeException('Supply up to 100 complete logo rows.');
                }
                $row = Validator::make(array_map('trim', array_combine($header, $values)), [
                    'business_id' => 'required|integer|min:1',
                    'filename' => ['required', 'string', 'max:128', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9._-]*\.(?:jpe?g|png|webp)$/iD'],
                    'provider' => 'required|in:official,logo.dev',
                    'source_url' => 'required|url:https|max:1000',
                    'rights_reference' => 'required|string|min:12|max:600',
                ])->validate();
                $parts = parse_url($row['source_url']);
                if (isset($manifest[$row['business_id']]) || isset($parts['user']) || isset($parts['pass'])
                    || ($parts['host'] ?? '') === 'img.logo.dev') {
                    throw new RuntimeException('Use one row per business and a durable source URL without account credentials or signed Logo.dev downloads.');
                }
                $manifest[$row['business_id']] = $row;
            }
        } finally {
            fclose($stream);
        }
        if (! $manifest) {
            throw new RuntimeException('Supply at least one logo row.');
        }
        ksort($manifest);

        return $manifest;
    }
}
