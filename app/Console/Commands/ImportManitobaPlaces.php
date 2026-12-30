<?php

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ImportManitobaPlaces extends Command
{
    protected $signature = 'locations:import-cgn {file} {--apply : Import explicitly reviewed identifiers} {--selection= : Local JSON manifest bound to the CSV SHA-256} {--review-output= : Write a new local JSON candidate review file without applying} {--rehearsal-only : Permit full import in a disposable testing environment only} {--population-evidence= : Read-only collision review of unapproved population evidence} {--strict-settlements : Require distinct settlement names and exact existing source identity for a reviewed selection}';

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
        if ($this->option('strict-settlements') && ($this->option('selection') === null || $this->option('population-evidence') !== null || $this->option('rehearsal-only') || $this->option('review-output') !== null)) {
            $this->error('Strict settlement import requires only an explicit reviewed selection.');

            return self::FAILURE;
        }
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

        if ($this->option('population-evidence') !== null) {
            try {
                if ($this->option('apply') || $this->option('selection') !== null || $this->option('review-output') !== null || $this->option('rehearsal-only')) {
                    throw new RuntimeException('Population evidence is read-only and cannot be combined with other import options.');
                }
                $this->reviewPopulationEvidence($rows, $checksum);
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            return self::SUCCESS;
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
                if ($this->option('strict-settlements')) {
                    $this->checkStrictSettlements($rows, $sourceId, false);
                }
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

    private function reviewPopulationEvidence(array $rows, string $checksum): void
    {
        $path = $this->option('population-evidence');
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Provide a readable population evidence file.');
        }
        $bytes = file_get_contents($path, false, null, 0, 1_000_001);
        if ($bytes === false || strlen($bytes) > 1_000_000) {
            throw new RuntimeException('Population evidence exceeds its size limit.');
        }
        $evidence = json_decode($bytes, true);
        $candidates = $evidence['candidates'] ?? null;
        if (! is_array($evidence) || ($evidence['schema'] ?? null) !== 'canadamb-population-evidence-v1'
            || ($evidence['decision'] ?? null) !== 'unreviewed'
            || ($evidence['sources']['cgn_csv_sha256'] ?? null) !== $checksum
            || ! is_array($candidates) || ! array_is_list($candidates) || count($candidates) > 100
            || array_key_exists('ids', $evidence)) {
            throw new RuntimeException('Population evidence must be unreviewed, bounded and bound to the exact CSV.');
        }
        $selected = [];
        foreach ($candidates as $candidate) {
            $id = $candidate['cgn_id'] ?? null;
            if (! is_array($candidate) || ! is_string($id) || ! preg_match('/^[A-Z0-9]{5}$/D', $id)
                || ! isset($rows[$id]) || isset($selected[$id]) || isset(self::STARTERS[$id])
                || ($candidate['decision'] ?? null) !== 'unreviewed'
                || $this->reviewClass($rows[$id]) !== 'settlement candidate'
                || ! is_string($candidate['source_feature_class'] ?? null)
                || (self::TYPES[$candidate['source_feature_class']] ?? null) !== $rows[$id]['type']
                || ! is_numeric($candidate['latitude'] ?? null) || ! is_numeric($candidate['longitude'] ?? null)
                || (float) $candidate['latitude'] !== (float) $rows[$id]['latitude']
                || (float) $candidate['longitude'] !== (float) $rows[$id]['longitude']) {
                throw new RuntimeException('Population evidence contains an inconsistent or repeated candidate.');
            }
            $selected[$id] = $rows[$id];
        }
        $sourceId = DB::table('location_sources')->where('name', self::SOURCE)->value('id');
        $inventory = Location::where('province', 'MB')->orderBy('id')->limit(5001)
            ->get(['id', 'name', 'slug', 'source_id', 'source_key', 'selectable']);
        if ($inventory->count() > 5000) {
            throw new RuntimeException('Location inventory exceeds the bounded collision review limit.');
        }
        $censusRows = $evidence['census_inventory'] ?? [];
        if (! is_array($censusRows) || ! array_is_list($censusRows) || count($censusRows) > 100) {
            throw new RuntimeException('Invalid or unbounded census inventory.');
        }
        $census = [];
        $locationsByName = $inventory->groupBy(fn (Location $place) => $this->normalizedName(['name' => $place->name]));
        $locationsById = $inventory->keyBy('id');
        $aliases = DB::table('location_aliases')->join('locations', 'locations.id', '=', 'location_aliases.location_id')
            ->where('locations.province', 'MB')->orderBy('location_aliases.id')->limit(20001)
            ->get(['location_aliases.location_id', 'location_aliases.name']);
        if ($aliases->count() > 20000) {
            throw new RuntimeException('Location aliases exceed the bounded collision review limit.');
        }
        $aliasesByName = $aliases->groupBy(fn ($alias) => $this->normalizedName(['name' => $alias->name]));
        foreach ($censusRows as $row) {
            if (! is_array($row) || ! is_string($row['dguid'] ?? null)
                || ! preg_match('/^(?:2021S051146|2021A000646)[0-9]{4}$/D', $row['dguid'])
                || isset($census[$row['dguid']]) || ! is_string($row['name'] ?? null)
                || trim($row['name']) === '' || mb_strlen($row['name']) > 100 || preg_match('/\p{C}/u', $row['name'])
                || ! is_int($row['population'] ?? null) || $row['population'] < 2000) {
                throw new RuntimeException('Invalid or repeated census inventory row.');
            }
            $name = $this->normalizedName($row);
            $exact = $locationsByName->get($name, collect());
            $related = $aliasesByName->get($name, collect())->map(fn ($alias) => $locationsById->get($alias->location_id))->filter();
            $matches = $exact->concat($related)->unique('id');
            $match = $matches->count() === 1 ? $matches->first() : null;
            $status = match (true) {
                $matches->count() > 1 => 'multiple_same_name_or_alias',
                $match?->selectable && $exact->isNotEmpty() => 'selectable_exact_name',
                $match?->selectable => 'selectable_exact_alias',
                $match !== null => 'not_selectable',
                default => 'no_exact_name_or_alias',
            };
            $census[$row['dguid']] = [
                'dguid' => $row['dguid'], 'name' => $row['name'], 'population' => $row['population'],
                'status' => $status, 'canonical_slug' => $match?->selectable ? $match->slug : null,
            ];
        }
        $results = [];
        foreach ($selected as $id => $record) {
            $existing = $inventory->first(fn (Location $place) => $sourceId !== null && (int) $place->source_id === (int) $sourceId && $place->source_key === $id);
            $sameName = $inventory->contains(fn (Location $place) => (! $existing || ! $place->is($existing))
                && $this->normalizedName(['name' => $place->name]) === $this->normalizedName($record));
            $slug = $this->slug($id, $record);
            $slugConflict = Location::where('slug', $slug)->when($existing, fn ($query) => $query->whereKeyNot($existing->id))->exists();
            $status = match (true) {
                $slugConflict => 'slug_conflict',
                $existing !== null && ($existing->slug !== $slug || $existing->name !== $record['name'] || ! $existing->selectable) => 'existing_source_requires_review',
                $sameName => 'existing_name_requires_review',
                $existing !== null => 'existing_source_match',
                default => 'no_exact_collision_detected',
            };
            $results[] = ['cgn_id' => $id, 'status' => $status];
        }
        $this->line(json_encode(['csv_sha256' => $checksum, 'candidate_count' => count($selected),
            'results' => $results, 'decision' => 'unreviewed'], JSON_THROW_ON_ERROR));
        foreach ($census as $row) {
            $this->line(json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
        $this->info('Read-only collision review. No records written; no import approval.');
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
        if (! is_array($selection) || array_diff(array_keys($selection), ['csv_sha256', 'ids', 'classifications'])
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

        if (array_key_exists('classifications', $selection)) {
            $classifications = $selection['classifications'];
            if (! $this->option('strict-settlements') || ! is_array($classifications)
                || array_diff_key($classifications, $selected) || count($classifications) !== count($selected)) {
                throw new RuntimeException('Reviewed classifications require strict selection and an entry for every selected identifier.');
            }
            foreach ($classifications as $key => $classification) {
                $record = $selected[$key];
                $allowed = match ($classification['type'] ?? null) {
                    'town' => $record['type'] === 'town',
                    'rural community' => in_array($record['type'], ['town', 'local urban district', 'rural community'], true),
                    default => false,
                };
                if (! is_array($classification) || count($classification) !== 3
                    || ($classification['name'] ?? null) !== $record['name']
                    || ($classification['source_type'] ?? null) !== $record['type'] || ! $allowed) {
                    throw new RuntimeException('A reviewed classification does not match the approved source identity or permitted settlement type.');
                }
                $selected[$key]['type'] = $classification['type'];
            }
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

    private function checkStrictSettlements(array $rows, ?int $sourceId, bool $lock): void
    {
        $query = Location::where('province', 'MB')->orderBy('id')->limit(5001);
        $inventory = ($lock ? $query->lockForUpdate() : $query)->get();
        if ($inventory->count() > 5000 || count($rows) > 100) {
            throw new RuntimeException('Strict settlement inventory exceeds the review limit.');
        }
        $aliasQuery = DB::table('location_aliases')->join('locations', 'locations.id', '=', 'location_aliases.location_id')
            ->where('locations.province', 'MB')->orderBy('location_aliases.id')->limit(20001);
        $aliases = ($lock ? $aliasQuery->lockForUpdate() : $aliasQuery)->get(['location_aliases.location_id', 'location_aliases.name']);
        if ($aliases->count() > 20000) {
            throw new RuntimeException('Strict settlement aliases exceed the review limit.');
        }
        $aliasesByName = $aliases->groupBy(fn ($alias) => $this->normalizedName(['name' => $alias->name]));
        $names = [];
        foreach ($rows as $key => $record) {
            $name = $this->normalizedName($record);
            if (isset($names[$name]) || isset(self::STARTERS[$key]) || $this->reviewClass($record) !== 'settlement candidate') {
                throw new RuntimeException('Strict selection contains a starter, repeated name or non-settlement record.');
            }
            $names[$name] = true;
            $existing = $sourceId === null ? null : $inventory->first(fn (Location $place) => (int) $place->source_id === $sourceId && $place->source_key === $key);
            if ($existing && ($existing->slug !== $this->slug($key, $record) || $existing->name !== $record['name'] || $existing->type !== $record['type'] || ! $existing->selectable)) {
                throw new RuntimeException('Strict settlement source identity differs from the approved record.');
            }
            if ($inventory->contains(fn (Location $place) => (! $existing || ! $place->is($existing))
                && $this->normalizedName(['name' => $place->name]) === $name)) {
                throw new RuntimeException('Strict settlement name conflicts with an existing location.');
            }
            if ($aliasesByName->get($name, collect())->contains(fn ($alias) => (int) $alias->location_id !== $existing?->id)) {
                throw new RuntimeException('Strict settlement name conflicts with an existing location alias.');
            }
            if ($sourceId !== null) {
                $sourceQuery = Location::where('source_id', $sourceId)->where('source_key', $key);
                $sourced = ($lock ? $sourceQuery->lockForUpdate() : $sourceQuery)->first();
                if ($sourced && (! $existing || ! $sourced->is($existing))) {
                    throw new RuntimeException('Strict settlement source identity belongs to another location.');
                }
            }
        }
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
        if ($this->option('strict-settlements')) {
            $this->checkStrictSettlements($rows, $source->id, true);
        }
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
