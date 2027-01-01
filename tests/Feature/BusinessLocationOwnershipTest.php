<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\BusinessUpdate;
use App\Models\JobPosting;
use App\Models\Location;
use App\Models\User;
use App\Support\BusinessDirectory;
use App\Support\NetworkSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessLocationOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    private const NETWORK = 'https://canadamb.ca';

    private const LOCAL = 'https://brandonmb.ca';

    public function test_location_claim_splits_independent_franchises_and_preserves_branch_history(): void
    {
        $original = $this->profile('main-workshop');
        $brandon = $this->branch($original, 'brandon', '12 Fixture Road');
        $winnipeg = $this->branch($original, 'winnipeg', '50 Fixture Road');
        $job = JobPosting::create([
            'business_location_id' => $brandon->id, 'title' => 'Branch fixture job', 'description' => 'A local position.',
            'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/apply',
            'closing_on' => now()->addWeek()->toDateString(),
        ]);
        $update = BusinessUpdate::create(['business_location_id' => $brandon->id, 'type' => 'update', 'title' => 'Branch fixture update', 'body' => 'A local update.']);
        $first = User::factory()->withLaunchTerms()->create();
        $second = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $claim = '/businesses/'.$original->slug.'/claim';

        $this->actingAs($first)->post(self::LOCAL.$claim, $this->claim([$winnipeg->id]))->assertSessionHasErrors('branch_ids');
        $this->post(self::NETWORK.$claim, $this->claim([]))->assertSessionHasErrors('branch_ids');
        $this->get(self::NETWORK.'/businesses/'.$original->slug)->assertOk()->assertSee('Locations you own');
        $this->post(self::LOCAL.$claim, $this->claim([$brandon->id]))->assertRedirect()->assertSessionHasNoErrors();
        $firstClaim = DB::table('business_claims')->where('user_id', $first->id)->sole();
        $this->actingAs($second)->post(self::NETWORK.$claim, $this->claim([$winnipeg->id]))->assertRedirect()->assertSessionHasNoErrors();
        $secondClaim = DB::table('business_claims')->where('user_id', $second->id)->sole();
        $this->post(self::NETWORK.'/admin/business-claims/'.$firstClaim->id, ['decision' => 'approved', 'simple_review' => 1])->assertForbidden();
        $this->actingAs($reviewer)->get(self::NETWORK.'/admin/business-claims?reference='.$firstClaim->id)
            ->assertOk()->assertSee('12 Fixture Road')->assertDontSee('50 Fixture Road');
        $this->approve($firstClaim->id);
        $separate = $brandon->fresh()->business;
        $this->assertNotSame($original->id, $separate->id);
        $this->assertDatabaseHas('business_claims', ['id' => $firstClaim->id, 'awarded_business_id' => $separate->id, 'status' => 'approved']);
        $this->assertDatabaseHas('business_claims', ['id' => $secondClaim->id, 'status' => 'pending']);
        $this->approve($secondClaim->id);
        $this->assertSame($original->id, $winnipeg->fresh()->business_id);
        $this->assertSame($brandon->id, $job->fresh()->business_location_id);
        $this->assertSame($brandon->id, $update->fresh()->business_location_id);
        $this->get(self::LOCAL.'/businesses/'.$original->slug)->assertRedirect('/businesses/'.$separate->slug)->assertStatus(301);
        $this->get(self::NETWORK.'/businesses/'.$original->slug)->assertOk()->assertSee('50 Fixture Road')->assertDontSee('12 Fixture Road');
        $this->actingAs($first)->get(self::LOCAL.'/account/businesses/'.$separate->id)->assertOk()->assertSee('12 Fixture Road');
        $this->get(self::NETWORK.'/account/businesses/'.$original->id)->assertNotFound();
        $this->post(self::NETWORK.$claim, $this->claim([$winnipeg->id]))->assertSessionHasErrors('claim');
        $this->actingAs($second)->get(self::NETWORK.'/account/businesses/'.$separate->id)->assertNotFound();
    }

    public function test_single_review_claims_selected_imported_locations_across_profiles(): void
    {
        $primary = $this->profile('imported-east');
        $secondary = $this->profile('imported-west');
        $brandon = $this->branch($primary, 'brandon', '23 Fixture Road');
        $winnipeg = $this->branch($secondary, 'winnipeg', '55 Fixture Road');
        $retained = $this->branch($secondary, 'virden', '76 Fixture Road');
        $member = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $claim = '/businesses/'.$primary->slug.'/claim';

        $search = '/businesses/'.$primary->slug.'/claim-locations?q=Fixture';
        $this->actingAs($member)->get(self::NETWORK.$search)->assertOk()->assertSee('23 Fixture Road')->assertSee('55 Fixture Road');
        $this->get(self::LOCAL.$search)->assertOk()->assertDontSee('55 Fixture Road');
        $this->get(self::NETWORK.$search.'&'.http_build_query(['branch_ids' => [$brandon->id, $winnipeg->id], 'review' => 1]))
            ->assertOk()->assertSee('Submit claim')->assertSee('55 Fixture Road')->assertDontSee('76 Fixture Road');
        $this->post(self::NETWORK.$claim, $this->claim([$winnipeg->id]))->assertSessionHasErrors('branch_ids');
        $this->post(self::NETWORK.$claim, $this->claim([$brandon->id, $winnipeg->id]))->assertRedirect()->assertSessionHasNoErrors();
        $request = DB::table('business_claims')->sole();
        $this->actingAs($reviewer)->get(self::NETWORK.'/admin/business-claims?reference='.$request->id)
            ->assertOk()->assertSee('23 Fixture Road')->assertSee('55 Fixture Road')->assertDontSee('76 Fixture Road');
        $this->post(self::NETWORK.'/admin/business-claims/'.$request->id, ['decision' => 'approved', 'simple_review' => 1])
            ->assertSessionHasErrors('common_ownership_confirmed');
        $this->post(self::NETWORK.'/admin/business-claims/'.$request->id, [
            'decision' => 'approved', 'simple_review' => 1, 'common_ownership_confirmed' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($primary->id, $winnipeg->fresh()->business_id);
        $this->assertSame($secondary->id, $retained->fresh()->business_id);
        $this->assertSame($winnipeg->external_key, $winnipeg->fresh()->external_key);
        $this->actingAs($member)->get(self::NETWORK.'/account/businesses/'.$primary->id)->assertOk()->assertSee('55 Fixture Road');
        $this->get(self::NETWORK.'/account/businesses/'.$secondary->id)->assertNotFound();
    }

    public function test_import_consolidation_requires_review_and_preserves_source_and_canonical_paths(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $target = $this->profile('central-workshop', ['phone' => '204-555-0199', 'hours' => 'Monday 9 am–5 pm']);
        $target->members()->attach($owner, ['role' => 'owner']);
        $this->branch($target, 'winnipeg', '80 Main Street');
        $source = $this->profile('original-import', ['name' => 'Imported Workshop Outlet', 'phone' => '204-555-0188']);
        $branch = $this->branch($source, 'brandon', '30 Fixture Road');
        $path = self::NETWORK.'/admin/business-review/'.$target->id.'/consolidate';
        $input = ['source' => $source->id, 'source_version' => $source->profileVersion(), 'target_version' => $target->profileVersion(),
            'evidence' => 'The operator confirmed both storefronts through independently reviewed records.'];

        $this->actingAs($owner)->post($path, $input)->assertForbidden();
        $this->actingAs($reviewer)->get($path.'?source='.$source->id)->assertOk()->assertSee('30 Fixture Road');
        $this->post($path, array_replace($input, ['evidence' => '']))->assertSessionHasErrors('evidence');
        $this->post($path, array_replace($input, ['source_version' => str_repeat('0', 64)]))->assertConflict();
        $this->post($path, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($target->id, $branch->fresh()->business_id);
        $this->assertSame($branch->source_id, $branch->fresh()->source_id);
        $this->assertSame($branch->external_key, $branch->fresh()->external_key);
        $this->assertSame($branch->address_key, $branch->fresh()->address_key);
        $this->assertSame('merged', $source->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'business.profiles-consolidated', 'actor_id' => $reviewer->id]);
        foreach ([self::NETWORK, self::LOCAL] as $host) {
            $this->get($host.'/businesses/'.$source->slug)->assertRedirect('/businesses/'.$target->slug)->assertStatus(301);
            $this->get($host.'/businesses/'.$target->slug)->assertOk()->assertSee('tel:2045550188', false)
                ->assertSee('<link rel="canonical" href="'.self::NETWORK.'/businesses/'.$target->slug.'">', false);
        }
        $this->get(self::LOCAL.'/businesses/'.$target->slug)->assertDontSee('tel:2045550199', false);
        $this->actingAs($owner)->post(self::LOCAL.'/account/businesses', [
            'name' => $target->name, 'category' => 'services', 'address' => '30 Fixture Road',
        ])->assertSessionHasErrors('address');
    }

    public function test_distinct_franchise_owners_cannot_be_consolidated(): void
    {
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $target = $this->profile('north-franchise');
        $source = $this->profile('south-franchise');
        $this->branch($target, 'winnipeg', '100 Main Street');
        $branch = $this->branch($source, 'brandon', '56 Main Street');
        foreach ([$target, $source] as $business) {
            $business->members()->attach(User::factory()->create(), ['role' => 'owner']);
        }

        $this->actingAs($reviewer)->post(self::NETWORK.'/admin/business-review/'.$target->id.'/consolidate', [
            'source' => $source->id, 'source_version' => $source->profileVersion(), 'target_version' => $target->profileVersion(),
            'evidence' => 'These profiles share a name and a franchise brand.',
        ])->assertSessionHasErrors('source');
        $this->assertSame($source->id, $branch->fresh()->business_id);
        $this->assertSame('active', $source->fresh()->status);
    }

    public function test_location_contacts_are_scoped_reviewable_and_inherit_business_defaults(): void
    {
        $business = $this->profile('contact-workshop', ['phone' => '204-555-0190', 'hours' => 'Monday 9 am–5 pm']);
        $brandon = $this->branch($business, 'brandon', '10 Central Road');
        $winnipeg = $this->branch($business, 'winnipeg', '20 Central Road');
        $owner = User::factory()->withLaunchTerms()->create();
        $editor = User::factory()->create();
        $reviewer = User::factory()->create(['role' => 'super_admin']);
        $business->members()->attach($owner, ['role' => 'owner']);
        $business->members()->attach($editor, ['role' => 'editor']);
        app(NetworkSettings::class)->savePublished($reviewer->id, function ($values) {
            $values['publication_policy']['business_branches_edit'] = 'manual';

            return $values;
        });
        $base = '/account/businesses/'.$business->id.'/locations/';
        $input = ['version' => $brandon->detailsVersion(), 'hours' => 'Saturday closed', 'public_email' => 'brandon@example.test'];
        $this->actingAs($editor)->put(self::LOCAL.$base.$brandon->id, $input)->assertNotFound();
        $this->actingAs($owner)->put(self::LOCAL.$base.$winnipeg->id, $input)->assertNotFound();
        $this->put(self::LOCAL.$base.$brandon->id, $input)->assertRedirect()->assertSessionHasNoErrors();
        $review = DB::table('profile_publication_reviews')->sole();
        $path = '/businesses/'.$business->slug;
        $this->get(self::LOCAL.$path)->assertOk()->assertSee('9 am–5 pm')->assertDontSee('brandon@example.test');
        $this->actingAs($reviewer)->post(self::NETWORK.'/admin/publication-policy/profiles/'.$review->id, ['decision' => 'approved'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get(self::LOCAL.$path)->assertOk()->assertSee('mailto:brandon@example.test', false)
            ->assertSeeInOrder(['Hours', 'Saturday', 'Closed'])->assertDontSee('9 am–5 pm')->assertSee('tel:2045550190', false);
        $this->get(self::NETWORK.$path)->assertOk()->assertSee('9 am–5 pm')->assertSee('Saturday')->assertSee('brandon@example.test');
        $this->actingAs($owner)->put(self::LOCAL.$base.$brandon->id, $input)->assertConflict();
    }

    private function profile(string $slug, array $attributes = []): Business
    {
        return Business::create($attributes + ['slug' => $slug, 'name' => 'Fixture Workshops', 'category' => 'services', 'status' => 'active']);
    }

    private function branch(Business $business, string $location, string $address): BusinessLocation
    {
        $source = DB::table('business_sources')->where('name', 'Fixture directory')->value('id')
            ?? DB::table('business_sources')->insertGetId(['name' => 'Fixture directory', 'license' => 'Test fixtures', 'url' => 'https://example.test/']);

        return $business->locations()->create([
            'location_id' => Location::where('slug', $location)->sole()->id, 'address' => $address,
            'address_key' => BusinessDirectory::addressKey($business->name, $address), 'location_status' => 'imported_address',
            'source_id' => $source, 'external_key' => $business->slug.'-'.$location,
        ]);
    }

    private function claim(array $branches): array
    {
        return ['contact_email' => 'owner@example.test', 'evidence' => 'I own the locations selected in this request.', 'branch_ids' => $branches];
    }

    private function approve(int $id): void
    {
        $this->post(self::NETWORK.'/admin/business-claims/'.$id, ['decision' => 'approved', 'simple_review' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();
    }
}
