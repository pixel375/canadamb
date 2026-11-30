<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\StagedActivationPlan;
use App\Support\StagedFeatures;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CoreMigrationRehearsalTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->assertTrue(app()->environment('testing'));
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            // Disposable CI database only: do not train operators to roll back populated production tables.
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_core_only_rehearsal_preserves_populated_baseline_and_existing_opt_outs(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $place = Location::where('slug', 'brandon')->sole()->id;
        $site = Site::where('code', 'brandon')->sole()->id;
        $stamp = now()->subDays(10)->toDateTimeString();
        $timestamps = ['created_at' => $stamp, 'updated_at' => $stamp];
        $listing = DB::table('listings')->insertGetId(['user_id' => $seller->id, 'location_id' => $place,
            'category' => 'furniture', 'title' => 'Existing listing', 'description' => 'Preserve this listing.',
            'price_cents' => 12000, 'condition' => 'good', 'status' => 'active'] + $timestamps);
        $conversation = DB::table('conversations')->insertGetId(['listing_id' => $listing, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id] + $timestamps);
        $message = DB::table('messages')->insertGetId(['conversation_id' => $conversation, 'sender_id' => $buyer->id, 'body' => 'Existing private message fixture.'] + $timestamps);
        DB::table('conversations')->where('id', $conversation)->update(['seller_last_read_id' => $message]);
        $event = DB::table('community_events')->insertGetId(['author_id' => $seller->id, 'location_id' => $place, 'title' => 'Existing timed event', 'body' => 'Original event.',
            'category' => 'community', 'organizer' => 'Fixture', 'venue' => 'Hall', 'starts_at' => '2027-01-15 18:00:00', 'ends_at' => '2027-01-15 20:00:00', 'status' => 'approved'] + $timestamps);
        $thread = DB::table('community_threads')->insertGetId(['author_id' => $seller->id, 'location_id' => $place, 'title' => 'Existing thread', 'body' => 'Original discussion.', 'category' => 'general', 'status' => 'approved'] + $timestamps);
        $reply = DB::table('community_replies')->insertGetId(['thread_id' => $thread, 'author_id' => $buyer->id, 'body' => 'Original reply.', 'status' => 'approved'] + $timestamps);
        DB::table('community_thread_follows')->insert(['thread_id' => $thread, 'user_id' => $seller->id, 'created_at' => $stamp]);
        DB::table('community_notifications')->insert(['user_id' => $seller->id, 'reply_id' => $reply, 'read_at' => null, 'created_at' => $stamp]);
        $baseline = [];
        foreach (['users', 'listings', 'conversations', 'messages', 'community_events', 'community_threads', 'community_replies', 'community_thread_follows', 'community_notifications', 'network_configuration'] as $table) {
            $baseline[$table] = [Schema::getColumnListing($table), DB::table($table)->get()->map(fn ($row) => (array) $row)->all()];
        }
        $plan = StagedActivationPlan::inspect();
        $this->assertSame([], $plan['blockers']);
        $core = array_keys(array_filter($plan['migrations'], fn ($item) => $item['group'] === 'core'));
        $this->assertCount(29, $core);
        $paths = array_map(fn ($name) => 'database/proposed-migrations/'.$name.'.php', $core);
        $early = array_values(array_filter($paths, fn ($path) => strcmp(basename($path), '2026_11_29_000027') < 0));
        $late = array_values(array_diff($paths, $early));
        $this->assertCount(24, $early);
        $this->assertCount(5, $late);
        $this->artisan('migrate', ['--path' => $early])->assertSuccessful();
        $search = DB::table('marketplace_searches')->insertGetId(['user_id' => $buyer->id, 'site_id' => $site, 'name' => 'Existing search', 'filters' => '{"q":"desk"}', 'filter_key' => hash('sha256', 'fixture')] + $timestamps);
        $this->artisan('migrate', ['--path' => $late])->assertSuccessful();
        foreach ($baseline as $table => [$columns, $rows]) {
            $this->assertEquals($rows, DB::table($table)->get($columns)->map(fn ($row) => (array) $row)->all(), $table);
        }
        $this->assertDatabaseHas('conversations', ['id' => $conversation, 'inquiry_key' => null, 'direct_kind' => null, 'buyer_archived_at' => null, 'seller_archived_at' => null]);
        $this->assertDatabaseHas('community_events', ['id' => $event, 'date_only' => false]);
        $this->assertDatabaseHas('marketplace_searches', ['id' => $search, 'name' => 'Existing search', 'alerts' => false, 'checked_at' => null]);
        foreach (['advertising_campaigns', 'business_entitlements', 'commercial_payment_attempts', 'commercial_payment_events'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $plan = StagedActivationPlan::inspect();
        $this->assertSame([], $plan['blockers'], json_encode($plan['blockers']));
        foreach ($plan['migrations'] as $migration) {
            $this->assertSame($migration['group'] === 'core', $migration['schema_ready'], json_encode($migration));
            foreach ($migration['flags'] as $flag) {
                $this->assertFalse($flag['configured']);
            }
        }
        $this->assertFalse(StagedFeatures::inspect()['marketplace_search_alerts']['ready']);
        $this->assertSame(['marketplace_searches'], $plan['migrations']['2026_11_29_000027_add_marketplace_search_alerts']['flags']['marketplace_search_alerts']['dependencies']);
        config(['network.marketplace_search_alerts' => true]);
        $this->artisan('network:staged-plan')->assertFailed();
        config(['network.marketplace_searches' => true]);
        $this->artisan('network:staged-plan')->assertSuccessful();
        config(['network.marketplace_search_alerts' => false, 'network.marketplace_searches' => false]);
        $history = DB::table('migrations')->count();
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $this->assertSame($history, DB::table('migrations')->count());
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('marketplace_searches', 1);
    }

    public function test_recorded_schema_with_missing_foreign_key_is_drift_even_with_flags_off(): void
    {
        $path = 'database/proposed-migrations/2026_11_26_000015_create_user_signup_locations.php';
        $this->artisan('migrate', ['--path' => [$path]])->assertSuccessful();
        $this->assertTrue(StagedFeatures::inspect()['signup_locations']['schema_ready']);
        Schema::table('user_signup_locations', function (Blueprint $table) {
            $table->dropForeign(['location_id']);
        });
        $feature = StagedFeatures::inspect()['signup_locations'];
        $this->assertTrue($feature['recorded']);
        $this->assertFalse($feature['configured']);
        $this->assertTrue($feature['drift']);
        $this->assertContains('Missing or incorrect foreign key: user_signup_locations.location_id', $feature['problems']);
        $this->artisan('network:staged-plan')->assertFailed();
    }

    public function test_commercial_migrations_can_be_rehearsed_separately_without_core_schema(): void
    {
        $plan = StagedActivationPlan::inspect();
        $commercial = array_keys(array_filter($plan['migrations'], fn ($item) => $item['group'] === 'commercial'));
        $this->assertCount(2, $commercial);
        $this->artisan('migrate', ['--path' => array_map(fn ($name) => 'database/proposed-migrations/'.$name.'.php', $commercial)])->assertSuccessful();
        $plan = StagedActivationPlan::inspect();
        $this->assertSame([], $plan['blockers'], json_encode($plan['blockers']));
        foreach ($plan['migrations'] as $migration) {
            $this->assertSame($migration['group'] === 'commercial', $migration['schema_ready'], json_encode($migration));
        }
        $this->assertFalse(Schema::hasTable('content_reports'));
        $this->assertFalse(config('network.commercial_planning_records'));
        $this->assertFalse(config('network.commercial_test_checkout'));
    }

    public function test_nullable_only_conversation_change_is_drift_even_with_flags_off(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->unsignedBigInteger('listing_id')->nullable()->change();
        });
        $feature = StagedFeatures::inspect()['extended_messaging'];
        $this->assertFalse($feature['configured']);
        $this->assertFalse($feature['schema_ready']);
        $this->assertTrue($feature['drift']);
        $this->artisan('network:staged-plan')->assertFailed();
        $this->artisan('network:staged-features')->assertFailed();
    }
}
