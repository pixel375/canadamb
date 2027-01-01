<?php

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\Location;
use App\Support\Audit;
use App\Support\BusinessMedia;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Console\Output\BufferedOutput;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function readBatch(string $directory, string $file, int $count, string $sha): array
{
    $path = "$directory/$file";
    check(hash_file('sha256', $path) === $sha, "Unexpected bytes for $file");
    $handle = fopen($path, 'rb');
    $header = fgetcsv($handle, escape: '');
    check($header === explode(',', 'external_key,name,category,location,address,website,business_key,phone,public_email,description,hours,logo,cover,image'), 'Unexpected CSV columns');
    $rows = [];
    while (($values = fgetcsv($handle, escape: '')) !== false) {
        $row = array_combine($header, $values);
        $key = $row['external_key'];
        check(!isset($rows[$key]) && Str::isUuid($key)
            && $row['business_key'] === '' && $row['logo'] === '' && $row['cover'] === '' && $row['image'] === '', 'Unapproved source key, grouping or media');
        $rows[$key] = $row;
    }
    fclose($handle);
    check(count($rows) === $count, "Unexpected row count in $file");
    return $rows;
}

function snapshot(string $table, bool $lock = false): array
{
    $query = DB::table($table)->limit(5001);
    if ($table === 'business_memberships') {
        $query->orderBy('business_id')->orderBy('user_id');
    } else {
        $query->orderBy('id');
    }
    $rows = ($lock ? $query->lockForUpdate() : $query)->get();
    check($rows->count() <= 5000, 'Directory snapshot bound exceeded');
    return $table === 'business_memberships'
        ? $rows->keyBy(fn ($row) => $row->business_id.':'.$row->user_id)->all()
        : $rows->keyBy('id')->all();
}

function importer(Kernel $kernel, array $meta, string $file, bool $dryRun): array
{
    $output = new BufferedOutput();
    $arguments = ['file' => $file, '--pending' => true, '--source' => $meta['name'],
        '--license' => $meta['license'], '--url' => $meta['url']];
    if ($dryRun) {
        $arguments['--dry-run'] = true;
    }
    $code = $kernel->call('businesses:import', $arguments, $output);
    $lines = trim($output->fetch());
    echo $lines, PHP_EOL;
    check($code === 0 && preg_match('/Created (\d+) branches\. Skipped (\d+) duplicates\./', $lines, $found) === 1,
        'Importer did not complete the guarded batch');
    preg_match('/Held (\d+) rows? for duplicate review\./', $lines, $held);
    return ['would_create' => (int) $found[1], 'existing_source_ids' => (int) $found[2],
        'held' => (int) ($held[1] ?? 0), 'output' => explode("\n", $lines)];
}

function unchanged(array $before, string $table): void
{
    $after = snapshot($table);
    foreach ($before as $id => $record) {
        $new = $after[$id] ?? null;
        check($record == $new, "Unexpected existing $table change");
    }
}

function heldKeys(array $receipt): array
{
    $held = [];
    foreach ($receipt['output'] as $line) {
        if (preg_match('/^Review row \d+ \[([0-9a-f-]{36})\]/D', $line, $match)) {
            $held[] = $match[1];
        }
    }
    sort($held);
    check(count(array_unique($held)) === $receipt['held'], 'Duplicate review output did not identify each held source key');
    return $held;
}

