<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\Location;
use App\Support\Audit;
use App\Support\BusinessActors;
use App\Support\BusinessDirectory;
use App\Support\BusinessImportMatches;
use App\Support\BusinessMedia;
use App\Support\ListingPhotos;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

class ImportBusinesses extends Command
{
    protected $signature = 'businesses:import {file} {--source=} {--license=} {--url=}
        {--media-directory= : Private directory of independently reviewed local images}
        {--media-author= : Administrator ID that prepared the images and checked reuse rights}
        {--media-reviewer= : Independent administrator ID that approved the images and reuse rights}
        {--media-review-note= : Reference to the recorded independent approval}
        {--dry-run : Validate and simulate without retaining any changes}
        {--pending : Stage new profiles for independent review}';

    protected $description = 'Import pre-reviewed licensed business branches from a private UTF-8 CSV';

    private const PROFILE_FIELDS = ['website', 'phone', 'public_email', 'description', 'hours'];

    private const MEDIA_COLUMNS = ['logo' => 'logo', 'cover' => 'cover', 'image' => 'gallery'];

    public function handle(ListingPhotos $photos): int
    {
        $meta = Validator::make([
            'name' => $this->option('source'), 'license' => $this->option('license'), 'url' => $this->option('url'),
        ], ['name' => 'required|string|max:255', 'license' => 'required|string|max:255', 'url' => 'required|url:https|max:255'])->validate();
        $path = $this->argument('file');
        if (! is_file($path) || ! is_readable($path) || filesize($path) > 1_500_000) {
            $this->error('Select a readable local CSV file under 1.5 MB.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            DB::beginTransaction();
            try {
                $result = $this->import($path, $meta, $photos);
                $this->info('Dry run: no records retained.');

                return $result;
            } finally {
                DB::rollBack();
            }
        }

        return $this->import($path, $meta, $photos);
    }

    private function import(string $path, array $meta, ListingPhotos $photos): int
    {
        $source = DB::transaction(function () use ($meta) {
            DB::table('business_sources')->insertOrIgnore($meta + ['created_at' => now(), 'updated_at' => now()]);
            $source = DB::table('business_sources')->where('name', $meta['name'])->lockForUpdate()->firstOrFail();
            if ($source->url !== $meta['url'] || $source->license !== $meta['license']) {
                throw new RuntimeException('The source URL and license must match the existing source entry.');
            }

            return $source;
        });
        $run = DB::table('business_import_runs')->insertGetId(['source_id' => $source->id, 'status' => 'running', 'created_at' => now(), 'updated_at' => now()]);
        $line = 1;
        $stream = fopen($path, 'rb');
        $storedMedia = [];
        $mediaApproval = null;
        $committed = false;
        try {
            $header = fgetcsv($stream, separator: ',', enclosure: '"', escape: '');
            $columns = ['external_key', 'name', 'category', 'location', 'address', 'website'];
            if (is_array($header)) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
            }
            $optionalColumns = ['business_key', ...array_slice(self::PROFILE_FIELDS, 1), ...array_keys(self::MEDIA_COLUMNS)];
            if (! is_array($header) || array_slice($header, 0, count($columns)) !== $columns
                || count($header) !== count(array_unique($header))
                || array_diff(array_slice($header, count($columns)), $optionalColumns)) {
                throw new RuntimeException('CSV header does not match the import format.');
            }
            [$created, $skipped, $held] = DB::transaction(function () use ($stream, $source, $header, $photos, &$line, &$storedMedia, &$mediaApproval) {
                DB::table('business_sources')->where('id', $source->id)->lockForUpdate()->first();
                $created = $skipped = $held = 0;
                $matching = new BusinessImportMatches;
                $groups = [];
                $businessGroups = [];
                while (($record = fgetcsv($stream, separator: ',', enclosure: '"', escape: '')) !== false) {
                    $line++;
                    if ($record === [null]) {
                        continue;
                    }
                    if ($line > 1001 || count($record) !== count($header)) {
                        throw new RuntimeException('Invalid columns or too many rows.');
                    }
                    $row = Validator::make($this->normalizedRow(array_combine($header, $record)), [
                        'external_key' => 'required|string|max:100', 'name' => 'required|string|max:140',
                        'category' => ['required', Rule::in(array_keys(BusinessDirectory::CATEGORIES))],
                        'location' => 'required|string|max:100', 'address' => 'required|string|max:255', 'website' => 'nullable|url:http,https|max:255',
                        'business_key' => 'nullable|string|max:100', 'phone' => 'nullable|string|max:32',
                        'public_email' => 'nullable|email|max:254', 'description' => 'nullable|string|max:2500',
                        'hours' => 'nullable|string|max:1000', 'logo' => 'nullable|string|max:128',
                        'cover' => 'nullable|string|max:128', 'image' => 'nullable|string|max:128',
                    ])->validate();
                    $location = Location::selectable()->where('slug', $row['location'])->firstOrFail();
                    $distinct = BusinessDirectory::addressKey($row['name'], $row['address']);
                    $key = ($row['business_key'] ?? '') !== '' ? $row['business_key'] : null;
                    $existing = BusinessLocation::where(['source_id' => $source->id, 'external_key' => $row['external_key']])->first();
                    $collision = BusinessLocation::where(['location_id' => $location->id, 'address_key' => $distinct])->first();
                    if ($existing && ((int) $existing->location_id !== (int) $location->id
                        || ($existing->address_key !== $distinct && ! $matching->sameSourceBranch($existing, $row, $location))
                        || ($collision && ! $existing->is($collision)))) {
                        // A reused source key is not an ordinary duplicate. Reject the
                        // entire batch rather than silently hiding a changed branch.
                        throw new RuntimeException('Source branch identifier conflicts with a different location or address.');
                    }
                    if ($existing) {
                        if ($key !== null) {
                            // Explicit groups may only anchor to the same source's exact
                            // existing branch. Never merge claimed or unrelated profiles.
                            $business = Business::lockForUpdate()->findOrFail($existing->business_id);
                            $this->checkGroup($business, $row, (int) $source->id);
                            if (isset($groups[$key]) && $groups[$key] !== $business->id) {
                                throw new RuntimeException('Grouped branches refer to different existing businesses.');
                            }
                            if (isset($businessGroups[$business->id]) && $businessGroups[$business->id] !== $key) {
                                throw new RuntimeException('An existing business cannot anchor two distinct group keys.');
                            }
                            $groups[$key] = $business->id;
                            $businessGroups[$business->id] = $key;
                        }
                        $skipped++;

                        continue;
                    }
                    $matches = $matching->find($row, $location, $key, $businessGroups);
                    if ($collision || $matches) {
                        $references = array_map(fn ($match) => sprintf('business #%d, branch #%d (%s%s)', $match['business'], $match['branch'],
                            implode(', ', $match['signals']), $match['closed'] ? ', closed' : ''), $matches);
                        if ($collision && ! in_array($collision->id, array_column($matches, 'branch'), true)) {
                            $references[] = sprintf('business #%d, branch #%d (existing address)', $collision->business_id, $collision->id);
                        }
                        $this->warn(sprintf('Review row %d [%s] — %s', $line, OutputFormatter::escape($row['external_key']), implode('; ', $references)));
                        $held++;

                        continue;
                    }
                    $media = array_filter(array_intersect_key($row, self::MEDIA_COLUMNS), fn ($value) => $value !== null);
                    if ($key !== null && isset($groups[$key])) {
                        $business = Business::lockForUpdate()->findOrFail($groups[$key]);
                        $this->checkGroup($business, $row, (int) $source->id);
                        if ($media) {
                            throw new RuntimeException('Provide media only on the first row for a new business.');
                        }
                    } else {
                        $business = Business::create([
                            'slug' => BusinessDirectory::slug($row['name']), 'name' => $row['name'], 'category' => $row['category'],
                            'status' => $this->option('pending') ? 'pending' : 'active',
                        ] + array_intersect_key($row, array_flip(self::PROFILE_FIELDS)));
                        foreach ($media as $column => $reference) {
                            if (count($storedMedia) >= 100) {
                                throw new RuntimeException('An import may include up to 100 images.');
                            }
                            $mediaApproval ??= $this->mediaApproval();
                            $this->importMedia($photos, $business->id, $source->id, self::MEDIA_COLUMNS[$column], $reference, $mediaApproval, $storedMedia);
                        }
                        if ($key !== null) {
                            $groups[$key] = $business->id;
                            $businessGroups[$business->id] = $key;
                        }
                    }
                    $branch = $business->locations()->create([
                        'location_id' => $location->id, 'address' => $row['address'], 'address_key' => $distinct,
                        'external_key' => $row['external_key'], 'source_id' => $source->id,
                        'location_status' => 'imported_address', 'imported_at' => now(),
                    ]);
                    $matching->remember($business, $branch, $location);
                    $created++;
                }

                if ($created + $skipped + $held === 0) {
                    throw new RuntimeException('No business records were supplied.');
                }

                return [$created, $skipped, $held];
            });
            $committed = ! $this->option('dry-run');
        } catch (Throwable $exception) {
            DB::table('business_import_runs')->where('id', $run)->update([
                'status' => 'failed', 'error' => "Row $line: ".$exception::class, 'updated_at' => now(),
            ]);
            $this->error("Import failed on row $line. No business changes were committed.");

            return self::FAILURE;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (! $committed) {
                $photos->delete($storedMedia, 'local', 'business-media');
            }
        }

        DB::table('business_import_runs')->where('id', $run)->update(['created' => $created, 'skipped' => $skipped + $held, 'status' => 'succeeded', 'updated_at' => now()]);
        $this->info("Created $created branches. Skipped $skipped duplicates.");
        if ($held) {
            $this->warn($held === 1 ? 'Held 1 row for duplicate review.' : "Held $held rows for duplicate review.");
        }

        return self::SUCCESS;
    }

