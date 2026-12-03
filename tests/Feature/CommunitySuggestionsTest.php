<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use App\Support\CommunitySuggestions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommunitySuggestionsTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:rollback', ['--path' => 'database/review-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_known_names_resolve_and_unknown_names_group_by_distinct_member(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $this->assertSame(['location_id' => $brandon->id, 'suggestion_id' => null], CommunitySuggestions::submit($first, '  bRaNdOn  '));
        $this->assertDatabaseCount('community_suggestions', 0);
        $a = CommunitySuggestions::submit($first, 'Fixture  Rural');
        $this->assertSame($a, CommunitySuggestions::submit($first, 'fixture rural'));
        $this->assertSame($a, CommunitySuggestions::submit($second, 'FIXTURE RURAL'));
        CommunitySuggestions::submit($first, 'Another fixture');
        $this->assertDatabaseCount('community_suggestions', 2);
        $this->assertDatabaseCount('community_suggestion_members', 3);
        $this->assertDatabaseMissing('locations', ['name' => 'Fixture Rural']);
        $rank = CommunitySuggestions::ranked()->get();
        $this->assertSame('Fixture Rural', $rank[0]->name);
        $this->assertSame(2, (int) $rank[0]->request_count);
        $this->assertSame(1, (int) $rank[1]->request_count);
        $second->forceFill(['email_verified_at' => null])->save();
        $this->assertSame(1, (int) CommunitySuggestions::ranked()->first()->request_count);
    }

    public function test_ambiguous_names_and_invalid_input_do_not_create_suggestions(): void
    {
        $member = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        Location::create(['name' => 'Brandon', 'slug' => 'brandon-fixture', 'type' => 'locality',
            'province' => 'MB', 'selectable' => true, 'source_id' => $brandon->source_id]);
        foreach (['Brandon', [], '12345', '<script>', "bad\nname", str_repeat('x', 151)] as $value) {
            try {
                CommunitySuggestions::submit($member, $value);
                $this->fail('Invalid or ambiguous name accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('custom_community', $exception->errors());
            }
        }
        $this->assertDatabaseCount('community_suggestions', 0);
        $this->assertDatabaseCount('community_suggestion_members', 0);
    }

    public function test_request_limit_and_cascade_removal(): void
    {
        $member = User::factory()->create();
        for ($i = 1; $i <= 5; $i++) {
            CommunitySuggestions::submit($member, 'Rural fixture '.$i);
        }
        CommunitySuggestions::submit($member, 'rural fixture 1');
        try {
            CommunitySuggestions::submit($member, 'Rural fixture 6');
            $this->fail('Request limit not enforced.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('custom_community', $exception->errors());
        }
        $this->assertDatabaseCount('community_suggestion_members', 5);
        $member->delete();
        $this->assertDatabaseCount('community_suggestion_members', 0);
        $this->assertCount(0, CommunitySuggestions::ranked()->get());
    }
}
