<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use App\Support\BusinessMatches;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessImportMatchingScaleTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_import_dry_run_reuses_one_match_index_on_a_large_directory(): void
    {
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $scale = 12000;
        for ($offset = 0; $offset < $scale; $offset += 300) {
            $profiles = [];
            for ($i = $offset; $i < $offset + 300; $i++) {
                $profiles[] = ['slug' => 'matcher-fixture-'.$i, 'category' => 'services', 'status' => 'active',
                    'name' => 'Fixture '.substr(hash('sha256', (string) $i), 0, 12), 'phone' => '204555'.sprintf('%04d', $i % 10000),
                    'website' => 'https://fixture-'.$i.'.example.test/'];
            }
            DB::table('businesses')->insert($profiles);
            $ids = Business::whereIn('slug', array_column($profiles, 'slug'))->pluck('id', 'slug');
            $branches = [];
            for ($i = $offset; $i < $offset + 300; $i++) {
                $branches[] = ['business_id' => $ids['matcher-fixture-'.$i], 'location_id' => $i % 3 === 0 ? $brandon->id : $winnipeg->id,
                    'address' => (10000 + $i).' Display Street'];
            }
            DB::table('business_locations')->insert($branches);
        }

        $claimed = Business::create(['slug' => 'existing-garden-centre', 'name' => 'Existing Garden Centre', 'category' => 'retail',
            'website' => 'https://gardencentre.example.test/', 'status' => 'active']);
        $claimed->members()->attach(User::factory()->create(), ['role' => 'owner']);
        $branch = $claimed->locations()->create(['location_id' => $brandon->id, 'address' => 'Suite 2, 12 Main St., Brandon MB R7A 1B1',
            'phone' => '+1 (204) 777-0142']);
        DB::enableQueryLog();
        $lookupStarted = hrtime(true);
        $web = BusinessMatches::find(['name' => 'Existing Garden Centre', 'address' => '2-12 Main Street',
            'phone' => '204-777-0142', 'website' => 'https://gardencentre.example.test'], $brandon, true);
        $webReads = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();
        $this->assertTrue($web['blocked']);
        $this->assertSame($branch->id, $web['matches'][$claimed->id]['branch']);
        $this->assertLessThanOrEqual(18, $webReads);
        fwrite(STDERR, sprintf("\nBusiness creation matching %s: %d existing branches, %d directory reads, %.3f s\n",
            DB::getDriverName(), $scale + 1, $webReads, (hrtime(true) - $lookupStarted) / 1e9));

        $csv = tempnam(sys_get_temp_dir(), 'business-matching-scale-');
        $stream = fopen($csv, 'wb');
        fputcsv($stream, ['external_key', 'name', 'category', 'location', 'address', 'website', 'phone'], escape: '');
        fputcsv($stream, ['claimed-local', 'Existing Garden Centre', 'retail', 'brandon', '2-12 Main Street', '', ''], escape: '');
        fputcsv($stream, ['claimed-phone', 'Different proposed storefront', 'retail', 'winnipeg', '8 New Avenue', '', '204-777-0142'], escape: '');
        fputcsv($stream, ['claimed-website', 'New candidate name', 'retail', 'winnipeg', '10 New Avenue', 'https://www.gardencentre.example.test/location', ''], escape: '');
        for ($i = 0; $i < 200; $i++) {
            fputcsv($stream, ['candidate-'.$i, 'Distinct '.substr(hash('sha256', 'candidate-'.$i), 0, 18), 'retail',
                'brandon', (20000 + $i).' Candidate Road', 'https://candidate-'.$i.'.example.test', ''], escape: '');
        }
        fclose($stream);

        DB::enableQueryLog();
        $started = hrtime(true);
        try {
            $this->artisan('businesses:import', [
                'file' => $csv, '--source' => 'Scale fixture', '--license' => 'Test fixture', '--url' => 'https://fixtures.example.test/places',
                '--pending' => true, '--dry-run' => true,
            ])->expectsOutput('Created 200 branches. Skipped 0 duplicates.')
                ->expectsOutput('Held 3 rows for duplicate review.')->expectsOutput('Dry run: no records retained.')->assertSuccessful();
            $reads = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'business_locations')
                && str_contains($query['query'], ' as ')
                && str_contains($query['query'], 'join'))->count();
            $this->assertLessThanOrEqual(26, $reads);
            fwrite(STDERR, sprintf("\nBusiness import matching %s: %d existing branches, 203 rows, %d directory reads, %.2f s\n",
                DB::getDriverName(), $scale + 1, $reads, (hrtime(true) - $started) / 1e9));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
            unlink($csv);
        }
        $this->assertDatabaseCount('businesses', $scale + 1);
        $this->assertDatabaseCount('business_locations', $scale + 1);
        $this->assertDatabaseCount('business_sources', 0);
        $this->assertDatabaseCount('business_import_runs', 0);
        $this->assertNull($branch->fresh()->source_id);
        $this->assertSame('https://gardencentre.example.test/', $claimed->fresh()->website);
    }
}
