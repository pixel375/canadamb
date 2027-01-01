<?php

use App\Models\Business;
use App\Models\Location;
use App\Support\Audit;
use App\Support\BusinessMatches;
use App\Support\BusinessVerification;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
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
    $query = DB::table($table)->orderBy('id')->limit(5001);
    $rows = ($lock ? $query->lockForUpdate() : $query)->get();
    check($rows->count() <= 5000, 'Directory snapshot bound exceeded');
    return $rows->keyBy('id')->all();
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

function unchanged(array $before, string $table, array $published = []): void
{
    $after = snapshot($table);
    foreach ($before as $id => $record) {
        $new = $after[$id] ?? null;
        if ($new && isset($published[$id])) {
            check($record->status === 'pending' && $new->status === 'active', 'Unexpected publication status');
            $record = clone $record;
            $record->status = $new->status;
            $record->updated_at = $new->updated_at;
        }
        check($record == $new, "Unexpected existing $table change");
    }
}

$folder = getenv('CANADAMB_RECONCILIATION_DIR');
$first = readBatch($folder, 'brandon-virden.csv', 288, '8aa2fb5aeb3ee28e65a4f936e09052cf390a6d63445a72e0b2e615c598d74d7f');
$second = readBatch($folder, 'six-communities.csv', 111, 'd816367963e4c638f54c4f16235d4e2b710d24fd49e8b2465114bb190b31e2af');
$follow = readBatch($folder, 'follow-up.csv', 29, '7ea01512b7c8a0526ee27ec985ea05f75a0e91fe150daf4bb4798574e523fdc2');
$approved = $first + $second;
check(count($approved) === 399 && !array_intersect_key($follow, $approved), 'Batch source identifiers overlap');
$report = DB::transaction(function () use ($folder, $kernel, $approved, $first) {
    $profilesBefore = snapshot('businesses', lock: true);
    $branchesBefore = snapshot('business_locations', lock: true);
    $sourcesBefore = snapshot('business_sources', lock: true);
    $runsBefore = snapshot('business_import_runs', lock: true);

    $meta = ['name' => 'Overture Maps Places', 'license' => 'CDLA-Permissive-2.0', 'url' => 'https://docs.overturemaps.org/guides/places/'];
    $source = DB::table('business_sources')->where('name', $meta['name'])->sole();
    check($source->url === $meta['url'] && $source->license === $meta['license'], 'Approved source provenance differs');
    $morden = 'custom-b1fc11821dd1c47e36c95bf77678dd21180a5e002a663426575befd9cf768610';
    $places = [];
    $input = fopen("$folder/approved-mapped.csv", 'xb');
    fputcsv($input, array_keys(reset($approved)), escape: '');
    foreach ($approved as $row) {
        $slug = match ($row['location']) {
            'morden' => $morden,
            'selkirk' => 'selkirk-gayry',
            default => $row['location'],
        };
        if (!isset($places[$slug])) {
            $place = Location::selectable()->where('slug', $slug)->sole();
            check($slug !== $morden || $place->name === 'Morden', 'Morden mapping differs');
            check($slug !== 'selkirk-gayry' || ($place->name === 'Selkirk' && $place->source_key === 'GAYRY'), 'Selkirk mapping differs');
            $places[$slug] = $place;
        }
        $row['location'] = $slug;
        fputcsv($input, $row, escape: '');
    }
    fclose($input);

    echo "Approved batches v0.9.381 dry run\n";
    $approvedDryRun = importer($kernel, $meta, "$folder/approved-mapped.csv", true);
    echo "Unapproved 29-row follow-up v0.9.381 dry run\n";
    $followDryRun = importer($kernel, $meta, "$folder/follow-up.csv", true);
    check(snapshot('businesses') == $profilesBefore && snapshot('business_locations') == $branchesBefore
        && snapshot('business_sources') == $sourcesBefore && snapshot('business_import_runs') == $runsBefore,
        'A dry run retained changes');
    $import = null;
    if ($approvedDryRun['would_create'] > 0) {
        echo "Importing missing, already authorized rows as pending\n";
        $import = importer($kernel, $meta, "$folder/approved-mapped.csv", false);
        check($import['would_create'] === $approvedDryRun['would_create']
            && $import['existing_source_ids'] === $approvedDryRun['existing_source_ids']
            && $import['held'] === $approvedDryRun['held'], 'Actual import differs from rehearsal');
    }

    $branches = snapshot('business_locations');
    $bySourceKey = [];
    $perProfile = [];
    foreach ($branches as $branch) {
        $perProfile[$branch->business_id] = ($perProfile[$branch->business_id] ?? 0) + 1;
        if ((int) $branch->source_id === (int) $source->id && isset($approved[$branch->external_key])) {
            check(!isset($bySourceKey[$branch->external_key]), 'Duplicate approved source key');
            $bySourceKey[$branch->external_key] = $branch;
        }
    }
    $profiles = snapshot('businesses');
    $identitiesByCommunity = BusinessMatches::directoryRows()->get()->groupBy('location_id')->map(
        fn ($rows) => $rows->map(fn ($row) => BusinessMatches::candidate($row))
    );
    $eligible = [];
    $receipt = [];
    $byCommunity = [];
    foreach ($approved as $key => $row) {
        $branch = $bySourceKey[$key] ?? null;
        $business = $profiles[$branch->business_id ?? 0] ?? null;
        $slug = match ($row['location']) {
            'morden' => $morden,
            'selkirk' => 'selkirk-gayry',
            default => $row['location'],
        };
        $place = $places[$slug];
        $entry = ['external_key' => $key, 'community' => $place->name,
            'approval' => isset($first[$key]) ? '29d2ff53ec8554f9c89f299cd276606d64b886e4' : 'e3fd5c83737fe8e6edbc684ebfecbeb053c1f79f',
            'baseline' => isset($branchesBefore[$branch->id ?? 0]) ? $business->status : 'missing'];
        $reason = null;
        if (!$business) {
            $reason = 'missing_held_by_importer';
        } elseif ($business->name !== trim($row['name']) || $business->category !== $row['category']
            || $branch->address !== trim($row['address']) || (int) $branch->location_id !== $place->id
            || $branch->location_status !== 'imported_address' || $branch->imported_at === null
            || $perProfile[$business->id] !== 1 || !in_array($business->status, ['pending', 'active'], true)) {
            $reason = 'changed_identity_branch_or_status';
        } elseif (DB::table('business_memberships')->where('business_id', $business->id)->exists()
            || DB::table('business_claims')->where('business_id', $business->id)->exists()
            || BusinessVerification::application($business->id, null, true)) {
            $reason = 'ownership_or_verification_history';
        } else {
            $input = BusinessMatches::input($row, $place);
            foreach ($identitiesByCommunity[$place->id] ?? [] as $candidate) {
                if ($candidate['branch'] === (int) $branch->id) {
                    continue;
                }
                $match = BusinessMatches::match($input, $candidate);
                $signals = $match['signals'] ?? [];
                // Independently established storefronts may share a mall address or brand domain.
                if (($match['duplicate'] ?? false) || (in_array('address', $signals, true)
                    && (in_array('phone', $signals, true) || in_array('name', $signals, true)))) {
                    $reason = 'possible_same_business_at_same_premises';
                    $entry['matched_branch'] = $candidate['branch'];
                    break;
                }
            }
        }

        if ($reason !== null) {
            $entry['result'] = $reason;
        } elseif ($business->status === 'active') {
            $entry['result'] = 'already_active_unclaimed';
        } else {
            $eligible[$business->id] = $key;
            $entry['result'] = 'published_unclaimed';
        }
        if ($business) {
            $entry['profile_id'] = $business->id;
            $entry['branch_id'] = $branch->id;
        }
        $receipt[] = $entry;
        $byCommunity[$place->name][$entry['result']] = ($byCommunity[$place->name][$entry['result']] ?? 0) + 1;
    }

    foreach ($eligible as $id => $key) {
        $profile = Business::findOrFail($id);
        check($profile->status === 'pending' && $profile->isUnclaimedImport(), 'Publication eligibility changed');
        $profile->update(['status' => 'active']);
        Audit::record('business.approved', null, context: ['business' => $id, 'notes' => 'Guarded publication of owner-approved unclaimed Overture import.',
            'source_key' => $key, 'approval_commit' => isset($first[$key]) ? '29d2ff53ec8554f9c89f299cd276606d64b886e4' : 'e3fd5c83737fe8e6edbc684ebfecbeb053c1f79f',
            'workflow_run' => getenv('CANADAMB_RUN_ID')]);
    }
    unchanged($profilesBefore, 'businesses', $eligible);
    unchanged($branchesBefore, 'business_locations');
    unchanged($sourcesBefore, 'business_sources');
    unchanged($runsBefore, 'business_import_runs');
    check(count(snapshot('businesses')) === count($profilesBefore) + ($import['would_create'] ?? 0)
        && count(snapshot('business_locations')) === count($branchesBefore) + ($import['would_create'] ?? 0),
        'Unexpected saved profile or branch count');
    if ($eligible) {
        $ids = array_keys($eligible);
        check(Business::unclaimedImports()->whereIn('id', $ids)->where('status', 'active')->count() === count($ids)
            && !DB::table('business_claims')->whereIn('business_id', $ids)->exists(), 'Published profiles are not all active and unclaimed');
    }
    ksort($byCommunity);
    return ['approved_rows' => 399, 'approved_before_production' => $approvedDryRun, 'unapproved_follow_up' => $followDryRun,
        'new_pending_import' => $import, 'published' => count($eligible), 'untargeted_existing_data_unchanged' => true,
        'by_community' => $byCommunity, 'rows' => $receipt];
});
echo 'RECONCILIATION_JSON ', json_encode($report, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
