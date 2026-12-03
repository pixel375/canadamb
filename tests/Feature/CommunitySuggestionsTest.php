<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use App\Support\CommunitySuggestions;
use App\Support\RetentionInventory;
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

    public function test_admin_queue_and_review_actions_are_gated_and_create_only_explicitly_reviewed_locations(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $id = CommunitySuggestions::submit($member, 'Review fixture')['suggestion_id'];
        $url = 'https://canadamb.ca/admin/community-suggestions';
        $this->actingAs($admin)->get($url)->assertNotFound();
        config(['network.community_suggestions' => true]);
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Review fixture')->assertDontSee($member->email);
        $this->get('https://brandonmb.ca/admin/community-suggestions')->assertNotFound();
        $this->postJson($url.'/'.$id, ['action' => 'add'])->assertUnprocessable();
        $this->assertDatabaseMissing('locations', ['name' => 'Review fixture']);
        $data = ['action' => 'add', 'review_note' => 'Verified Manitoba community against an official source.', 'confirm' => '1'];
        $this->post($url.'/'.$id, $data)->assertRedirect($url)->assertSessionHasNoErrors();
        $location = Location::where('name', 'Review fixture')->sole();
        $this->assertDatabaseHas('community_suggestions', ['id' => $id, 'location_id' => $location->id, 'status' => 'approved']);
        $this->assertSame(['location_id' => $location->id, 'suggestion_id' => null], CommunitySuggestions::submit($member, 'REVIEW fixture'));
        $this->post($url.'/'.$id, $data)->assertStatus(409);
        $this->assertDatabaseHas('audit_logs', ['action' => 'community-suggestion.reviewed', 'actor_id' => $admin->id]);
        $other = CommunitySuggestions::submit($member, 'Alternate fixture')['suggestion_id'];
        $this->post($url.'/'.$other, array_replace($data, ['action' => 'link', 'location_id' => $location->id]))->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertSame(['location_id' => $location->id, 'suggestion_id' => null], CommunitySuggestions::submit($member, 'alternate fixture'));
        $this->assertSame(1, Location::where('name', 'Review fixture')->count());
    }

    public function test_direct_review_cannot_bypass_verified_member_ranking(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $id = CommunitySuggestions::submit($member, 'Private unverified fixture')['suggestion_id'];
        $member->forceFill(['email_verified_at' => null])->save();
        config(['network.community_suggestions' => true]);
        $url = 'https://canadamb.ca/admin/community-suggestions';
        $this->actingAs($admin)->get($url)->assertOk()->assertDontSee('Private unverified fixture');
        $data = ['action' => 'add', 'review_note' => 'Verified Manitoba community against an official source.', 'confirm' => '1'];
        $this->postJson($url.'/'.$id, $data)->assertNotFound();
        $member->delete();
        $this->postJson($url.'/'.$id, $data)->assertNotFound();
        $this->assertDatabaseMissing('locations', ['name' => 'Private unverified fixture']);
        $this->assertDatabaseHas('community_suggestions', ['id' => $id, 'status' => 'pending']);
    }

    public function test_verified_member_can_request_a_community_without_changing_browse_scope(): void
    {
        $member = User::factory()->create();
        $url = 'https://canadamb.ca/communities';
        $data = ['location' => 'other-rural', 'custom_community' => 'Rural preference fixture'];
        $this->actingAs($member)->get($url)->assertOk()->assertDontSee('Other / Rural');
        $this->post($url.'/preference', $data)->assertForbidden();
        config(['network.community_suggestions' => true]);
        $this->get($url)->assertOk()->assertSee('Other / Rural');
        $this->post($url.'/preference', ['location' => 'other-rural'])->assertSessionHasErrors('custom_community');
        $this->post($url.'/preference', array_replace($data, ['custom_community' => '  bRaNdOn  ']))
            ->assertRedirect('/?location=brandon');
        $this->post($url.'/preference', $data)->assertRedirect('/communities')->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Community requested. Your current browsing location is unchanged.');
        $this->assertDatabaseCount('community_suggestions', 1);
        $this->assertDatabaseMissing('locations', ['name' => 'Rural preference fixture']);
        $this->post('https://brandonmb.ca/communities/preference', $data)->assertNotFound();
        $unverified = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($unverified)->get($url)->assertOk()->assertDontSee('Other / Rural');
        $this->post($url.'/preference', $data)->assertForbidden();
        $this->assertDatabaseCount('community_suggestion_members', 1);
    }

    public function test_community_request_export_is_private_and_works_when_intake_is_disabled(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $mine = CommunitySuggestions::submit($member, 'My rural fixture')['suggestion_id'];
        CommunitySuggestions::submit($other, 'Private other fixture');
        $url = 'https://canadamb.ca/account/data-export';
        $this->actingAs($member)->get($url)->assertOk()->assertSee('Community requests (1)');
        $this->post($url, ['section' => 'community-requests', 'current_password' => 'password', 'user_id' => $other->id])
            ->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.export_id', $mine)
            ->assertJsonPath('records.0.name', 'My rural fixture')->assertJsonMissingPath('records.0.reviewer_id')
            ->assertJsonMissingPath('records.0.review_note')->assertDontSee('Private other fixture');
    }

    public function test_publication_custom_names_never_fall_back_to_province_wide_or_create_unreviewed_content(): void
    {
        config(['network.community_suggestions' => true, 'network.property_drafts' => true]);
        $member = User::factory()->create();
        $main = 'https://canadamb.ca';
        $brandon = Location::where('slug', 'brandon')->sole();
        $this->actingAs($member);
        foreach (['/marketplace/new', '/community/new', '/community/new?type=event', '/account/properties/new'] as $path) {
            $this->get($main.$path)->assertOk()->assertSee('Other / Rural');
        }
        $this->get('https://brandonmb.ca/marketplace/new')->assertOk()->assertDontSee('Other / Rural');
        $forms = [
            '/marketplace' => ['listings', ['title' => 'Rural table fixture', 'description' => 'A solid wood table.', 'category' => 'furniture', 'condition' => 'good', 'price' => '20']],
            '/community' => ['community_threads', ['title' => 'Rural discussion fixture', 'body' => 'A sufficiently long discussion body.', 'category' => 'general']],
            '/events' => ['community_events', ['title' => 'Rural event fixture', 'body' => 'A sufficiently long event description.', 'category' => 'community', 'organizer' => 'Fixture organizer', 'venue' => 'Fixture hall', 'starts_at' => now('America/Winnipeg')->addWeek()->setTime(12, 0)->format('Y-m-d\\TH:i')]],
            '/account/properties' => ['property_listings', ['title' => 'Rural property fixture', 'description' => 'A sufficiently long property description.', 'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner', 'price' => '100000']],
        ];
        foreach ($forms as $path => [$table, $data]) {
            $this->postJson($main.$path, $data + ['location_id' => 'other-rural', 'custom_community' => 'Unlisted publication fixture'])
                ->assertUnprocessable()->assertJsonValidationErrors('custom_community');
            $this->assertDatabaseCount($table, 0);
            $this->post($main.$path, $data + ['location_id' => 'other-rural', 'custom_community' => '  bRaNdOn  '])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseHas($table, ['title' => $data['title'], 'location_id' => $brandon->id]);
        }
        $this->assertDatabaseCount('community_suggestions', 1);
        $this->assertDatabaseCount('community_suggestion_members', 1);
        $this->assertDatabaseMissing('locations', ['name' => 'Unlisted publication fixture']);
    }

    public function test_publication_custom_names_are_rejected_on_local_portals_and_when_disabled(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member);
        config(['network.community_suggestions' => true]);
        $discussion = ['title' => 'Rural bypass fixture', 'body' => 'A sufficiently long discussion body.', 'category' => 'general', 'location_id' => 'other-rural', 'custom_community' => 'Local bypass fixture'];
        $this->postJson('https://brandonmb.ca/community', $discussion)
            ->assertUnprocessable()->assertJsonValidationErrors('location_id');
        config(['network.community_suggestions' => false]);
        $this->postJson('https://canadamb.ca/community', array_replace($discussion, ['custom_community' => 'Disabled bypass fixture']))
            ->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->assertDatabaseCount('community_suggestions', 0);
        $this->assertDatabaseCount('community_suggestion_members', 0);
        $this->assertDatabaseCount('community_threads', 0);
    }

    public function test_inline_request_only_returns_canonical_choice_or_pending_without_content(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member);
        $url = 'https://canadamb.ca/communities/request';
        $this->postJson($url, ['custom_community' => 'Inline rural fixture'])->assertNotFound();
        config(['network.community_suggestions' => true]);
        $brandon = Location::where('slug', 'brandon')->sole();
        $this->postJson($url, ['custom_community' => '  bRaNdOn  '])->assertOk()
            ->assertJsonPath('status', 'available')->assertJsonPath('location_id', $brandon->id)->assertJsonPath('exact', true);
        $this->postJson($url, ['custom_community' => 'Inline rural fixture', 'title' => 'Do not persist this', 'user_id' => 99999])
            ->assertOk()->assertExactJson(['status' => 'pending'])->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($url, ['custom_community' => 'INLINE rural fixture'])->assertOk()->assertExactJson(['status' => 'pending']);
        $this->assertDatabaseCount('community_suggestions', 1);
        $this->assertDatabaseCount('community_suggestion_members', 1);
        $this->assertDatabaseCount('community_threads', 0);
        $this->assertDatabaseCount('listings', 0);
        $this->postJson('https://brandonmb.ca/communities/request', ['custom_community' => 'Local inline fixture'])->assertNotFound();
        $unverified = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($unverified)->postJson($url, ['custom_community' => 'Unverified inline fixture'])->assertForbidden();
        $this->assertDatabaseCount('community_suggestions', 1);
    }

    public function test_new_business_uses_only_canonical_reviewed_communities(): void
    {
        config(['network.community_suggestions' => true]);
        $member = User::factory()->create();
        $this->actingAs($member);
        $url = 'https://canadamb.ca/account/businesses';
        $this->get($url.'/new')->assertOk()->assertSee('Other / Rural')->assertSee('Request community');
        $this->get('https://brandonmb.ca/account/businesses/new')->assertOk()->assertDontSee('Other / Rural');
        $data = ['name' => 'Rural business fixture', 'category' => 'services', 'address' => '123 Fixture Road', 'location_id' => 'other-rural'];
        $this->postJson($url, $data + ['custom_community' => 'Unlisted business fixture'])
            ->assertUnprocessable()->assertJsonValidationErrors('custom_community');
        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('business_locations', 0);
        $this->assertDatabaseCount('community_suggestions', 1);
        $this->post($url, $data + ['custom_community' => '  bRaNdOn  '])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('businesses', ['name' => $data['name'], 'status' => 'pending']);
        $this->assertDatabaseHas('business_locations', ['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => $data['address']]);
        $this->assertDatabaseCount('community_suggestion_members', 1);
    }

    public function test_retention_inventory_counts_old_requests_without_removing_records(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $orphan = CommunitySuggestions::submit($member, 'Orphan rural fixture')['suggestion_id'];
        $linked = CommunitySuggestions::submit($other, 'Referenced rural fixture')['suggestion_id'];
        DB::table('community_suggestions')->update(['created_at' => now()->subDays(91)]);
        DB::table('community_suggestion_members')->update(['created_at' => now()->subDays(91)]);
        DB::table('pending_signup_communities')->insert(['user_id' => $other->id, 'suggestion_id' => $linked, 'created_at' => now()->subDays(91)]);
        $member->delete();
        $other->forceFill(['email_verified_at' => null])->save();
        DB::table('community_suggestion_members')->where('user_id', $other->id)->delete();
        $counts = RetentionInventory::inspect(90);
        $this->assertSame(2, $counts['Pending community suggestions']);
        $this->assertSame(1, $counts['Pending community suggestions without member or signup references']);
        $this->assertSame(1, $counts['Pending signup community references']);
        $this->assertDatabaseHas('community_suggestions', ['id' => $orphan]);
        $this->assertDatabaseHas('community_suggestions', ['id' => $linked]);
        $this->assertDatabaseHas('pending_signup_communities', ['user_id' => $other->id, 'suggestion_id' => $linked]);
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
