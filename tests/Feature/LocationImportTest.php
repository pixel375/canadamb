<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\CommunityRadius;
use App\Support\LocalWeather;
use App\Support\LocationScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LocationImportTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_conflicting_identifiers_and_slug_collisions_do_not_change_locations(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        $header = "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\n";
        try {
            file_put_contents($file, $header."TST01,First place,Locality,50.1,-99.1,Manitoba\nTST01,Second place,Locality,50.2,-99.2,Manitoba\n");
            $this->artisan('locations:import-cgn', ['file' => $file, '--apply' => true, '--rehearsal-only' => true])->assertFailed();
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST01']);
            $existing = Location::create(['name' => 'Different place', 'slug' => 'first-place-tst01', 'type' => 'locality', 'province' => 'MB', 'selectable' => true, 'source_id' => Location::where('slug', 'manitoba')->sole()->source_id]);
            file_put_contents($file, $header."TST01,First place,Locality,50.1,-99.1,Manitoba\n");
            $sourceCount = DB::table('location_sources')->count();
            $this->artisan('locations:import-cgn', ['file' => $file])->assertFailed();
            $this->assertDatabaseCount('location_sources', $sourceCount);
            $this->artisan('locations:import-cgn', ['file' => $file, '--apply' => true, '--rehearsal-only' => true])->assertFailed();
            $this->assertSame('Different place', $existing->fresh()->name);
            $this->assertNull($existing->fresh()->source_key);
        } finally {
            unlink($file);
        }
    }

    public function test_review_inventory_distinguishes_administrative_records_and_ambiguous_names_without_writes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        $before = DB::table('locations')->orderBy('id')->get()->toArray();
        $sourceCount = DB::table('location_sources')->count();
        try {
            file_put_contents($file, "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\n"
                ."TST01,Review Place,Locality,50.1,-99.1,Manitoba\n"
                ."TST02,review  place,Rural Municipality,50.2,-99.2,Manitoba\n"
                ."TST03,Review Place,Indian Reserve,50.3,-99.3,Manitoba\n"
                ."TST04,Other Place,Northern Community,55.1,-99.1,Manitoba\n"
                ."TST05,Other Place,Settlement,55.2,-99.2,Manitoba\n"
                ."TST06,Separate District,Local Urban District,50.4,-99.4,Manitoba\n"
                ."TST07,Excluded Lake,Lake,50.1,-99.1,Manitoba\n"
                ."TST08,Outside Place,Town,52.1,-99.1,Saskatchewan\n");
            $this->artisan('locations:import-cgn', ['file' => $file])
                ->expectsOutput('6 eligible Manitoba place records.')
                ->expectsOutput('Review inventory (source records, not approved communities):')
                ->expectsOutput('settlement candidate: 3')
                ->expectsOutput('municipal or district record: 2')
                ->expectsOutput('First Nation administrative or reserve record: 1')
                ->expectsOutput('Repeated normalized name groups: 2')
                ->expectsOutput('Records in repeated name groups: 5')
                ->expectsOutput('Repeated names across review classes: 1')
                ->assertSuccessful();
            $this->assertEquals($before, DB::table('locations')->orderBy('id')->get()->toArray());
            $this->assertDatabaseCount('location_sources', $sourceCount);
        } finally {
            unlink($file);
        }
    }

    public function test_review_output_is_checksum_bound_deterministic_unapproved_and_never_overwrites(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        $output = $file.'.review.json';
        $before = DB::table('locations')->orderBy('id')->get()->toArray();
        $sourceCount = DB::table('location_sources')->count();
        try {
            $csv = "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\n"
                ."TST02,Review place,Rural Municipality,50.2,-99.2,Manitoba\n"
                ."TST01,Review Place,Locality,50.1,-99.1,Manitoba\n"
                ."TST03,Separate Place,Northern Community,55.1,-99.1,Manitoba\n";
            file_put_contents($file, $csv);
            $this->artisan('locations:import-cgn', ['file' => $file, '--review-output' => $output, '--apply' => true])->assertFailed();
            $this->assertFileDoesNotExist($output);
            $this->artisan('locations:import-cgn', ['file' => $file, '--review-output' => $output])->assertSuccessful();
            $raw = file_get_contents($output);
            $review = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(hash('sha256', $csv), $review['csv_sha256']);
            $this->assertSame(['TST01', 'TST02', 'TST03'], array_column($review['records'], 'id'));
            $this->assertSame(['TST01', 'TST02'], $review['records'][0]['repeated_name_ids']);
            $this->assertTrue($review['records'][0]['cross_class_name']);
            $this->assertSame([], $review['records'][2]['repeated_name_ids']);
            $this->assertSame(['unreviewed', 'unreviewed', 'unreviewed'], array_column($review['records'], 'decision'));
            $this->assertSame('review-place-tst01', $review['records'][0]['proposed_slug']);
            $this->artisan('locations:import-cgn', ['file' => $file, '--review-output' => $output])->assertFailed();
            $this->assertSame($raw, file_get_contents($output));
            $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $output, '--apply' => true])->assertFailed();
            $this->assertEquals($before, DB::table('locations')->orderBy('id')->get()->toArray());
            $this->assertDatabaseCount('location_sources', $sourceCount);
        } finally {
            unlink($file);
            if (is_file($output)) {
                unlink($output);
            }
        }
    }

    public function test_apply_requires_checksum_bound_unique_selection_and_preserves_excluded_records(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        $manifest = tempnam(sys_get_temp_dir(), 'canadamb-selection-');
        $sourceCount = DB::table('location_sources')->count();
        try {
            $csv = "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\n"
                ."TST01,Reviewed locality,Locality,50.1,-99.1,Manitoba\n"
                ."TST02,Unreviewed reserve,Indian Reserve,50.2,-99.2,Manitoba\n";
            file_put_contents($file, $csv);
            $this->artisan('locations:import-cgn', ['file' => $file, '--apply' => true])->assertFailed();
            foreach ([
                ['csv_sha256' => str_repeat('0', 64), 'ids' => ['TST01']],
                ['csv_sha256' => hash('sha256', $csv), 'ids' => ['TST01', 'TST01']],
                ['csv_sha256' => hash('sha256', $csv), 'ids' => ['TST99']],
                ['csv_sha256' => hash('sha256', $csv), 'ids' => []],
            ] as $invalid) {
                file_put_contents($manifest, json_encode($invalid));
                $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest, '--apply' => true])->assertFailed();
            }
            $this->assertDatabaseCount('location_sources', $sourceCount);
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST01']);
            file_put_contents($manifest, json_encode(['csv_sha256' => hash('sha256', $csv), 'ids' => ['TST01']]));
            $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest])->assertSuccessful();
            $this->assertDatabaseCount('location_sources', $sourceCount);
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST01']);
            for ($i = 0; $i < 2; $i++) {
                $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest, '--apply' => true])->assertSuccessful();
            }
            $this->assertSame(1, Location::where('source_key', 'TST01')->count());
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST02']);
            file_put_contents($file, $csv."\n");
            $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest, '--apply' => true])->assertFailed();
            $this->assertSame(1, Location::where('source_key', 'TST01')->count());
        } finally {
            unlink($file);
            unlink($manifest);
        }
    }

    public function test_strict_selection_rechecks_name_conflicts_and_preserves_existing_identity(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        $manifest = tempnam(sys_get_temp_dir(), 'canadamb-selection-');
        try {
            $csv = "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\n"
                ."TST01,New Place,Town,50.1,-99.1,Manitoba\n"
                ."TST02,Other Place,Community,50.2,-99.2,Manitoba\n"
                ."TST03,Reserve Place,Indian Reserve,50.3,-99.3,Manitoba\n";
            file_put_contents($file, $csv);
            file_put_contents($manifest, json_encode(['csv_sha256' => hash('sha256', $csv), 'ids' => ['TST01', 'TST02']]));
            $args = ['file' => $file, '--selection' => $manifest, '--strict-settlements' => true];
            $this->artisan('locations:import-cgn', $args)->assertSuccessful();
            $collision = Location::create(['name' => 'Other  Place', 'slug' => 'conflicting-place', 'type' => 'town', 'province' => 'MB', 'selectable' => true, 'source_id' => Location::where('slug', 'manitoba')->sole()->source_id]);
            $before = DB::table('locations')->orderBy('id')->get()->toArray();
            $this->artisan('locations:import-cgn', $args)->assertFailed();
            $this->artisan('locations:import-cgn', $args + ['--apply' => true])->assertFailed();
            $this->assertEquals($before, DB::table('locations')->orderBy('id')->get()->toArray());
            $collision->delete();
            $this->artisan('locations:import-cgn', $args + ['--apply' => true])->assertSuccessful();
            $id = Location::where('source_key', 'TST01')->sole()->id;
            $this->artisan('locations:import-cgn', $args + ['--apply' => true])->assertSuccessful();
            $this->assertSame($id, Location::where('source_key', 'TST01')->sole()->id);
            Location::whereKey($id)->update(['selectable' => false]);
            $this->artisan('locations:import-cgn', $args + ['--apply' => true])->assertFailed();
            file_put_contents($manifest, json_encode(['csv_sha256' => hash('sha256', $csv), 'ids' => ['TST03']]));
            $this->artisan('locations:import-cgn', $args + ['--apply' => true])->assertFailed();
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST03']);
        } finally {
            unlink($file);
            unlink($manifest);
        }
    }

    public function test_reviewed_classifications_preserve_source_identity_and_reject_alias_collisions(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        $manifest = tempnam(sys_get_temp_dir(), 'canadamb-selection-');
        try {
            $csv = "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\n"
                ."TST01,Harbour Place,Town,50.1,-99.1,Manitoba\n"
                ."TST02,District Place,Local Urban District,50.2,-99.2,Manitoba\n"
                ."TST03,Harbour Place,Rural Municipality,51.1,-99.3,Manitoba\n"
                ."TST04,Reserve Place,Indian Reserve,51.2,-99.4,Manitoba\n";
            file_put_contents($file, $csv);
            $selection = ['csv_sha256' => hash('sha256', $csv), 'ids' => ['TST01', 'TST02'], 'classifications' => [
                'TST01' => ['name' => 'Harbour Place', 'source_type' => 'town', 'type' => 'rural community'],
                'TST02' => ['name' => 'District Place', 'source_type' => 'local urban district', 'type' => 'rural community'],
            ]];
            $args = ['file' => $file, '--selection' => $manifest, '--strict-settlements' => true];
            $apply = $args + ['--apply' => true];
            file_put_contents($manifest, json_encode($selection, JSON_THROW_ON_ERROR));

            $this->artisan('locations:import-cgn', $args)->assertSuccessful();
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST01']);
            $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest, '--apply' => true])->assertFailed();

            $brandon = Location::where('slug', 'brandon')->sole();
            DB::table('location_aliases')->insert(['location_id' => $brandon->id, 'name' => ' District  Place ']);
            $this->artisan('locations:import-cgn', $args)->expectsOutputToContain('existing location alias')->assertFailed();
            $this->artisan('locations:import-cgn', $apply)->assertFailed();
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST01']);
            DB::table('location_aliases')->where('location_id', $brandon->id)->delete();

            $this->artisan('locations:import-cgn', $apply)->assertSuccessful();
            $ids = Location::whereIn('source_key', $selection['ids'])->orderBy('source_key')->pluck('id')->all();
            $this->assertCount(2, $ids);
            $this->assertDatabaseHas('locations', ['source_key' => 'TST01', 'slug' => 'harbour-place-tst01', 'type' => 'rural community', 'selectable' => true]);
            $this->assertDatabaseHas('locations', ['source_key' => 'TST02', 'slug' => 'district-place-tst02', 'type' => 'rural community', 'selectable' => true]);
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST03']);
            $this->artisan('locations:import-cgn', $apply)->assertSuccessful();
            $this->assertSame($ids, Location::whereIn('source_key', $selection['ids'])->orderBy('source_key')->pluck('id')->all());
            $this->assertSame($brandon->id, Location::where('slug', 'brandon')->sole()->id);

            $selection['ids'][] = 'TST04';
            $selection['classifications']['TST04'] = ['name' => 'Reserve Place', 'source_type' => 'First Nation reserve', 'type' => 'rural community'];
            file_put_contents($manifest, json_encode($selection, JSON_THROW_ON_ERROR));
            $this->artisan('locations:import-cgn', $apply)->assertFailed();
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST04']);
        } finally {
            unlink($file);
            unlink($manifest);
        }
    }

    public function test_population_evidence_collision_review_is_read_only_and_cannot_be_applied(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        $manifest = tempnam(sys_get_temp_dir(), 'canadamb-evidence-');
        try {
            $csv = "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\n"
                ."TST01,Review Place,Locality,50.1,-99.1,Manitoba\n"
                ."TST02,New Place,Locality,50.2,-99.2,Manitoba\n";
            file_put_contents($file, $csv);
            Location::create(['name' => 'Review Place', 'slug' => 'existing-review-place', 'type' => 'rural locality',
                'province' => 'MB', 'selectable' => true, 'source_id' => Location::where('slug', 'manitoba')->sole()->source_id]);
            $before = DB::table('locations')->orderBy('id')->get()->toArray();
            $sourceCount = DB::table('location_sources')->count();
            $evidence = ['schema' => 'canadamb-population-evidence-v1', 'decision' => 'unreviewed',
                'sources' => ['cgn_csv_sha256' => hash('sha256', $csv)], 'candidates' => [
                    ['cgn_id' => 'TST01', 'source_feature_class' => 'Locality', 'latitude' => 50.1, 'longitude' => -99.1, 'decision' => 'unreviewed'],
                    ['cgn_id' => 'TST02', 'source_feature_class' => 'Locality', 'latitude' => 50.2, 'longitude' => -99.2, 'decision' => 'unreviewed'],
                ]];
            file_put_contents($manifest, json_encode($evidence));
            $this->artisan('locations:import-cgn', ['file' => $file, '--population-evidence' => $manifest])
                ->expectsOutputToContain('existing_name_requires_review')
                ->expectsOutputToContain('no_exact_collision_detected')
                ->assertSuccessful();
            $this->artisan('locations:import-cgn', ['file' => $file, '--population-evidence' => $manifest, '--apply' => true])->assertFailed();
            $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest, '--apply' => true])->assertFailed();
            file_put_contents($manifest, str_repeat(' ', 1_000_001));
            $this->artisan('locations:import-cgn', ['file' => $file, '--population-evidence' => $manifest])->assertFailed();
            file_put_contents($manifest, json_encode(array_replace($evidence, ['sources' => ['cgn_csv_sha256' => str_repeat('0', 64)]])));
            $this->artisan('locations:import-cgn', ['file' => $file, '--population-evidence' => $manifest])->assertFailed();
            $wrongClass = $evidence;
            $wrongClass['candidates'][0]['source_feature_class'] = ['Locality'];
            file_put_contents($manifest, json_encode($wrongClass));
            $this->artisan('locations:import-cgn', ['file' => $file, '--population-evidence' => $manifest])->assertFailed();
            $evidence['candidates'][] = $evidence['candidates'][0];
            file_put_contents($manifest, json_encode($evidence));
            $this->artisan('locations:import-cgn', ['file' => $file, '--population-evidence' => $manifest])->assertFailed();
            $this->assertEquals($before, DB::table('locations')->orderBy('id')->get()->toArray());
            $this->assertDatabaseCount('location_sources', $sourceCount);
        } finally {
            unlink($file);
            unlink($manifest);
        }
    }

    public function test_reviewed_duplicate_name_settlements_preserve_distinct_ids_and_publication_scope(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        $manifest = tempnam(sys_get_temp_dir(), 'canadamb-selection-');
        try {
            $csv = "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\n"
                ."TST01,Expansion Fixture,Locality,49.98,-101.20,Manitoba\n"
                ."TST02,Expansion Fixture,Locality,54.80,-99.90,Manitoba\n"
                ."TST03,Unselected fixture,Indian Reserve,50.1,-99.1,Manitoba\n";
            file_put_contents($file, $csv);
            file_put_contents($manifest, json_encode(['csv_sha256' => hash('sha256', $csv), 'ids' => ['TST01', 'TST02']]));
            $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest])->assertSuccessful();
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST01']);
            $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest, '--apply' => true])->assertSuccessful();
            $near = Location::where('source_key', 'TST01')->sole();
            $far = Location::where('source_key', 'TST02')->sole();
            $this->assertNotSame($near->id, $far->id);
            $this->assertNotSame($near->slug, $far->slug);
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST03']);
            $this->assertTrue(LocalWeather::supported($near));
            $this->assertContains($near->id, CommunityRadius::within(Location::where('slug', 'elkhorn')->sole(), 50));
            $this->assertNotContains($far->id, CommunityRadius::within($near, 50));
            $this->assertSame('place:'.$near->slug, LocationScope::jobValue($near));
            $member = User::factory()->withLaunchTerms()->create();
            $this->actingAs($member)->post('https://canadamb.ca/community?location='.$far->slug, [
                'title' => 'Imported community scope fixture', 'body' => 'A synthetic publication at the selected community.',
                'category' => 'general', 'location_id' => $near->id,
            ])->assertSessionHasNoErrors()->assertRedirect();
            $thread = CommunityThread::where('title', 'Imported community scope fixture')->sole();
            $this->assertSame($near->id, $thread->location_id);
            $thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
            $this->get('https://canadamb.ca/community?location='.$near->slug)->assertOk()->assertSee($thread->title);
            $this->get('https://canadamb.ca/community?location='.$far->slug)->assertOk()->assertDontSee($thread->title);
            $this->get('https://brandonmb.ca/community?location='.$near->slug)->assertOk()->assertDontSee($thread->title);
            $this->post('https://brandonmb.ca/community', ['title' => 'Invalid local scope', 'body' => 'A synthetic invalid publication.',
                'category' => 'general', 'location_id' => $near->id])->assertSessionHasErrors('location_id');
            $this->post('https://canadamb.ca/communities/preference', ['location' => $near->slug])->assertRedirect();
            $this->get('https://canadamb.ca/jobs?location=place:'.$near->slug)->assertOk();
            $this->get('https://canadamb.ca/businesses?location='.$near->slug.'&radius=50')->assertOk();
            $this->get('https://canadamb.ca/events?location='.$near->slug.'&radius=50')->assertOk();
            $this->artisan('locations:import-cgn', ['file' => $file, '--selection' => $manifest, '--apply' => true])->assertSuccessful();
            $this->assertSame($near->id, Location::where('source_key', 'TST01')->sole()->id);
            $this->assertSame($near->id, $thread->fresh()->location_id);
        } finally {
            unlink($file);
            unlink($manifest);
        }
    }

    public function test_long_imported_slug_fits_existing_public_filter_limits(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        try {
            file_put_contents($file, "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\nTST04,".str_repeat('long place ', 12).",Locality,50.1,-99.1,Manitoba\n");
            $this->artisan('locations:import-cgn', ['file' => $file, '--apply' => true, '--rehearsal-only' => true])->assertSuccessful();
            $place = Location::where('source_key', 'TST04')->sole();
            $this->assertLessThanOrEqual(100, strlen($place->slug));
            $this->assertStringEndsWith('-tst04', $place->slug);
            $this->getJson('https://canadamb.ca/businesses?location='.$place->slug)->assertOk();
        } finally {
            unlink($file);
        }
    }

    public function test_import_is_explicit_and_keeps_the_existing_brandon_id(): void
    {
        $brandon = Location::where('slug', 'brandon')->sole();
        $portal = Site::where('code', 'brandon')->sole();
        $thread = CommunityThread::create(['author_id' => User::factory()->create()->id, 'location_id' => $brandon->id,
            'title' => 'Existing location fixture', 'body' => 'A discussion already connected to Brandon.', 'category' => 'general']);
        $thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
        $sourceCount = DB::table('location_sources')->count();
        $file = tempnam(sys_get_temp_dir(), 'canadamb-cgn-');
        try {
            file_put_contents($file, "CGNDB ID,Geographical Name,Generic Term,Latitude,Longitude,Province - Territory\nGADMZ,Brandon,City,49.83,-99.95,Manitoba\nTST01,Another locality,Locality,50.1,-99.1,Manitoba\nTST02,A lake,Lake,50.1,-99.1,Manitoba\nTST03,Outside,Town,52.1,-99.1,Saskatchewan\n");
            $this->artisan('locations:import-cgn', ['file' => $file])->assertSuccessful();
            $this->assertDatabaseCount('location_sources', $sourceCount);
            $this->assertDatabaseMissing('locations', ['source_key' => 'TST01']);
            for ($i = 0; $i < 2; $i++) {
                $this->artisan('locations:import-cgn', ['file' => $file, '--apply' => true, '--rehearsal-only' => true])->assertSuccessful();
            }
        } finally {
            unlink($file);
        }

        $this->assertDatabaseHas('locations', ['id' => $brandon->id, 'source_key' => 'GADMZ']);
        $this->assertDatabaseHas('locations', ['slug' => 'another-locality-tst01', 'source_key' => 'TST01']);
        $this->assertDatabaseMissing('locations', ['source_key' => 'TST02']);
        $this->assertDatabaseMissing('locations', ['source_key' => 'TST03']);
        $this->assertSame(1, Location::where('source_key', 'TST01')->count());
        $this->assertSame($brandon->id, $thread->fresh()->location_id);
        $this->assertSame($brandon->id, $portal->fresh()->location_id);
        $this->get('https://canadamb.ca/community/'.$thread->id)->assertOk()->assertSee($thread->title);
        $this->get('https://brandonmb.ca/community/'.$thread->id)->assertOk()->assertSee($thread->title);
    }
}
