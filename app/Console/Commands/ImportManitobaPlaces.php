<?php

namespace App\Console\Commands;

use App\Models\Location;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ImportManitobaPlaces extends Command
{
    protected $signature = 'locations:import-cgn {file} {--apply : Import into the directory after reviewing the source}';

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
        $stream = fopen($file, 'rb');
        if (! $stream) {
            $this->error('The CSV could not be opened.');

            return self::FAILURE;
        }
        try {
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
        $this->line('CSV SHA-256: '.hash_file('sha256', $file));
        $types = collect($rows)->countBy('type')->sortKeys();
        foreach ($types as $type => $count) {
            $this->line($type.': '.$count);
        }
        if (! $this->option('apply')) {
            $this->reviewInventory($rows);
            try {
                $sourceId = DB::table('location_sources')->where('name', self::SOURCE)->value('id');
                foreach ($rows as $key => $record) {
                    $this->checkCollision($key, $record, $sourceId, false);
                }
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
            $this->info('Validation only. No records written. Use --apply after reviewing names and place types.');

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

    private function reviewInventory(array $rows): void
    {
        $classes = ['settlement candidate' => 0, 'municipal or district record' => 0, 'First Nation administrative or reserve record' => 0];
        $names = [];
        foreach ($rows as $record) {
            $class = match (true) {
                in_array($record['type'], self::ADMINISTRATIVE, true) => 'municipal or district record',
                in_array($record['type'], self::FIRST_NATION_ADMINISTRATIVE, true) => 'First Nation administrative or reserve record',
                default => 'settlement candidate',
            };
            $classes[$class]++;
            $name = Str::lower(Str::squish($record['name']));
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
        $reference = ['name' => self::SOURCE];
        DB::table('location_sources')->insertOrIgnore($reference + [
            'url' => 'https://natural-resources.canada.ca/maps-tools-publications/maps/geographical-names-canada/download-geographical-names-data',
            'license' => 'Open Government Licence – Canada', 'imported_at' => now(),
        ]);
        $source = DB::table('location_sources')->where($reference)->lockForUpdate()->firstOrFail();
        $province = Location::where('slug', 'manitoba')->firstOrFail();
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