    private function normalizedRow(array $record): array
    {
        foreach ($record as $column => $value) {
            $multiline = in_array($column, ['description', 'hours'], true);
            if ($multiline) {
                $value = str_replace("\r\n", "\n", $value);
            }
            $controlCharacters = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
            if (! mb_check_encoding($value, 'UTF-8') || preg_match($controlCharacters, $value)) {
                throw new RuntimeException('Invalid UTF-8 or control characters in input.');
            }
            $record[$column] = trim($value);
            if ($record[$column] === '') {
                $record[$column] = null;
            }
        }

        return $record;
    }

    private function mediaApproval(): array
    {
        $data = Validator::make([
            'directory' => $this->option('media-directory'),
            'author' => $this->option('media-author'),
            'reviewer' => $this->option('media-reviewer'),
            'note' => $this->option('media-review-note'),
        ], ['directory' => 'required|string', 'author' => 'required|integer|min:1',
            'reviewer' => 'required|integer|min:1', 'note' => 'required|string|min:10|max:1000'])->validate();
        $directory = realpath($data['directory']);
        if ((int) $data['author'] === (int) $data['reviewer']) {
            throw new RuntimeException('Imported media requires an independent reviewer.');
        }
        if (! BusinessMedia::enabled() || $directory === false || ! is_dir($directory)) {
            throw new RuntimeException('Business profile media and a local directory are required for media imports.');
        }
        $data['directory'] = $directory;
        $actors = [(int) $data['author'], (int) $data['reviewer']];
        sort($actors);
        foreach ($actors as $actor) {
            BusinessActors::reviewer($actor);
        }

        return $data;
    }

