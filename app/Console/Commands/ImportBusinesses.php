<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\Location;
use App\Support\BusinessDirectory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class ImportBusinesses extends Command
{
    protected $signature = 'businesses:import {file} {--source=} {--license=} {--url=} {--dry-run : Validate and simulate without retaining any changes} {--pending : Stage new profiles for independent review}';

    protected $description = 'Import pre-reviewed licensed business branches from a private UTF-8 CSV';

    public function handle(): int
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
                $result = $this->import($path, $meta);
                $this->info('Dry run: no records retained.');

                return $result;
            } finally {
                DB::rollBack();
            }
        }

        return $this->import($path, $meta);
    }

    private function import(string $path, array $meta): int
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
        try {
            $header = fgetcsv($stream, separator: ',', enclosure: '"', escape: '');
            $columns = ['external_key', 'name', 'category', 'location', 'address', 'website'];
            if (is_array($header)) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
            }
            if ($header === [...$columns, 'business_key']) {
                $columns[] = 'business_key';
            }
            if ($header !== $columns) {
                throw new RuntimeException('CSV header does not match the import format.');
            }
            [$created, $skipped] = DB::transaction(function () use ($stream, $source, $columns, &$line) {
                DB::table('business_sources')->where('id', $source->id)->lockForUpdate()->first();
                $created = $skipped = 0;
                $groups = [];
                $businessGroups = [];
                while (($record = fgetcsv($stream, separator: ',', enclosure: '"', escape: '')) !== false) {
                    $line++;
                    if ($record === [null]) {
                        continue;
                    }
                    if ($line > 1001 || count($record) !== count($columns)) {
                        throw new RuntimeException('Invalid columns or too many rows.');
                    }
                    foreach ($record as $value) {
                        if (! mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                            throw new RuntimeException('Invalid UTF-8 or control characters in input.');
                        }
                    }
                    $row = Validator::make(array_combine($columns, array_map(trim(...), $record)), [
                        'external_key' => 'required|string|max:100', 'name' => 'required|string|max:140',
                        'category' => ['required', Rule::in(array_keys(BusinessDirectory::CATEGORIES))],
                        'location' => 'required|string|max:100', 'address' => 'required|string|max:255', 'website' => 'nullable|url:http,https|max:255',
                        'business_key' => 'nullable|string|max:100',
                    ])->validate();
                    $location = Location::selectable()->where('slug', $row['location'])->firstOrFail();
                    $distinct = BusinessDirectory::addressKey($row['name'], $row['address']);
                    $key = ($row['business_key'] ?? '') !== '' ? $row['business_key'] : null;
                    $existing = BusinessLocation::where(['source_id' => $source->id, 'external_key' => $row['external_key']])->first();
                    $collision = BusinessLocation::where(['location_id' => $location->id, 'address_key' => $distinct])->first();
                    if ($existing && ((int) $existing->location_id !== (int) $location->id || $existing->address_key !== $distinct
                        || ($collision && ! $existing->is($collision)))) {
                        // A reused source key is not an ordinary duplicate. Reject the
                        // entire batch rather than silently hiding a changed branch.
                        throw new RuntimeException('Source branch identifier conflicts with a different location or address.');
                    }
                    if ($existing || $collision) {
                        if ($key !== null) {
                            // Explicit groups may only anchor to the same source's exact
                            // existing branch. Never merge claimed or unrelated profiles.
                            if (! $existing || (int) $existing->location_id !== (int) $location->id || $existing->address_key !== $distinct) {
                                throw new RuntimeException('Grouped branch conflicts with an existing record.');
                            }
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
                    if ($key !== null && isset($groups[$key])) {
                        $business = Business::lockForUpdate()->findOrFail($groups[$key]);
                        $this->checkGroup($business, $row, (int) $source->id);
                    } else {
                        $business = Business::create([
                            'slug' => BusinessDirectory::slug($row['name']), 'name' => $row['name'], 'category' => $row['category'],
                            'website' => $row['website'] ?: null, 'status' => $this->option('pending') ? 'pending' : 'active',
                        ]);
                        if ($key !== null) {
                            $groups[$key] = $business->id;
                            $businessGroups[$business->id] = $key;
                        }
                    }
                    $business->locations()->create([
                        'location_id' => $location->id, 'address' => $row['address'], 'address_key' => $distinct,
                        'external_key' => $row['external_key'], 'source_id' => $source->id,
                        'location_status' => 'imported_address', 'imported_at' => now(),
                    ]);
                    $created++;
                }

                if ($created + $skipped === 0) {
                    throw new RuntimeException('No business records were supplied.');
                }

                return [$created, $skipped];
            });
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
        }

        DB::table('business_import_runs')->where('id', $run)->update(compact('created', 'skipped') + ['status' => 'succeeded', 'updated_at' => now()]);
        $this->info("Created $created branches. Skipped $skipped duplicates.");

        return self::SUCCESS;
    }

    private function checkGroup(Business $business, array $row, int $source): void
    {
        if ($business->members()->exists() || $business->name !== $row['name'] || $business->category !== $row['category']
            || $business->website !== ($row['website'] ?: null) || ! in_array($business->status, ['active', 'pending'], true)
            || $business->locations()->where(fn ($query) => $query->whereNull('source_id')->orWhere('source_id', '!=', $source)->orWhere('location_status', 'closed'))->exists()) {
            throw new RuntimeException('Grouped profile requires manual reconciliation.');
        }
        if ($this->option('pending') && $business->status !== 'pending') {
            throw new RuntimeException('Pending import cannot add branches to a public profile.');
        }
    }
}