function applyPacket(Kernel $kernel, string $directory, string $approval, string $packet, array $meta, array $approved): array
{
    $tables = ['businesses', 'business_locations', 'business_sources', 'business_import_runs',
        'business_memberships', 'business_claims', 'business_profile_media'];
    $before = [];
    foreach ($tables as $table) {
        if (Schema::hasTable($table)) {
            $before[$table] = snapshot($table, lock: true);
        }
    }
    $source = DB::table('business_sources')->where('name', $meta['name'])->first();
    check($source === null || ($source->url === $meta['url'] && $source->license === $meta['license']),
        'Approved source provenance differs');
    $sourceWasMissing = $source === null;
    $slugs = array_unique(array_column($approved, 'location'));
    $places = Location::selectable()->whereIn('slug', $slugs)->get()->keyBy('slug');
    check($places->count() === count($slugs)
        && $places->every(fn ($place) => $place->province === 'MB'),
        'An approved canonical community is missing or outside Manitoba');

    $crossSource = [];
    $existing = [];
    foreach ($before['business_locations'] as $branch) {
        if (!isset($approved[$branch->external_key])) {
            continue;
        }
        if ($source !== null && (int) $branch->source_id === (int) $source->id) {
            $existing[$branch->external_key] = true;
        } else {
            $crossSource[$branch->external_key] = true;
        }
    }
    $candidate = array_diff_key($approved, $crossSource);
    $combined = "$directory/approved-$packet.csv";
    $csv = fopen($combined, 'xb');
    fputcsv($csv, array_keys(reset($approved)), escape: '');
    foreach ($candidate as $row) {
        fputcsv($csv, $row, escape: '');
    }
    fclose($csv);

    echo "Production dry run for $packet", PHP_EOL;
    $dry = $candidate ? importer($kernel, $meta, $combined, true)
        : ['would_create' => 0, 'existing_source_ids' => 0, 'held' => 0, 'output' => []];
    foreach ($before as $table => $rows) {
        check(snapshot($table) == $rows, 'Dry run retained a directory change');
    }
    $held = heldKeys($dry);
    $eligible = array_diff_key($candidate, $existing, array_fill_keys($held, true));
    check(count($eligible) === $dry['would_create'] && count(array_diff_key($existing, $crossSource)) === $dry['existing_source_ids']
        && count($held) === $dry['held'], 'Dry run did not account for the approved packet');

    $saved = null;
    if ($eligible) {
        echo "Importing the approved rows with the existing pending importer\n";
        $saved = importer($kernel, $meta, $combined, false);
        check(heldKeys($saved) === $held && $saved['would_create'] === count($eligible)
            && $saved['existing_source_ids'] === count($existing), 'Actual import decisions differ from the production dry run');
    }

    $source = DB::table('business_sources')->where('name', $meta['name'])->first();
    check(!$eligible || ($source && $source->url === $meta['url'] && $source->license === $meta['license']),
        'Saved source does not preserve approved attribution');
    $newRows = DB::table('business_locations as branch')
        ->join('businesses as profile', 'profile.id', '=', 'branch.business_id')
        ->where('branch.source_id', $source?->id)->whereIn('branch.external_key', array_keys($eligible))
        ->get(['branch.id as branch_id', 'branch.external_key', 'branch.location_id', 'branch.address', 'branch.location_status',
            'branch.imported_at', 'profile.id', 'profile.status', 'profile.name', 'profile.category', 'profile.website', 'profile.phone',
            'profile.description', 'profile.public_email', 'profile.hours']);
    $ids = $newRows->pluck('id')->unique()->values()->all();
    check($newRows->count() === count($eligible) && count($ids) === count($eligible), 'Unexpected new branch or profile count');
    $byKey = $newRows->keyBy('external_key');
    foreach ($eligible as $key => $input) {
        $row = $byKey->get($key);
        check($row && !isset($before['businesses'][$row->id]) && !isset($before['business_locations'][$row->branch_id])
            && $row->status === 'pending' && $row->location_status === 'imported_address' && $row->imported_at !== null
            && (int) $row->location_id === (int) $places[$input['location']]->id, 'New branch differs from its approved identity or pending state');
        foreach (['name', 'category', 'address', 'website', 'phone', 'description', 'public_email', 'hours'] as $field) {
            $value = trim($input[$field]);
            check($row->$field === ($value === '' ? null : $value), 'Saved profile field differs from the exact approved CSV');
        }
    }

    if ($ids) {
        check(!DB::table('business_memberships')->whereIn('business_id', $ids)->exists()
            && !DB::table('business_claims')->whereIn('business_id', $ids)->exists()
            && (!Schema::hasTable('business_verifications') || !DB::table('business_verifications')->whereIn('business_id', $ids)->exists()), 'New profiles have ownership or verification records');
    }
    foreach ($newRows as $row) {
        $business = Business::findOrFail($row->id);
        check($business->status === 'pending' && $business->isUnclaimedImport(), 'Publication eligibility changed');
        $business->update(['status' => 'active']);
        Audit::record('business.approved', null, context: ['business' => $row->id,
            'notes' => 'Guarded publication of owner-approved unclaimed Overture import.',
            'source_key' => $row->external_key, 'approval_commit' => $approval,
            'workflow_run' => getenv('CANADAMB_RUN_ID')]);
    }

    foreach ($before as $table => $rows) {
        unchanged($rows, $table);
        $additions = match ($table) {
            'businesses', 'business_locations' => count($eligible),
            'business_import_runs' => $saved ? 1 : 0,
            'business_sources' => $saved && $sourceWasMissing ? 1 : 0,
            default => 0,
        };
        check(count(snapshot($table)) === count($rows) + $additions, "Unexpected total in $table");
    }
    check(Business::unclaimedImports()->whereIn('id', $ids)->where('status', 'active')->count() === count($eligible),
        'The new profiles are not all active and unclaimed');

    $byCommunity = [];
    $rows = [];
    foreach ($approved as $key => $input) {
        $place = $places[$input['location']]->name;
        $state = isset($eligible[$key]) ? 'published_unclaimed'
            : (isset($existing[$key]) && !isset($crossSource[$key]) ? 'exact_source_exists_untouched' : 'held_for_duplicates');
        $byCommunity[$place][$state] = ($byCommunity[$place][$state] ?? 0) + 1;
        $rows[] = ['external_key' => $key, 'community' => $place, 'result' => $state];
    }
    ksort($byCommunity);
    return ['approval' => $approval, 'packet' => $packet, 'attribution' => $meta, 'cross_source_holds' => count($crossSource), 'input' => count($approved), 'dry_run' => $dry, 'import' => $saved,
        'published' => count($eligible), 'existing_directory_unchanged' => true, 'media_imported' => 0,
        'business_media_available' => BusinessMedia::enabled(), 'by_community' => $byCommunity, 'rows' => $rows];
}

