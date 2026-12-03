<?php

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ImportManitobaPlaces extends Command
{
    protected $signature = 'locations:import-cgn {file} {--apply : Import explicitly reviewed identifiers} {--selection= : Local JSON manifest bound to the CSV SHA-256} {--review-output= : Write a new local JSON candidate review file without applying} {--rehearsal-only : Permit full import in a disposable testing environment only}';

    protected $description = 'Validate or import a reviewed English Manitoba CGNDB CSV';

    private const TYPES = [
        'City' => 'city', 'Town' => 'town', 'Village' => 'village', 'Community' => 'rural community',
        'Northern Community' => 'northern community', 'Urban Community' => 'urban community',
        'Locality' => 'rural locality', 'Hamlet' => 'hamlet', 'Local Urban District' => 'local urban district',
        'Rural Municipality' => 'rural municipality', 'Local Government District' => 'local government district',
        'First Nation Administrative Location' => 'First Nation administrative location', 'Indian Reserve' => 'First Nation reserve',
        'Settlement' => 'settlement',
    ];

    // Review classifications are not publication decisions. A reserve or
    // administrative record may correspond to an inhabited community, but
    // that relationship requires evidence rather than name matching.
    private const ADMINISTRATIVE = ['rural municipality', 'local government district', 'local urban district'];

    private const FIRST_NATION_ADMINISTRATIVE = ['First Nation administrative location', 'First Nation reserve'];

    private const SOURCE = 'Natural Resources Canada · Canadian Geographical Names Database (Manitoba)';

    private const STARTERS = [
        'GADMZ' => 'brandon', 'GAGDE' => 'dauphin', 'GAHPW' => 'elkhorn', 'GAILW' => 'flin-flon',
        'GAWDD' => 'portage-la-prairie', 'GBAML' => 'steinbach', 'GBBRP' => 'thompson',
        'GBCSD' => 'virden', 'GBSLJ' => 'winkler', 'GBEIN' => 'winnipeg',
    ];

    public function handle(): int
    {
        $file = $this->argument('file');
        if (! is_file($file) || ! is_readable($file) || filesize($file) > 15_000_000) {
            $this->error('Provide an extracted local CSV under 15 MB.');

            return self::FAILURE;
        }
        // Parse and hash the same bounded byte snapshot, not two separate
        // reads of a path that could change between review and import.
        $bytes = file_get_contents($file, false, null, 0, 15_000_001);
        if ($bytes === false || strlen($bytes) > 15_000_000) {
            $this->error('The CSV could not be read within the size limit.');

            return self::FAILURE;
        }
        $checksum = hash('sha256', $bytes);
        $stream = fopen('php://temp', 'w+b');
        if (! $stream) {
            $this->error('The CSV snapshot could not be opened.');

            return self::FAILURE;
        }
        try {
            if (fwrite($stream, $bytes) !== strlen($bytes) || ! rewind($stream)) {
                throw new RuntimeException('The CSV snapshot could not be prepared.');
            }
            unset($bytes);
            $rows = $this->read($stream);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            fclose($stream);
        }

        if ($rows === []) {
            $this->error('The CSV contained no eligible Manitoba place records.');

            return self::FAILURE;
        }
        $this->info(count($rows).' eligible Manitoba place records.');
        $this->line('CSV SHA-256: '.$checksum);
        $types = collect($rows)->countBy('type')->sortKeys();
        foreach ($types as $type => $count) {
            $this->line($type.': '.$count);
        }
        if (! $this->option('apply')) {
            $this->reviewInventory($rows);
        }
        try {
            if ($this->option('review-output') !== null && ($this->option('apply') || $this->option('selection') !== null || $this->option('rehearsal-only'))) {
                throw new RuntimeException('Review output is a separate full-source dry run; do not combine with selection or apply.');
            }
            if ($this->option('rehearsal-only')) {
                if (! app()->environment('testing') || $this->option('selection') !== null) {
                    throw new RuntimeException('Full-source rehearsal is restricted to testing and cannot be combined with a reviewed selection.');
                }
            } elseif ($this->option('selection') !== null) {
                $rows = $this->selectedRows($rows, $checksum);
                $this->info(count($rows).' explicitly selected source identifiers.');
            } elseif ($this->option('apply')) {
                throw new RuntimeException('Import requires a reviewed selection manifest bound to this CSV checksum.');
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        if (! $this->option('apply')) {
            try {
                $sourceId = DB::table('location_sources')->where('name', self::SOURCE)->value('id');
                foreach ($rows as $key => $record) {
                    $this->checkCollision($key, $record, $sourceId, false);
                }
                if ($this->option('review-output') !== null) {
                    $this->writeReview($rows, $checksum);
                }
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
            $this->info('Validation only. No records written. Apply only a reviewed selection manifest after approval.');

            return self::SUCCESS;
        }
        try {
            DB::transaction(fn () => $this->persist($rows));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Imported selected places and preserved existing starter location IDs.');

        return self::SUCCESS;
    }

    private function selectedRows(array $rows, string $checksum): array
    {
        $path = $this->option('selection');
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Provide a readable local selection JSON file.');
        }
        $bytes = file_get_contents($path, false, null, 0, 1_000_001);
        if ($bytes === false || strlen($bytes) > 1_000_000) {
            throw new RuntimeException('Selection manifest exceeds the size limit or cannot be read.');
        }
        $selection = json_decode($bytes, true);
        if (! is_array($selection) || count($selection) !== 2
            || ($selection['csv_sha256'] ?? null) !== $checksum
            || ! is_array($selection['ids'] ?? null) || ! array_is_list($selection['ids']) || $selection['ids'] === []) {
            throw new RuntimeException('Selection must contain the exact CSV SHA-256 and a nonempty list of reviewed identifiers.');
        }
        $selected = [];
        foreach ($selection['ids'] as $key) {
            if (! is_string($key) || ! preg_match('/^[A-Z0-9]{5}$/D', $key) || ! isset($rows[$key]) || isset($selected[$key])) {
                throw new RuntimeException('Selection contains an invalid, unknown or repeated source identifier.');
            }
            $selected[$key] = $rows[$key];
        }

        return $selected;
    }

    private function reviewClass(array $record): string
    {
        return match (true) {
            in_array($record['type'], self::ADMINISTRATIVE, true) => 'municipal or district record',
            in_array($record['type'], self::FIRST_NATION_ADMINISTRATIVE, true) => 'First Nation administrative or reserve record',
            default => 'settlement candidate',
        };
    }

    private function normalizedName(array $record): string
    {
        return Str::lower(Str::squish($record['name']));
    }

    private function writeReview(array $rows, string $checksum): void
    {
        $names = [];
        foreach ($rows as $key => $record) {
            $names[$this->normalizedName($record)][] = (string) $key;
        }
        ksort($rows, SORT_STRING);
        $records = [];
        foreach ($rows as $key => $record) {
            $group = $names[$this->normalizedName($record)];
            sort($group, SORT_STRING);
            $classes = array_unique(array_map(fn (string $id) => $this->reviewClass($rows[$id]), $group));
            $records[] = [
                'id' => (string) $key,
                'source_name' => $record['name'],
                'type' => $record['type'],
                'review_class' => $this->reviewClass($record),
                'latitude' => $record['latitude'],
                'longitude' => $record['longitude'],
                'proposed_slug' => $this->slug($key, $record),
                'starter_mapping' => self::STARTERS[$key] ?? null,
                'repeated_name_ids' => count($group) > 1 ? $group : [],
                'cross_class_name' => count($classes) > 1,
                'decision' => 'unreviewed',
                'evidence' => [],
            ];
        }
        $json = json_encode(['csv_sha256' => $checksum, 'records' => $records], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Could not encode the candidate review file.');
        }
        // Never overwrite an existing file, follow a symlink, or expose a
        // potentially sensitive historical name in command output.
        $path = $this->option('review-output');
        if (! is_string($path) || $path === '' || str_contains($path, '://') || str_contains($path, "\0") || ! is_dir(dirname($path))) {
            throw new RuntimeException('Review output must be a new local file in an existing directory.');
        }
        $mask = umask(0077);
        try {
            $stream = @fopen($path, 'xb');
        } finally {
            umask($mask);
        }
        if (! $stream) {
            throw new RuntimeException('Review output must be a new writable local file.');
        }
        try {
            if (fwrite($stream, $json) !== strlen($json) || ! fflush($stream)) {
                throw new RuntimeException('Review output could not be written completely; discard the incomplete file.');
            }
        } finally {
            fclose($stream);
        }
        $this->info('Unreviewed local candidate file written; no selection or approval created.');
    }

    private function reviewInventory(array $rows): void
    {
        $classes = ['settlement candidate' => 0, 'municipal or district record' => 0, 'First Nation administrative or reserve record' => 0];
        $names = [];
        foreach ($rows as $record) {
            $class = $this->reviewClass($record);
            $classes[$class]++;
            $name = $this->normalizedName($record);
            $names[$name][] = $class;
        }
        $ambiguous = array_filter($names, fn (array $group) => count($group) > 1);
        $crossClass = array_filter($ambiguous, fn (array $group) => count(array_unique($group)) > 1);
        $this->line('Review inventory (source records, not approved communities):');
        foreach ($classes as $class => $count) {
            $this->line($class.': '.$count);
        }
        $this->line('Repeated normalized name groups: '.count($ambiguous));
        $this->line('Records in repeated name groups: '.array_sum(array_map('count', $ambiguous)));
        $this->line('Repeated names across review classes: '.count($crossClass));
        $this->line('Name and boundary review required; no records merged or approved by this inventory.');
    }

    private function read($stream): array
    {
        $header = fgetcsv($stream, escape: '');
        if ($header) {
            $header[0] = Str::replaceStart("\xEF\xBB\xBF", '', $header[0]);
        }
        $required = ['CGNDB ID', 'Geographical Name', 'Generic Term', 'Latitude', 'Longitude', 'Province - Territory'];
        if (! $header || count(array_unique($header)) !== count($header) || array_diff($required, $header)) {
            throw new RuntimeException('The CSV does not have the expected CGNDB columns.');
        }
        $places = [];
        while (($values = fgetcsv($stream, escape: '')) !== false) {
            if ($values === [null]) {
                continue;
            }
            if (count($values) !== count($header)) {
                throw new RuntimeException('The CSV has an incomplete row.');
            }
            $row = array_combine($header, $values);
            $type = self::TYPES[$row['Generic Term']] ?? null;
            if (! $type || $row['Province - Territory'] !== 'Manitoba') {
                continue;
            }
            $key = $row['CGNDB ID'];
            $name = trim($row['Geographical Name']);
            $latitude = $row['Latitude'];
            $longitude = $row['Longitude'];
            if (! preg_match('/^[A-Z0-9]{5}$/D', $key) || $name === '' || ! mb_check_encoding($name, 'UTF-8')
                || mb_strlen($name) > 150 || ! is_numeric($latitude) || ! is_numeric($longitude)
                || $latitude < 48.9 || $latitude > 60.1 || $longitude < -102.1 || $longitude > -88.8) {
                throw new RuntimeException('A Manitoba row had an invalid identifier, name or coordinate.');
            }
            $record = ['name' => $name, 'type' => $type, 'latitude' => $latitude, 'longitude' => $longitude];
            if (isset($places[$key]) && $places[$key] !== $record) {
                throw new RuntimeException('Conflicting eligible rows share a CGNDB identifier.');
            }
            $places[$key] = $record;
        }

        return $places;
    }

    private function slug(int|string $key, array $record): string
    {
        return self::STARTERS[$key] ?? ((rtrim(substr(Str::slug($record['name']), 0, 94), '-') ?: 'place').'-'.strtolower((string) $key));
    }

    private function checkCollision(int|string $key, array $record, ?int $sourceId, bool $lock): ?Location
    {
        $bySlug = Location::where('slug', $this->slug($key, $record));
        $bySource = Location::where('source_id', $sourceId)->where('source_key', $key);
        $existing = ($lock ? $bySlug->lockForUpdate() : $bySlug)->first();
        $sourced = $sourceId === null ? null : ($lock ? $bySource->lockForUpdate() : $bySource)->first();
        if ($existing && (! $sourced || ! $existing->is($sourced))) {
            if (! isset(self::STARTERS[$key]) || $existing->source_key !== null || $existing->province !== 'MB'
                || strcasecmp($existing->name, $record['name']) !== 0 || $sourced) {
                throw new RuntimeException('A location slug conflicts with a different source record. Review the import before applying.');
            }

            return $existing;
        }

        return null;
    }

    private function persist(array $rows): void
    {
        // Serialize new location writes with the staged administrator review.
        $province = Location::where('slug', 'manitoba')->lockForUpdate()->firstOrFail();
        $reference = ['name' => self::SOURCE];
        DB::table('location_sources')->insertOrIgnore($reference + [
            'url' => 'https://natural-resources.canada.ca/maps-tools-publications/maps/geographical-names-canada/download-geographical-names-data',
            'license' => 'Open Government Licence – Canada', 'imported_at' => now(),
        ]);
        $source = DB::table('location_sources')->where($reference)->lockForUpdate()->firstOrFail();
        $records = [];
        foreach ($rows as $key => $record) {
            $record += [
                'slug' => $this->slug($key, $record),
                'source_id' => $source->id, 'source_key' => $key, 'parent_id' => $province->id,
                'province' => 'MB', 'selectable' => true, 'created_at' => now(), 'updated_at' => now(),
            ];
            // MariaDB upsert also matches other unique indexes, including slug.
            // Never allow a collision to update a different canonical location.
            if ($existing = $this->checkCollision($key, $record, $source->id, true)) {
                $existing->update(['source_id' => $source->id, 'source_key' => $key]);
            }
            $records[] = $record;
        }
        foreach (array_chunk($records, 250) as $chunk) {
            Location::upsert($chunk, ['source_id', 'source_key'], ['type', 'latitude', 'longitude', 'updated_at']);
        }
        DB::table('location_sources')->where('id', $source->id)->update(['imported_at' => now()]);
    }
}
