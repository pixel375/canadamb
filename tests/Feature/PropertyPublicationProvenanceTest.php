<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use App\Support\Audit;
use App\Support\ContentReports;
use App\Support\LaunchTerms;
use App\Support\NetworkSettings;
use App\Support\PreviewContentReview;
use App\Support\RetentionInventory;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PropertyPublicationProvenanceTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations/2026_11_24_000003_create_content_reports.php'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations/2026_11_30_000028_create_property_publication_snapshots.php'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-publication-migrations'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-property-report-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('content_reports')->where('target_type', 'property')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-property-report-migrations'])->assertSuccessful();
            DB::table('property_publication_history')->delete();
            DB::table('property_automatic_publications')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-publication-migrations'])->assertSuccessful();
            DB::table('property_publication_photos')->delete();
            DB::table('property_publications')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations/2026_11_30_000028_create_property_publication_snapshots.php'])->assertSuccessful();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations/2026_11_24_000003_create_content_reports.php'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_private_property_preview_discovery_matches_actual_availability_on_both_portals(): void
    {
        config([
            'network.prelaunch' => true,
            'network.prelaunch_password_hash' => password_hash('preview-fixture', PASSWORD_BCRYPT, ['cost' => 4]),
            'network.private_property_preview' => true,
            'network.real_estate_public_listings' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
        ]);

        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get("https://$host/real-estate")->assertForbidden();
            $response = $this->post("https://$host/prelaunch-access", ['preview_password' => 'preview-fixture'])->assertStatus(303);
            $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === '__Host-canadamb-preview');
            $this->assertNotNull($cookie);
            $this->withUnencryptedCookie('__Host-canadamb-preview', $cookie->getValue());
            $this->get("https://$host/")->assertOk()->assertDontSee('Listings coming soon');
            $this->get("https://$host/marketplace")->assertOk()->assertSee('Browse Real Estate listings')->assertDontSee('Browse Real Estate categories, listings coming later');
            $this->get("https://$host/real-estate")->assertOk()->assertSee('Browse by property type')
                ->assertSee('class="header-search" action="/real-estate"', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_current_site_terms_are_required_before_property_publication(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true, 'network.property_publication_lifecycle' => true]);
        $owner = User::factory()->create();
        $item = $this->draft($owner);
        $path = 'https://brandonmb.ca/account/properties/'.$item->id;
        $this->actingAs($owner)->post($path.'/publish', $this->submission($item))->assertRedirect('/account/terms')->assertStatus(303);
        $this->assertSame('draft', $item->fresh()->status);
        $this->assertDatabaseCount('property_publications', 0);
    }

    public function test_terms_accepted_on_network_allow_owner_rental_to_publish_on_local_site(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true, 'network.property_publication_lifecycle' => true]);
        $owner = User::factory()->create();
        $item = $this->draft($owner);
        $item->update(['transaction' => 'rent', 'seller_type' => 'landlord', 'price_cents' => 150000]);
        $this->actingAs($owner)->post('https://canadamb.ca/account/terms', [
            'terms_accepted' => 1, 'terms_version' => LaunchTerms::VERSION,
        ])->assertRedirect('/account/settings')->assertStatus(303);
        $this->post('https://brandonmb.ca/account/properties/'.$item->id.'/publish', $this->submission($item))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('published', $item->fresh()->status);
        $this->get('https://brandonmb.ca/real-estate/'.$item->id)->assertOk()->assertDontSee('Private fixture road');
        $site = Site::with('domain')->where('code', 'brandon')->sole();
        $review = app(PreviewContentReview::class)->records($site, 'property', ['reference' => $item->id]);
        $this->assertSame(1, $review->total());
        $this->assertSame($item->title, $review->items()[0]['label']);
        $this->assertStringNotContainsString('Private fixture road', json_encode($review->items(), JSON_THROW_ON_ERROR));
    }

    public function test_owner_can_complete_sales_and_rentals_without_exposing_retained_snapshots(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true, 'network.property_publication_lifecycle' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();

        foreach (['sale' => 'sold', 'rent' => 'rented'] as $transaction => $status) {
            $item = $this->draft($owner);
            $item->update(['transaction' => $transaction]);
            $path = 'https://brandonmb.ca/account/properties/'.$item->id;
            $this->actingAs($owner)->post($path.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
            $version = $item->fresh()->contentVersion();
            $this->actingAs($other)->postJson($path.'/complete', ['version' => $version])->assertNotFound();
            $this->actingAs($owner)->postJson($path.'/complete', ['version' => str_repeat('0', 64)])->assertConflict();
            $this->post($path.'/complete', ['version' => $version])->assertRedirect('/account/properties/'.$item->id);
            $this->assertSame($status, $item->fresh()->status);
            $this->assertDatabaseHas('property_publications', ['property_listing_id' => $item->id]);
            $this->postJson($path.'/complete', ['version' => $version])->assertConflict();

            foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
                $this->get('https://'.$host.'/real-estate/'.$item->id)->assertNotFound();
            }
        }
    }

    public function test_visible_property_inquiry_uses_member_messages_and_respects_advertiser_preferences(): void
    {
        $paths = [
            'database/proposed-migrations/2026_11_25_000009_extend_conversations_for_inquiries.php',
            'database/proposed-migrations/2026_11_26_000021_create_direct_message_preferences.php',
        ];
        $this->artisan('migrate', ['--path' => $paths])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () use ($paths) {
            DB::table('messages')->delete();
            DB::table('conversations')->delete();
            DB::table('direct_message_preferences')->delete();
            $this->artisan('migrate:rollback', ['--path' => $paths])->assertSuccessful();
        });
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true,
            'network.property_publication_lifecycle' => true, 'network.extended_messaging' => true, 'network.direct_messaging' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $reader = User::factory()->withLaunchTerms()->create();
        $item = $this->draft($owner);
        $account = 'https://brandonmb.ca/account/properties/'.$item->id;
        $detail = 'https://brandonmb.ca/real-estate/'.$item->id;
        $this->actingAs($owner)->post($account.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $this->get($detail)->assertOk()->assertDontSee('Message advertiser');
        $this->actingAs($reader)->get($detail)->assertOk()->assertDontSee('Message advertiser');
        $this->postJson($detail.'/message', ['body' => 'Can I see the property?'])->assertNotFound();
        $this->assertDatabaseCount('messages', 0);

        DB::table('direct_message_preferences')->insert([
            'user_id' => $owner->id, 'member_messages' => true, 'official_messages' => false, 'updated_at' => now(),
        ]);
        $this->get($detail)->assertOk()->assertSee('Message advertiser');
        $compose = $this->get($detail.'/message')->assertOk()->assertSee($item->title)->assertDontSee('Private fixture road')
            ->assertDontSee($owner->email);
        $this->assertDatabaseCount('messages', 0);
        $payload = ['body' => 'Can I see the property?', 'submission' => $compose->viewData('submission')];
        $sent = $this->post($detail.'/message', $payload);
        $thread = DB::table('conversations')->sole();
        $sent->assertRedirect('/account/messages/'.$thread->id);
        $this->assertDatabaseHas('conversations', ['id' => $thread->id, 'buyer_id' => $reader->id,
            'seller_id' => $owner->id, 'direct_kind' => 'property']);
        $this->assertStringStartsWith('property:'.$item->id.':', $thread->inquiry_key);
        $this->post($detail.'/message', $payload)->assertRedirect('/account/messages/'.$thread->id);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('messages', ['conversation_id' => $thread->id, 'sender_id' => $reader->id, 'body' => 'Can I see the property?']);
        DB::table('direct_message_preferences')->where('user_id', $owner->id)->update(['member_messages' => false]);
        $this->get($detail.'/message')->assertNotFound();
        $this->postJson($detail.'/message', $payload)->assertNotFound();
        DB::table('direct_message_preferences')->where('user_id', $owner->id)->update(['member_messages' => true]);
        $this->actingAs($owner)->get('https://canadamb.ca/account/messages/'.$thread->id)
            ->assertOk()->assertSee($item->title)->assertSee('Can I see the property?')->assertDontSee('Private fixture road');
        $this->post($account.'/withdraw-publication', ['version' => $item->fresh()->contentVersion(), 'confirm_withdraw' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($reader)->get($detail.'/message')->assertNotFound();
        $this->postJson($detail.'/message', ['body' => 'Is it still available?'])->assertNotFound();
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_property_reports_preserve_the_snapshot_until_an_audited_network_review(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true,
            'network.property_publication_lifecycle' => true, 'network.content_reports' => true]);
        $owner = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $reader = User::factory()->create();
        $item = $this->draft($owner);
        $path = 'https://brandonmb.ca/account/properties/'.$item->id;
        $public = 'https://brandonmb.ca/real-estate/'.$item->id;
        $report = '/account/report/property/'.$item->id;
        $payload = ['reason' => 'misleading', 'explanation' => 'Please independently review this advertisement.'];
        $this->actingAs($reader)->get('https://brandonmb.ca'.$report)->assertNotFound();
        $this->actingAs($owner)->post($path.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $this->get($public)->assertOk()->assertDontSee('href="'.$report.'"', false);
        $this->post('https://brandonmb.ca'.$report, $payload)->assertNotFound();
        $this->actingAs($reader)->get($public)->assertOk()->assertSee('href="'.$report.'"', false);
        $payload['generation'] = ContentReports::propertyEvidence($item->id)['target_generation'];
        $this->get('https://canadamb.ca'.$report)->assertOk()->assertDontSee('Private fixture road')->assertSee($payload['generation']);
        $this->post('https://brandonmb.ca'.$report, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('content_reports')->where('target_type', 'property')->value('id');
        $queue = 'https://canadamb.ca/admin/content-reports';
        $this->postJson($queue.'/'.$id, ['note' => 'Unprivileged reviewer attempt.'])->assertForbidden();
        $this->actingAs($owner)->get($queue)->assertOk()->assertSee($payload['explanation']);
        $this->postJson($path.'/renew', $this->submission($item))->assertStatus(409);
        $this->postJson($path.'/reopen', ['version' => $item->fresh()->contentVersion(), 'confirm_reopen' => 1])->assertStatus(409);
        $this->get($public)->assertOk();
        $this->get($queue)->assertOk()->assertSee($item->title)->assertDontSee('Private fixture road')
            ->assertSee('Mark reviewed');
        $this->post($queue.'/'.$id, [
            'moderation_action' => 'remove', 'target_version' => $item->fresh()->contentVersion(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($public)->assertNotFound();
        $this->get($queue)->assertOk()->assertSee($item->title)->assertDontSee('Private fixture road');
        $this->assertDatabaseHas('content_reports', ['id' => $id, 'status' => 'resolved', 'reviewer_id' => $owner->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.own-submission-reviewed', 'actor_id' => $owner->id]);
        $this->get($public)->assertNotFound();
    }

    public function test_property_reports_bind_to_the_displayed_generation_and_preserve_historical_copy(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true,
            'network.property_publication_lifecycle' => true, 'network.content_reports' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $reader = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $item = $this->draft($owner);
        $path = 'https://brandonmb.ca/account/properties/'.$item->id;
        $report = '/account/report/property/'.$item->id;
        $queue = 'https://canadamb.ca/admin/content-reports';
        $this->actingAs($owner)->post($path.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $original = ContentReports::propertyEvidence($item->id)['target_generation'];
        $payload = ['reason' => 'misleading', 'explanation' => 'Please review this particular version.', 'generation' => $original];
        $this->actingAs($reader)->get('https://brandonmb.ca'.$report)->assertOk()->assertSee($original);
        $this->post('https://brandonmb.ca'.$report, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('https://canadamb.ca'.$report, $payload)->assertRedirect();
        $first = DB::table('content_reports')->where('target_type', 'property')->sole();
        $this->actingAs($admin)->post($queue.'/'.$first->id, ['note' => 'Independent review completed.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($path.'/reopen', ['version' => $item->fresh()->contentVersion(), 'confirm_reopen' => 1])->assertRedirect();
        $item->refresh()->update(['title' => 'Second version fixture']);
        $this->post($path.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $current = ContentReports::propertyEvidence($item->id)['target_generation'];
        $this->assertNotSame($original, $current);
        $this->actingAs($reader)->postJson('https://brandonmb.ca'.$report, $payload)->assertStatus(409);
        $this->get('https://canadamb.ca'.$report)->assertOk()->assertSee($current)->assertDontSee('You have already reported this content.');
        $payload['generation'] = $current;
        $this->post('https://canadamb.ca'.$report, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('content_reports', 2);
        $inventory = RetentionInventory::inspect(30);
        $this->assertSame(1, $inventory['Pending property reports with captured evidence (all ages)']);
        $this->assertSame(0, $inventory['Pending property reports without captured evidence (all ages)']);
        $this->assertSame(1, $inventory['Historical automatic property authority references (all ages)']);
        $this->actingAs($admin)->get($queue.'?reference='.$first->id)->assertOk()
            ->assertSee('Publication writer fixture')->assertDontSee('Second version fixture')->assertDontSee('Private fixture road');
        $this->get($queue.'?status=pending')->assertOk()->assertSee('Second version fixture')->assertDontSee('Publication writer fixture');
    }

    public function test_renewal_and_editing_retire_previous_approval_and_keep_listing_identity(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true, 'network.property_publication_lifecycle' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $item = $this->draft($member);
        $path = 'https://brandonmb.ca/account/properties/'.$item->id;
        $public = 'https://brandonmb.ca/real-estate/'.$item->id;
        $this->actingAs($member)->post($path.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $previous = DB::table('property_publications')->where('property_listing_id', $item->id)->sole();
        $this->travel(61)->days();
        $this->get($public)->assertNotFound();
        $this->get($path)->assertOk()->assertSee('Expired on')->assertSee('Renew advertisement');
        $version = $this->submission($item);
        $this->post($path.'/renew', $version)->assertRedirect()->assertSessionHasNoErrors();
        $this->get($public)->assertOk();
        $this->assertDatabaseHas('property_publication_history', ['property_listing_id' => $item->id, 'owner_id' => $member->id, 'reason' => 'renewal']);
        $this->assertNotSame($previous->authority_reference, DB::table('property_publications')->where('property_listing_id', $item->id)->value('authority_reference'));
        $this->postJson($path.'/renew', $version)->assertStatus(409);
        $this->post($path.'/reopen', ['version' => $item->fresh()->contentVersion(), 'confirm_reopen' => 1])->assertRedirect('/account/properties/'.$item->id.'/edit');
        $this->get($public)->assertNotFound();
        $this->assertSame('draft', $item->fresh()->status);
        $this->assertDatabaseCount('property_publication_history', 2);
        $item->refresh()->update(['title' => 'Updated listing fixture']);
        $this->post($path.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $this->get($public)->assertOk()->assertSee('Updated listing fixture')->assertDontSee('Publication writer fixture');
        $this->travelBack();
    }

    public function test_renewal_obeys_new_manual_policy_and_cannot_restore_revoked_listing(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true, 'network.property_publication_lifecycle' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $item = $this->draft($member);
        $path = 'https://brandonmb.ca/account/properties/'.$item->id;
        $public = 'https://brandonmb.ca/real-estate/'.$item->id;
        $this->actingAs($member)->post($path.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $browse = '/real-estate?q='.rawurlencode($item->title);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.$browse)->assertOk()
                ->assertViewHas('items', fn ($items) => $items->getCollection()->contains('id', $item->id))
                ->assertSee('class="property-result-card"', false);
        }
        $emptyPage = $this->withCookie('canadamb_community', 'brandon')->get('https://canadamb.ca'.$browse.'&location=&page=2&unused=1')
            ->assertOk()->assertSee('No properties on this page')->assertSee('First page of properties');
        $first = $emptyPage->viewData('items')->url(1);
        $emptyPage->assertSee($first);
        $this->assertStringContainsString('location=', $first);
        $this->assertStringNotContainsString('unused=', $first);
        $this->get($first)->assertOk()->assertSee('1 result')->assertSee('class="property-result-card"', false);
        $this->get('https://brandonmb.ca'.$browse.'&location=elkhorn&page=2')->assertOk()
            ->assertSee('First page of properties')->assertSee('No properties on this page');
        $this->get('https://canadamb.ca/real-estate?location=winnipeg')->assertOk()
            ->assertSee('No properties listed yet')->assertSee('Search all Manitoba');
        $this->withCookie('canadamb_community', '');

        $settings = app(NetworkSettings::class);
        $settings->saveDraft($admin->id, function (array $current) {
            $current['publication_policy']['properties'] = 'manual';

            return $current;
        });
        $settings->publish($admin->id);
        // Travel beyond the sale snapshot's existing 60-day lifetime. This
        // owner fixture does not depend on a professional recheck clock.
        $this->travel(61)->days();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.$browse)->assertOk()
                ->assertViewHas('items', fn ($items) => ! $items->getCollection()->contains('id', $item->id))
                ->assertSeeText('No properties match these filters')
                ->assertDontSee('class="property-result-card"', false);
            $this->get($host.'/real-estate/'.$item->id)->assertNotFound();
            $this->get($host.'/account/properties?status=published')->assertOk()->assertSeeText($item->title)->assertSeeText('Expired on');
        }
        $this->get($path)->assertOk()->assertSeeText('Expired on')->assertSeeText('Renew advertisement');
        $this->post($path.'/renew', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('submitted', $item->fresh()->status);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.$browse)->assertOk()
                ->assertViewHas('items', fn ($items) => ! $items->getCollection()->contains('id', $item->id))
                ->assertSeeText('No properties match these filters')
                ->assertDontSee('class="property-result-card"', false);
            $this->get($host.'/real-estate/'.$item->id)->assertNotFound();
        }
        $review = 'https://canadamb.ca/admin/properties/'.$item->id;
        $this->actingAs($admin)->post($review.'/publish', ['version' => $item->fresh()->contentVersion(), 'owner_authority_checked' => 1,
            'seller_role_checked' => 1, 'property_details_checked' => 1, 'media_checked' => 1])->assertRedirect()->assertSessionHasNoErrors();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.$browse)->assertOk()
                ->assertViewHas('items', fn ($items) => $items->getCollection()->contains('id', $item->id))
                ->assertSee('class="property-result-card"', false);
            $this->get($host.'/real-estate/'.$item->id)->assertOk()->assertSeeText($item->title);
        }
        $this->post($review.'/withdraw-publication', ['version' => $item->fresh()->contentVersion(), 'confirm_withdraw' => 1])->assertRedirect();
        $this->actingAs($member)->postJson($path.'/renew', $this->submission($item))->assertStatus(409);
        $this->get($public)->assertNotFound();
        $this->travelBack();
    }

    public function test_staged_schema_alone_does_not_change_private_workspace_statuses(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => false, 'network.property_publication_lifecycle' => false]);
        $member = User::factory()->create();
        $this->draft($member);
        $this->actingAs($member)->get('https://brandonmb.ca/account/properties')->assertOk()
            ->assertDontSee('status=published')->assertDontSee('status=withdrawn')->assertDontSee('status=sold');
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('https://canadamb.ca/admin/properties')->assertOk()
            ->assertDontSee('value="published"', false);
    }

    public function test_owner_submission_creates_real_automatic_snapshot_and_can_withdraw(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true, 'network.property_publication_lifecycle' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $item = $this->draft($member);
        $path = 'https://brandonmb.ca/account/properties/'.$item->id;
        $public = 'https://brandonmb.ca/real-estate/'.$item->id;
        $this->actingAs($member)->get($path)->assertOk()->assertSee('Request publication')
            ->assertSee('value="'.$item->fresh()->contentVersion().'"', false);
        $data = $this->submission($item);
        $this->post($path.'/publish', $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('published', $item->fresh()->status);
        $this->assertDatabaseHas('property_publications', ['property_listing_id' => $item->id, 'reviewer_id' => null]);
        $this->assertDatabaseHas('property_automatic_publications', ['property_listing_id' => $item->id, 'owner_id' => $member->id]);
        $this->get($public)->assertOk()->assertSee($item->title)->assertDontSee('Private fixture road');
        $this->get('https://canadamb.ca/real-estate/'.$item->id)->assertOk();
        $this->postJson($path.'/publish', $data)->assertStatus(409);
        $this->actingAs(User::factory()->create())->postJson($path.'/withdraw-publication', [
            'version' => $item->fresh()->contentVersion(), 'confirm_withdraw' => 1,
        ])->assertNotFound();
        $this->actingAs($member)->post($path.'/withdraw-publication', [
            'version' => $item->fresh()->contentVersion(), 'confirm_withdraw' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($public)->assertNotFound();
        $this->assertSame('withdrawn', $item->fresh()->status);
        config(['network.property_publication_lifecycle' => false, 'network.real_estate_public_listings' => false]);
        $this->get($path)->assertOk()->assertSee('Deleted');
        $this->get('https://brandonmb.ca/account/properties?status=withdrawn')->assertOk()->assertSee($item->title);
    }

    public function test_manual_policy_requires_independent_review_of_current_consent(): void
    {
        config(['network.property_drafts' => true, 'network.real_estate_public_listings' => true, 'network.property_publication_lifecycle' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $settings = app(NetworkSettings::class);
        $settings->saveDraft($admin->id, function (array $current) {
            $current['publication_policy']['properties'] = 'manual';

            return $current;
        });
        $settings->publish($admin->id);
        $item = $this->draft($member);
        $path = 'https://brandonmb.ca/account/properties/'.$item->id;
        $this->actingAs($member)->post($path.'/publish', $this->submission($item))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('submitted', $item->fresh()->status);
        $this->get('https://brandonmb.ca/real-estate/'.$item->id)->assertNotFound();
        $review = 'https://canadamb.ca/admin/properties/'.$item->id;
        $this->actingAs($admin)->get($review)->assertOk()->assertSee('Approve advertisement for publication');
        $version = $item->fresh()->contentVersion();
        $this->postJson($review.'/publish', ['version' => $version])->assertUnprocessable();
        $this->post($review.'/publish', ['version' => $version, 'owner_authority_checked' => 1,
            'seller_role_checked' => 1, 'property_details_checked' => 1, 'media_checked' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('property_publications', ['property_listing_id' => $item->id, 'reviewer_id' => $admin->id]);
        $this->assertDatabaseMissing('property_automatic_publications', ['property_listing_id' => $item->id]);
        $this->get('https://brandonmb.ca/real-estate/'.$item->id)->assertOk();
        $member->forceFill(['email_verified_at' => null])->save();
        $this->get('https://brandonmb.ca/real-estate/'.$item->id)->assertNotFound();
    }

    private function draft(User $member): PropertyListing
    {
        return PropertyListing::create(['owner_id' => $member->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Publication writer fixture', 'description' => 'A house with a large garden and garage.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000, 'private_address' => 'Private fixture road']);
    }

    private function submission(PropertyListing $item): array
    {
        return ['version' => $item->fresh()->contentVersion(), 'authorization_capacity' => 'owner', 'advertising_consent' => 1,
            'public_copy_confirmed' => 1, 'advertiser_eligibility' => 1];
    }

    public function test_automatic_read_gate_requires_distinct_current_provenance_and_no_fake_reviewer(): void
    {
        $member = User::factory()->create();
        $item = PropertyListing::create(['owner_id' => $member->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Automatic provenance fixture', 'description' => 'Synthetic test only.', 'transaction' => 'sale',
            'property_type' => 'house', 'seller_type' => 'owner', 'price_cents' => 20000000, 'private_address' => 'Private fixture road']);
        $item->forceFill(['status' => 'published'])->save();
        Audit::record('property-publication.authority-confirmed', $member->id, context: ['property' => $item->id, 'reference' => 'fixture-reference']);
        $audit = DB::table('audit_logs')->where('action', 'property-publication.authority-confirmed')->sole();
        $at = now()->toDateTimeString();
        DB::table('property_publications')->insert($item->only(['location_id', 'title', 'description', 'transaction', 'property_type', 'seller_type', 'price_cents']) + [
            'property_listing_id' => $item->id, 'reviewer_id' => null, 'authority_reference' => 'fixture-reference',
            'approved_at' => $at, 'expires_at' => now()->addWeek(),
        ]);
        $detail = 'https://brandonmb.ca/real-estate/'.$item->id;
        config(['network.real_estate_public_listings' => true]);
        $this->get($detail)->assertNotFound();
        config(['network.property_publication_lifecycle' => true]);
        $this->get($detail)->assertNotFound();
        DB::table('property_automatic_publications')->insert([
            'property_listing_id' => $item->id, 'owner_id' => $member->id, 'publication_approved_at' => $at,
            'authority_reference' => 'fixture-reference', 'authority_audit_id' => $audit->id,
            'policy_revision_id' => app(NetworkSettings::class)->state()->published_id,
        ]);
        $this->get($detail)->assertOk()->assertSee($item->title)->assertDontSee('Private fixture road')->assertDontSee('fixture-reference');
        $this->get('https://canadamb.ca/real-estate/'.$item->id)->assertOk();
        $this->assertNull(DB::table('property_publications')->where('property_listing_id', $item->id)->value('reviewer_id'));
        DB::table('property_publications')->where('property_listing_id', $item->id)->update(['authority_reference' => 'different-reference']);
        $this->get($detail)->assertNotFound();
        DB::table('property_publications')->where('property_listing_id', $item->id)->update(['authority_reference' => 'fixture-reference', 'reviewer_id' => $member->id]);
        $this->get($detail)->assertNotFound();
        DB::table('property_publications')->where('property_listing_id', $item->id)->update(['reviewer_id' => null]);
        config(['network.property_publication_lifecycle' => false]);
        $this->get($detail)->assertNotFound();
    }
}
