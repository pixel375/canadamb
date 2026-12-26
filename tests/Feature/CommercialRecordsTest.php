<?php

namespace Tests\Feature;

use App\Models\AdvertisingCampaign;
use App\Models\Business;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\AdvertisingSchedule;
use App\Support\CommercialRecords;
use App\Support\TestCheckoutAttempts;
use App\Support\TestPaymentLedger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class CommercialRecordsTest extends TestCase
{
    use DatabaseMigrations;

    protected $seeder = DatabaseSeeder::class;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            // Drop only the reviewed proposal, then reset the disposable test
            // schema without reversing unrelated historical migrations.
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_pending_campaign_edit_is_private_versioned_and_owner_scoped(): void
    {
        config(['network.commercial_planning_records' => true]);
        $owner = User::factory()->create(['role' => 'network_admin']);
        $other = User::factory()->create(['role' => 'network_admin']);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $business = Business::create(['slug' => 'campaign-revision', 'name' => 'Campaign Revision', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Revision Road']);
        $site = Site::where('code', 'brandon')->sole();
        $base = 'https://canadamb.ca/account/businesses/'.$business->id.'/advertising';
        $data = ['site_id' => $site->id, 'placement' => 'home-banner', 'title' => 'Pending original', 'body' => 'Private planning text', 'starts_on' => today('America/Winnipeg')->addWeek()->toDateString(), 'weeks' => 2];
        $workspace = '/account/businesses/'.$business->id.'/advertising';
        $this->actingAs($owner)->withCookie('canadamb_community', 'winnipeg')->post($base.'?browse=brandon', $data + ['return_filters' => ['status' => 'pending']])
            ->assertRedirect($workspace.'?status=pending&browse=brandon')->assertSessionHasNoErrors();
        $campaign = AdvertisingCampaign::sole();
        $path = $base.'/'.$campaign->id;
        $version = $campaign->reviewVersion();
        $updated = array_replace($data, ['title' => 'Pending revised', 'weeks' => 3, 'version' => $version]);
        $this->actingAs($other)->put($path, $updated)->assertNotFound();
        $this->actingAs($owner)->get($base.'?status=pending&browse=brandon')->assertOk()
            ->assertSee('name="browse" value="brandon"', false)->assertSee('name="return_filters[status]" value="pending"', false)
            ->assertSee('href="'.$workspace.'/'.$campaign->id.'/edit?return_filters%5Bstatus%5D=pending&amp;browse=brandon"', false);
        $this->get($path.'/edit?return_filters[status]=invalid&browse=brandon')->assertRedirect($workspace.'/'.$campaign->id.'/edit?browse=brandon')->assertSessionHasErrors('return_filters.status');
        $this->get($path.'/edit?return_filters[status]=pending&browse=brandon')->assertOk()->assertSee('Save pending request')
            ->assertSee('href="'.$workspace.'?status=pending&amp;browse=brandon"', false)
            ->assertSee('action="'.$workspace.'/'.$campaign->id.'?browse=brandon"', false)
            ->assertSee('name="return_filters[status]" value="pending"', false);
        $this->get('https://brandonmb.ca'.$workspace.'/'.$campaign->id.'/edit?browse=winnipeg')->assertOk()
            ->assertSee('action="'.$workspace.'/'.$campaign->id.'"', false);
        $this->putJson($path.'?browse=brandon', $updated + ['return_filters' => ['status' => 'invalid']])->assertUnprocessable()->assertJsonValidationErrors('return_filters.status');
        $this->assertSame('Pending original', $campaign->fresh()->title);
        $this->put($path.'?browse=brandon', $updated + ['return_filters' => ['status' => 'pending', 'redirect' => 'https://example.test']])
            ->assertRedirect($workspace.'?status=pending&browse=brandon')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('advertising_campaigns', ['id' => $campaign->id, 'title' => 'Pending revised', 'weeks' => 3, 'status' => 'pending']);
        $this->put($path, $updated)->assertSessionHasErrors('version');
        $this->get('https://brandonmb.ca/')->assertDontSee('Pending revised');
        $review = 'https://canadamb.ca/admin/advertising/'.$campaign->id;
        $this->actingAs($admin)->post($review, ['decision' => 'approved', 'note' => 'Independently reviewed.'])->assertSessionHasErrors('version');
        $this->post($review, ['version' => $version])->assertConflict();
        $this->post($review, ['decision' => 'approved', 'note' => 'Independently reviewed.', 'version' => $campaign->fresh()->reviewVersion()])->assertRedirect();
        $this->actingAs($owner)->get($path.'/edit')->assertNotFound();
        $this->put($path, array_replace($updated, ['version' => $campaign->fresh()->reviewVersion()]))->assertConflict();
        $this->assertDatabaseCount('commercial_payment_attempts', 0);
    }

    public function test_private_campaign_and_trial_workflows_do_not_publish_ads(): void
    {
        $owner = User::factory()->create(['role' => 'network_admin']);
        $stranger = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $business = Business::create(['slug' => 'campaign-test', 'name' => 'Campaign Test', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Test Road']);
        $site = Site::where('code', 'brandon')->sole();
        $path = 'https://canadamb.ca/account/businesses/'.$business->id.'/advertising';
        $data = ['site_id' => $site->id, 'placement' => 'home-banner', 'title' => 'Private campaign headline', 'body' => 'Private campaign content', 'starts_on' => today('America/Winnipeg')->addDay()->toDateString(), 'weeks' => 3];
        config(['network.commercial_planning_records' => false]);
        $this->actingAs($owner)->get($path)->assertNotFound();
        config(['network.commercial_planning_records' => true]);
        $this->actingAs($stranger)->post($path, $data)->assertNotFound();
        $this->actingAs($owner)->get($path.'?placement=invalid')->assertRedirect('/account/businesses/'.$business->id.'/advertising')
            ->assertSessionHasErrors('placement');
        $this->get($path)->assertOk()->assertSee('No active trial record');
        $this->post($path, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($path, $data)->assertSessionHasErrors('title');
        $campaign = AdvertisingCampaign::sole();
        $this->assertSame('pending', $campaign->status);
        $this->assertNull($campaign->estimated_cents);
        $ordinaryRole = $stranger->fresh()->role;
        $owner->forceFill(['role' => $ordinaryRole])->save();
        $this->actingAs($owner);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $profile = $host.'/account/businesses/'.$business->id;
            $advertising = $profile.'/advertising';
            $this->get($profile)->assertOk()->assertDontSee('href="'.$advertising.'"', false)
                ->assertDontSee('href="/account/businesses/'.$business->id.'/advertising"', false);
            $this->get($advertising)->assertNotFound();
            $this->get($advertising.'/export')->assertNotFound();
            $this->post($advertising, $data)->assertNotFound();
            $this->get($advertising.'/'.$campaign->id.'/edit')->assertNotFound();
            $this->put($advertising.'/'.$campaign->id, $data)->assertNotFound();
            $this->post($advertising.'/'.$campaign->id.'/withdraw')->assertNotFound();
        }
        $this->assertSame('pending', $campaign->fresh()->status);
        $this->assertDatabaseCount('advertising_campaigns', 1);

        $export = 'https://canadamb.ca/account/data-export';
        $this->get($export)->assertOk()->assertSee('Advertising requests (1)');
        $input = ['current_password' => 'password', 'section' => 'advertising-requests'];
        $this->post($export, $input)->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.title', $data['title'])
            ->assertJsonMissingPath('records.0.reviewer_id')->assertJsonMissingPath('records.0.review_note')->assertJsonMissingPath('records.0.rate_revision_id');
        $this->actingAs($stranger)->post($export, $input)->assertOk()->assertJsonCount(0, 'records');
        $owner->forceFill(['role' => 'network_admin'])->save();
        $this->actingAs($owner);
        $this->get($path)->assertOk()->assertSee($data['title']);
        $this->get($path.'?placement=home-banner&site_id='.$site->id)->assertOk()->assertSee($data['title']);
        $this->get($path.'?placement=marketplace-banner')->assertOk()->assertDontSee($data['title']);
        $this->get('https://canadamb.ca/')->assertDontSee($data['title']);
        $this->actingAs($stranger)->get($path)->assertNotFound();
        $review = 'https://canadamb.ca/admin/advertising/'.$campaign->id;
        $this->post($review, ['decision' => 'approved', 'note' => 'Verified request.'])->assertForbidden();
        $this->actingAs($admin)->get('https://canadamb.ca/admin/advertising?placement=home-banner')->assertOk()->assertSee($campaign->reviewVersion());
        $this->post($review, ['decision' => 'approved', 'note' => 'Verified request.', 'version' => str_repeat('0', 64)])->assertConflict();
        $decision = ['decision' => 'approved', 'note' => 'Verified request.', 'version' => $campaign->reviewVersion()];
        $this->post($review, $decision + ['return_filters' => ['placement' => 'invalid']])->assertSessionHasErrors('return_filters.placement');
        $this->assertSame('pending', $campaign->fresh()->status);
        $this->get('https://canadamb.ca/admin/advertising?placement=home-banner&status=pending')->assertOk()->assertSee('name="return_filters[status]" value="pending"', false);
        $this->post($review, $decision + ['return_filters' => ['q' => '0', 'placement' => 'home-banner', 'redirect' => 'https://example.com']])->assertRedirect('/admin/advertising?q=0&placement=home-banner')->assertSessionHasNoErrors();
        $campaign->refresh();
        // Model a reviewed stored price for this isolated test. The adapter
        // must not accept caller-supplied payment amounts.
        $campaign->forceFill(['estimated_cents' => 3000])->save();
        config(['network.commercial_test_checkout' => true]);
        Http::preventStrayRequests();
        Http::fake(['https://api.stripe.com/v1/checkout/sessions' => function ($request) {
            return Http::response([
                'id' => 'cs_test_example', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_example',
                'livemode' => false, 'client_reference_id' => $request['client_reference_id'],
                'amount_total' => 3000, 'currency' => 'cad',
            ]);
        }]);
        $checkout = app(TestCheckoutAttempts::class);
        $first = $checkout->open($owner, $business->id, $campaign->id, 'sk_test_fixture_only');
        $second = $checkout->open($owner, $business->id, $campaign->id, 'sk_test_fixture_only');
        $reference = $first['reference'];
        $this->assertSame($first, $second);
        $this->assertDatabaseCount('commercial_payment_attempts', 1);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', 'canadamb-test-'.$reference));
        $this->assertDatabaseHas('commercial_payment_attempts', ['reference' => $reference, 'amount_cents' => 3000, 'provider_session_id' => 'cs_test_example']);
        $event = ['id' => 'evt_test_paid', 'livemode' => false, 'type' => 'checkout.session.completed', 'data' => ['object' => [
            'object' => 'checkout.session', 'id' => 'cs_test_example', 'livemode' => false, 'mode' => 'payment',
            'currency' => 'cad', 'amount_total' => 3000, 'client_reference_id' => $reference, 'payment_status' => 'paid',
        ]]];
        $raw = json_encode($event, JSON_THROW_ON_ERROR);
        $secret = 'whsec_test_fixture_only';
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$raw, $secret);
        $ledger = app(TestPaymentLedger::class);
        $deliver = function (array $event) use ($ledger, $secret, $timestamp) {
            $body = json_encode($event, JSON_THROW_ON_ERROR);

            return $ledger->reconcile($body, 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret), $secret, $timestamp);
        };
        $failed = $event;
        $failed['id'] = 'evt_test_failed';
        $failed['type'] = 'checkout.session.async_payment_failed';
        $failed['data']['object']['payment_status'] = 'unpaid';
        $this->assertSame('failed', $deliver($failed));
        $expired = $failed;
        $expired['id'] = 'evt_test_expired';
        $expired['type'] = 'checkout.session.expired';
        $this->assertSame('ignored', $deliver($expired));
        $this->assertDatabaseHas('commercial_payment_attempts', ['reference' => $reference, 'status' => 'failed']);
        $this->assertSame('paid', $ledger->reconcile($raw, $signature, $secret, $timestamp));
        $late = $expired;
        $late['id'] = 'evt_test_late_expired';
        $this->assertSame('ignored', $deliver($late));
        $this->assertSame('duplicate', $ledger->reconcile($raw, $signature, $secret, $timestamp));
        $this->assertDatabaseCount('commercial_payment_events', 4);
        config(['network.commercial_test_checkout' => false]);
        try {
            $deliver($event);
            $this->fail('Disabled test ledger accepted an event.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Test ledger is disabled.', $exception->getMessage());
        }
        config(['network.commercial_test_checkout' => true]);
        $ledgerUrl = 'https://canadamb.ca/admin/commercial/test-ledger';
        $this->get($ledgerUrl.'?status=paid&campaign='.$campaign->id)->assertOk()->assertSee('CAD 30.00')->assertSee('Paid')->assertSee('Filtered sandbox totals')->assertSee('Attempts requiring manual review: 0')->assertDontSee($reference)->assertDontSee('cs_test_example');
        $this->actingAs($owner)->get($ledgerUrl)->assertForbidden();
        $this->actingAs($admin);
        $this->assertDatabaseHas('commercial_payment_attempts', ['reference' => $reference, 'status' => 'paid']);
        $this->assertDatabaseCount('business_entitlements', 0);
        try {
            $checkout->open($owner, $business->id, $campaign->id, 'sk_test_fixture_only');
            $this->fail('A settled attempt must not reopen.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('checkout', $exception->errors());
        }
        Http::assertSentCount(2);
        $this->assertSame('approved', $campaign->status);
        $schedule = app(AdvertisingSchedule::class);
        $start = $campaign->starts_on->toDateString();
        $this->assertSame('scheduled', $campaign->planningPhase());
        $this->assertSame('in-window', $campaign->planningPhase($start));
        $this->assertSame('expired', $campaign->planningPhase($campaign->endsOn()->toDateString()));
        $this->assertCount(0, $schedule->candidates($site, 'home-banner'));
        $this->assertSame([$campaign->id], $schedule->candidates($site, 'home-banner', $start)->pluck('id')->all());
        $this->assertCount(0, $schedule->candidates($site, 'home-banner', $campaign->endsOn()->toDateString()));
        $this->assertCount(0, $schedule->candidates($site, 'marketplace-banner', $start));
        $other = $campaign->replicate();
        $other->forceFill(['title' => 'Second competing request', 'reviewed_at' => now()->addSecond()])->save();
        $this->assertCount(2, $schedule->eligible($site, 'home-banner', $start));
        $other->forceFill(['reviewer_id' => $owner->id])->save();
        $this->assertCount(1, $schedule->eligible($site, 'home-banner', $start));
        $other->forceFill(['reviewer_id' => $admin->id])->save();
        $this->assertSame([$campaign->id], $schedule->candidates($site, 'home-banner', $start)->pluck('id')->all());
        $this->get('https://canadamb.ca/admin/advertising/schedule?site_id='.$site->id.'&date='.$start)
            ->assertOk()->assertSee('eligible requests compete')->assertSee($data['title'])->assertDontSee('Second competing request');
        $other->forceFill(['status' => 'withdrawn'])->save();
        $this->get('https://brandonmb.ca/')->assertDontSee($data['title']);
        $this->post($review, ['decision' => 'rejected', 'note' => 'Duplicate review.'])->assertConflict();
        $trial = 'https://canadamb.ca/admin/entitlements';
        $grant = ['business_id' => $business->id, 'days' => 30, 'note' => 'Internal test trial.'];
        $this->post($trial, $grant)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(CommercialRecords::hasTrial($business));
        $this->get($trial.'?status=active&q=Campaign&business_q=Campaign')->assertOk()->assertSee('1 matching trials')->assertSee('1 eligible businesses');
        $this->get($trial.'?status=revoked')->assertOk()->assertSee('0 matching trials');
        $this->post($trial, $grant)->assertSessionHasErrors('business_id');
        $id = DB::table('business_entitlements')->value('id');
        $this->actingAs($owner)->get($path.'/export')->assertNotFound();
        config(['network.commercial_trial_export' => true]);
        $this->get($path.'/export')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('planning_only', true)->assertJsonPath('campaigns.0.headline', $data['title']);
        $this->actingAs($stranger)->get($path.'/export')->assertNotFound();
        $this->actingAs($admin);
        $this->post($trial.'/'.$id.'/revoke')->assertRedirect();
        $this->assertFalse(CommercialRecords::hasTrial($business));
        $this->get($trial.'?status=revoked&q=Campaign')->assertOk()->assertSee('1 matching trials')->assertSee('Revoked');
        $this->actingAs($owner)->get($path.'/export')->assertNotFound();
        $this->actingAs($owner)->post($path.'/'.$campaign->id.'/withdraw')->assertSessionHasErrors('version');
        $this->post($path.'/'.$campaign->id.'/withdraw', ['version' => str_repeat('0', 64)])->assertConflict();
        $this->assertSame('approved', $campaign->fresh()->status);
        $this->withCookie('canadamb_community', 'winnipeg')->post($path.'/'.$campaign->id.'/withdraw?browse=', [
            'version' => $campaign->fresh()->reviewVersion(), 'return_filters' => ['q' => '0'],
        ])->assertRedirect('/account/businesses/'.$business->id.'/advertising?q=0&browse=')->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $campaign->fresh()->status);
        $this->actingAs($admin)->get($ledgerUrl.'?status=paid&campaign='.$campaign->id)->assertOk()->assertSee('Attempts requiring manual review: 1')->assertSee('Test settlement on a non-approved campaign');
        $this->assertDatabaseHas('audit_logs', ['action' => 'advertising.withdrawn', 'actor_id' => $owner->id]);
    }
}