    private function importMedia(ListingPhotos $photos, int $business, int $source, string $kind, string $reference, array $approval, array &$stored): void
    {
        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*\.(?:jpe?g|png|webp)$/iD', $reference)) {
            throw new RuntimeException('Media references must be local image filenames.');
        }
        $path = $approval['directory'].DIRECTORY_SEPARATOR.$reference;
        if (is_link($path) || ! is_file($path) || ! is_readable($path) || filesize($path) > 8 * 1024 * 1024) {
            throw new RuntimeException('Media reference does not identify a readable local image under 8 MB.');
        }
        $photo = $photos->store([new UploadedFile($path, $reference, test: true)], 'business-media', 'local')[0];
        $stored[] = $photo;
        $disk = Storage::disk('local');
        $imageHash = hash_file('sha256', $disk->path($photo['image_path']));
        $thumbnailHash = hash_file('sha256', $disk->path($photo['thumbnail_path']));
        if ($imageHash === false || $thumbnailHash === false) {
            throw new RuntimeException('Could not verify stored media.');
        }
        $media = DB::table('business_profile_media')->insertGetId([
            'business_id' => $business, 'author_id' => $approval['author'], 'reviewer_id' => $approval['reviewer'],
            'kind' => $kind, 'status' => 'approved', 'review_note' => $approval['note'],
            'image_path' => $photo['image_path'], 'thumbnail_path' => $photo['thumbnail_path'],
            'image_sha256' => $imageHash, 'thumbnail_sha256' => $thumbnailHash,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::record('business.media-imported', (int) $approval['author'], context: [
            'business' => $business, 'media' => $media, 'source' => $source, 'reviewer' => (int) $approval['reviewer'],
        ]);
    }

    private function checkGroup(Business $business, array $row, int $source): void
    {
        if ($business->members()->exists() || $business->name !== $row['name'] || $business->category !== $row['category']
            || $business->website !== $row['website'] || ! in_array($business->status, ['active', 'pending'], true)
            || $business->locations()->where(fn ($query) => $query->whereNull('source_id')->orWhere('source_id', '!=', $source)->orWhere('location_status', 'closed'))->exists()) {
            throw new RuntimeException('Grouped profile requires manual reconciliation.');
        }
        foreach (array_slice(self::PROFILE_FIELDS, 1) as $field) {
            if (isset($row[$field]) && $row[$field] !== $business->$field) {
                throw new RuntimeException('Grouped profile requires manual reconciliation.');
            }
        }
        if ($this->option('pending') && $business->status !== 'pending') {
            throw new RuntimeException('Pending import cannot add branches to a public profile.');
        }
    }
}