function countDirectoryCoverage(): array
{
    // The 28 canonical entries and 2021 populations in the directory community inventory.
    $scope = [
        'altona-gaapv' => ['Altona', 4227],
        'beausejour-gabyk' => ['Beausejour', 3123],
        'brandon' => ['Brandon', 50532],
        'carman-gaekx' => ['Carman', 2970],
        'dauphin' => ['Dauphin', 8034],
        'flin-flon' => ['Flin Flon', 4640],
        'gimli-gajfm' => ['Gimli', 2345],
        'custom-83fadbdb800673f558bd67cb9793e68564af8e8898af2189d083ac406de511a2' => ['Killarney', 2499],
        'la-salle-gaofz' => ['La Salle', 2471],
        'lorette-gaple' => ['Lorette', 3230],
        'minnedosa-garku' => ['Minnedosa', 2407],
        'mitchell-garqy' => ['Mitchell', 3136],
        'custom-b1fc11821dd1c47e36c95bf77678dd21180a5e002a663426575befd9cf768610' => ['Morden', 9103],
        'neepawa-gasyi' => ['Neepawa', 4938],
        'niverville-gatgy' => ['Niverville', 5593],
        'oakbank-gatug' => ['Oakbank', 5041],
        'portage-la-prairie' => ['Portage la Prairie', 12944],
        'selkirk-gayry' => ['Selkirk', 9761],
        'ste-anne-gaxxf' => ['Ste. Anne', 2891],
        'steinbach' => ['Steinbach', 17589],
        'stonewall-gbaqh' => ['Stonewall', 5046],
        'stony-mountain-gbarx' => ['Stony Mountain', 2160],
        'swan-river-gbbdr' => ['Swan River', 3989],
        'the-pas-gbboh' => ['The Pas', 7302],
        'thompson' => ['Thompson', 12329],
        'virden' => ['Virden', 2904],
        'winkler' => ['Winkler', 15335],
        'winnipeg' => ['Winnipeg', 758515],
    ];
    $locations = Location::selectable()->where('province', 'MB')->whereIn('slug', array_keys($scope))->get(['id', 'slug'])->keyBy('slug');
    check($locations->count() === count($scope), 'The directory community inventory no longer resolves');
    $branches = BusinessLocation::open()->whereHas('business', fn ($business) => $business->where('status', 'active'))
        ->whereIn('location_id', $locations->pluck('id'));
    $counts = (clone $branches)->selectRaw('location_id, COUNT(DISTINCT business_id) as profiles, COUNT(*) as branches')
        ->groupBy('location_id')->get()->keyBy('location_id');
    $communities = [];
    foreach ($scope as $slug => [$name, $population]) {
        $row = $counts->get($locations[$slug]->id);
        $profiles = (int) ($row?->profiles ?? 0);
        $density = 1000 * $profiles / $population;
        $communities[] = ['community' => $name, 'slug' => $slug, 'active_profiles' => $profiles,
            'open_branches' => (int) ($row?->branches ?? 0), 'population_2021' => $population,
            'profiles_per_1000' => round($density, 2), 'thin' => $profiles < 5 || $density < 2];
    }
    return ['communities' => $communities, 'distinct_active_profiles' => (clone $branches)->distinct()->count('business_id'),
        'open_branches' => $branches->count()];
}

