<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessUpdate;
use App\Models\Conversation;
use App\Models\JobPosting;
use App\Models\User;
use App\Support\BusinessInquirySettings;
use App\Support\BusinessVerification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessImportIntegrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATIONS = [
        'database/proposed-migrations/2026_11_24_000005_create_business_access_requests.php',
        'database/proposed-migrations/2026_11_25_000009_extend_conversations_for_inquiries.php',
        'database/proposed-migrations/2026_11_25_000010_create_message_attachments_and_inquiry_settings.php',
        'database/proposed-migrations/2026_11_30_000030_create_business_profile_media.php',
        'database/review-business-migrations',
    ];

    private const HEADER = ['external_key', 'name', 'category', 'location', 'address', 'website'];

    private const OPTIONS = ['--source' => 'Fixture Directory', '--license' => 'Fixture reuse permission', '--url' => 'https://directory.example.test'];

    private const NETWORK = 'https://canadamb.ca';

    private const BRANDON = 'https://brandonmb.ca';

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        foreach (self::MIGRATIONS as $path) {
            $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        }
        $this->beforeApplicationDestroyed(function () {
            DB::table('business_verifications')->delete();
            DB::table('business_profile_media')->delete();
            DB::table('business_inquiry_settings')->delete();
            Conversation::whereNull('listing_id')->delete();
            foreach (array_reverse(self::MIGRATIONS) as $path) {
                $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
            }
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_pending_import_reaches_both_profiles_and_uses_the_normal_verified_owner_workflow(): void
    {
        config(['network.business_verification' => true, 'network.business_profile_media' => true,
            'network.extended_messaging' => true, 'network.business_inquiry_controls' => true,
            'network.business_access_requests' => true]);
        Storage::fake('local');
        $author = User::factory()->create(['role' => 'network_admin']);
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $claimant = User::factory()->withLaunchTerms()->create();
        $customer = User::factory()->withLaunchTerms()->create();
        $options = array_replace($this->mediaOptions($author, $reviewer), [
            '--source' => 'Overture Maps Places', '--license' => 'CDLA-Permissive-2.0',
            '--url' => 'https://docs.overturemaps.org/guides/places/',
        ]);
        $file = $this->csv([
            [...self::HEADER, 'business_key', 'phone', 'public_email', 'description', 'hours', 'logo', 'image'],
            ['brandon-1', 'Fixture Workshop', 'services', 'brandon', '15 Fixture Lane', 'https://workshop.example.test',
                'workshop', '+1 (204) 555-0100', 'hello@example.test', 'Bicycle repairs, fittings and service.',
                "Monday 09:00–17:00\r\nSaturday 10:00–14:00", 'reviewed.jpg', 'reviewed.jpg'],
            ['winnipeg-1', 'Fixture Workshop', 'services', 'winnipeg', '30 Fixture Lane', 'https://workshop.example.test',
                'workshop', '', '', '', '', '', ''],
            ['virden-1', 'Plain Fixture Workshop', 'services', 'virden', '45 Fixture Lane', '', '', '', '', '', '', '', ''],
        ]);
        $this->artisan('businesses:import', ['file' => $file, '--pending' => true, '--dry-run' => true] + $options)->assertSuccessful();
        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('business_sources', 0);
        $this->assertDatabaseCount('business_import_runs', 0);
        $this->assertDatabaseCount('business_profile_media', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('business-media'));

        $this->artisan('businesses:import', ['file' => $file, '--pending' => true] + $options)
            ->expectsOutput('Created 3 branches. Skipped 0 duplicates.')->assertSuccessful();
        $business = Business::where('name', 'Fixture Workshop')->sole();
        $plain = Business::where('name', 'Plain Fixture Workshop')->sole();
        $branch = $business->locations()->where('external_key', 'brandon-1')->sole();
        $logo = DB::table('business_profile_media')->where('kind', 'logo')->sole();
        $gallery = DB::table('business_profile_media')->where('kind', 'gallery')->sole();
        $this->assertDatabaseHas('business_profile_media', ['id' => $logo->id, 'status' => 'approved', 'author_id' => $author->id, 'reviewer_id' => $reviewer->id]);
        $this->assertSame("Monday 09:00–17:00\nSaturday 10:00–14:00", $business->hours);
        $path = '/businesses/'.$business->slug;
        $this->get(self::NETWORK.$path)->assertNotFound();
        $this->get(self::BRANDON.$path.'/media/'.$logo->id)->assertNotFound();

        $this->actingAs($reviewer)->get(self::NETWORK.'/admin/business-review?kind=profiles&reference='.$business->id)
            ->assertOk()->assertSee('Approve')->assertDontSee('Verification details missing.');
        $this->get(self::NETWORK.'/admin?review_type=business-profiles')->assertOk()->assertDontSee($business->name);
        $this->get(self::NETWORK.'/admin/business-review?kind=directory')->assertOk()->assertSee($business->name)
            ->assertDontSee('Verification details missing.');
        foreach ([$business, $plain] as $profile) {
            $this->post(self::NETWORK.'/admin/business-review/'.$profile->id, [
                'version' => $profile->profileVersion(), 'decision' => 'approved', 'notes' => 'Reviewed fixture directory data and reuse permission.',
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('business_memberships', 0);
        $this->assertDatabaseCount('business_verifications', 0);

        $this->actingAs($customer);
        foreach ([self::NETWORK, self::BRANDON] as $host) {
            $this->get($host.$path)->assertOk()->assertViewHas('canonical', self::NETWORK.$path)
                ->assertSee('Bicycle repairs, fittings and service.')->assertSeeInOrder(['Hours', 'Monday', '09:00–17:00', 'Saturday', '10:00–14:00'])
                ->assertSee('tel:+12045550100', false)->assertSee('mailto:hello@example.test', false)
                ->assertSee('href="https://workshop.example.test"', false)->assertSee('href="/policies#business-data-sources"', false)->assertDontSee('Overture Maps Places')
                ->assertSee($path.'/media/'.$logo->id, false)->assertSee($path.'/media/'.$gallery->id, false)
                ->assertSee('Own this business?')->assertDontSee('Verified business ownership')
                ->assertDontSee('Message business')->assertSee('15 Fixture Lane');
            $this->get($host.'/policies')->assertOk()->assertSee('Overture Maps Places')->assertSee('CDLA-Permissive-2.0');
            $this->get($host.'/businesses')->assertOk()->assertDontSee('Contact details available');
            $this->get($host.$path.'/media/'.$logo->id)->assertOk()->assertHeader('Content-Type', 'image/webp');
        }
        $this->get(self::NETWORK.$path)->assertSee('30 Fixture Lane');
        $this->get(self::BRANDON.$path)->assertDontSee('30 Fixture Lane');
        $plainPath = '/businesses/'.$plain->slug;
        $plainPage = $this->get(self::NETWORK.$plainPath)->assertOk()->assertSee('Virden')->assertDontSee('Email business');
        $this->assertMatchesRegularExpression('/public-business-avatar">\s*<svg/', $plainPage->getContent());
        $this->get(self::BRANDON.$plainPath)->assertNotFound();
        $messagePath = '/businesses/'.$business->id.'/message';
        $this->post(self::BRANDON.$messagePath, ['body' => 'Is your workshop open Saturday?'])->assertNotFound();

        $this->actingAs($claimant)->post(self::NETWORK.$path.'/claim', [
            'branch_ids' => $business->openLocations()->pluck('id')->all(),
            'contact_email' => 'private-owner@example.test', 'evidence' => 'The business office can confirm my authority to manage this workshop.',
            'contact_name' => 'Fixture Contact', 'contact_role' => 'Owner', 'authority_declaration' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(self::BRANDON.$path)->assertSee('Your claim is awaiting review.')->assertDontSee('Verified business ownership');
        $claim = DB::table('business_claims')->where('business_id', $business->id)->sole();
        $application = BusinessVerification::application($business->id, $claim->id);
        $this->actingAs($reviewer)->post(self::NETWORK.'/admin/business-claims/'.$claim->id, [
            'decision' => 'approved', 'notes' => 'Confirmed independent business ownership evidence.',
            'verification_version' => BusinessVerification::version($application),
            'business_email_confirmed' => 1, 'business_authority_confirmed' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $settingsPath = '/account/businesses/'.$business->id;
        $this->actingAs($claimant)->post(self::BRANDON.$settingsPath.'/inquiry-settings', [
            'business_inquiries' => 1, 'job_inquiries' => 0,
            'version' => BusinessInquirySettings::version($business, $claimant->id, BusinessInquirySettings::preferences($business, $claimant->id)),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(self::BRANDON.$settingsPath.'/updates', [
            'business_location_id' => $branch->id, 'type' => 'update', 'title' => 'Saturday bike fitting',
            'body' => 'Book a Saturday fitting with our workshop team.',
        ])->assertRedirect()->assertSessionHas('status', 'Business update published.');
        $this->post(self::BRANDON.$settingsPath.'/jobs', [
            'business_location_id' => $branch->id, 'title' => 'Fixture workshop assistant', 'description' => 'Help customers and prepare bicycles for repair.',
            'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://workshop.example.test/jobs',
            'closing_on' => today('America/Winnipeg')->addWeek()->toDateString(),
        ])->assertRedirect()->assertSessionHas('status', 'Job published.');
        $this->assertSame('approved', BusinessUpdate::sole()->status);
        $this->assertSame('approved', JobPosting::sole()->status);

        $this->actingAs($customer);
        foreach ([self::NETWORK, self::BRANDON] as $host) {
            $profile = $this->get($host.$path)->assertOk()->assertSee('Verified business ownership')
                ->assertSee('Saturday bike fitting')->assertSee('Fixture workshop assistant')
                ->assertSee('action="'.$messagePath.'"', false)->assertDontSee('private-owner@example.test')
                ->assertDontSee('Claim your business listing for free');
        }
        $this->post(self::BRANDON.'/account/businesses', [
            'name' => 'A workshop draft', 'category' => 'services', 'address' => '15 Fixture Ln.',
            'contact_name' => 'Fixture Manager', 'contact_role' => 'Manager', 'authority_declaration' => 1,
            'business_email' => 'manager-verification@example.test',
            'authority_evidence' => 'I can provide the business registration and verification evidence.',
        ])->assertRedirect('/account/businesses/new#business-matches')->assertSessionHasNoErrors();
        $this->get(self::BRANDON.'/account/businesses/new')->assertOk()->assertSee('View business')->assertSee('Request access')
            ->assertSee('href="'.$path.'?request_access=1#business-message"', false);
        $profile = $this->get(self::BRANDON.$path.'?request_access=1')->assertOk()->assertSee('Request access')
            ->assertSee('I’d like to request access to help manage this business profile.');
        $this->get(self::BRANDON.'/account/businesses/new')->assertOk()->assertSee('manager-verification@example.test');
        $this->assertSame(1, preg_match('/name="submission" value="([^"]+)"/', $profile->getContent(), $match));
        $this->post(self::BRANDON.$messagePath, ['body' => 'Could you invite me to help manage the Brandon location?', 'submission' => $match[1]])->assertRedirect();
        $this->assertFalse($business->members()->whereKey($customer->id)->exists());
        $thread = Conversation::sole();
        $this->assertEquals($claimant->id, $thread->seller_id);
        $this->assertEquals($customer->id, $thread->buyer_id);
        $this->actingAs($claimant)->get(self::NETWORK.'/account/messages/'.$thread->id)->assertOk()->assertSee('Could you invite me to help manage the Brandon location?');

        $reimport = $this->csv([
            [...self::HEADER, 'phone', 'logo'],
            ['brandon-1', 'Fixture Workshop', 'services', 'brandon', '15 Fixture Lane', '', '2045550199', 'other.jpg'],
        ]);
        $this->artisan('businesses:import', ['file' => $reimport] + self::OPTIONS)
            ->expectsOutput('Created 0 branches. Skipped 0 duplicates.')->expectsOutput('Held 1 row for duplicate review.')->assertSuccessful();
        $this->assertSame('+1 (204) 555-0100', $business->fresh()->phone);
        $this->assertDatabaseCount('business_profile_media', 2);
        $this->assertCount(4, Storage::disk('local')->allFiles('business-media'));
    }

    public function test_failed_media_import_removes_generated_files_and_never_reads_remote_references(): void
    {
        config(['network.business_profile_media' => true]);
        Storage::fake('local');
        $author = User::factory()->create(['role' => 'network_admin']);
        $reviewer = User::factory()->create(['role' => 'network_admin']);
        $options = $this->mediaOptions($author, $reviewer);
        $file = $this->csv([
            [...self::HEADER, 'logo'],
            ['valid', 'Fixture Workshop', 'services', 'brandon', '15 Fixture Lane', '', 'reviewed.jpg'],
            ['invalid', 'Invalid Fixture Workshop', 'services', 'brandon', '30 Fixture Lane', '', 'https://media.example.test/logo.jpg'],
        ]);
        $this->artisan('businesses:import', ['file' => $file, '--media-reviewer' => $author->id] + $options)
            ->expectsOutput('Import failed on row 2. No business changes were committed.')->assertFailed();
        $this->artisan('businesses:import', ['file' => $file] + $options)
            ->expectsOutput('Import failed on row 3. No business changes were committed.')->assertFailed();

        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('business_profile_media', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('business-media'));
    }

    private function csv(array $rows): string
    {
        $path = Storage::disk('local')->path('review.csv');
        $stream = fopen($path, 'wb');
        try {
            foreach ($rows as $row) {
                fputcsv($stream, $row, escape: '');
            }
        } finally {
            fclose($stream);
        }

        return $path;
    }

    private function mediaOptions(User $author, User $reviewer): array
    {
        $disk = Storage::disk('local');
        $photo = UploadedFile::fake()->image('reviewed.jpg', 40, 40);
        $disk->put('approved/reviewed.jpg', file_get_contents($photo->getPathname()));

        return self::OPTIONS + [
            '--media-directory' => $disk->path('approved'),
            '--media-author' => $author->id,
            '--media-reviewer' => $reviewer->id,
            '--media-review-note' => 'Fixture image rights and bytes independently reviewed.',
        ];
    }
}