$directory = getenv('CANADAMB_RECONCILIATION_DIR');
$approval = '00974afbdfda5e1ab4f9482373061e85d58745f1';
$packets = [
    'cdla' => [216, 'Overture Maps Places', 'CDLA-Permissive-2.0', 'https://docs.overturemaps.org/guides/places/'],
    'cc0' => [2, 'AllThePlaces via Overture Maps Places', 'CC0-1.0', 'https://docs.overturemaps.org/attribution/#places'],
];
$receipt = DB::transaction(function () use ($kernel, $directory, $approval, $packets) {
    $results = [];
    $seen = [];
    $excluded = [];
    foreach ($packets as $packet => [$count, $name, $license, $url]) {
        $digest = trim(file_get_contents("$directory/$packet.sha256"));
        $approved = readBatch($directory, "$packet.csv", $count, $digest);
        check(array_intersect_key($seen, $approved) === [], 'The same Overture source ID was approved in multiple packets.');
        $seen += $approved;
        if ($packet === 'cc0') {
            $atm = 'a9b06847-bd14-40b4-bb08-72c06d8a21d5';
            check(isset($approved[$atm]) && $approved[$atm]['website'] === 'https://localcoinatm.com/bitcoin-atm/manitoba/winnipeg/P4YBUK/'
                && isset($approved['4327cb54-3436-40c8-b73d-8f44a011483d']), 'Unexpected CC0 row identities');
            $excluded[] = ['external_key' => $atm, 'community' => 'Winnipeg', 'name' => $approved[$atm]['name'],
                'result' => 'excluded_hosted_atm', 'reason' => 'The Overture record identifies a Localcoin ATM inside the fuel station.',
                'evidence' => $approved[$atm]['website'],
                'attribution' => ['name' => $name, 'license' => $license, 'url' => $url]];
            unset($approved[$atm]);
        }
        $results[] = applyPacket($kernel, $directory, $approval, $packet, compact('name', 'license', 'url'), $approved);
    }
    check(count($seen) === 218 && array_sum(array_column($results, 'input')) + count($excluded) === 218,
        'The results do not account for the complete approved batch');
    return ['approval' => $approval, 'input' => count($seen), 'packets' => $results, 'excluded' => $excluded,
        'coverage' => countDirectoryCoverage()];
});
echo 'RECONCILIATION_JSON ', json_encode($receipt, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
