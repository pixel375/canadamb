<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Conversation;
use App\Models\JobPosting;
use App\Models\Location;
use App\Models\User;
use App\Support\MessageAttachments;
use App\Support\MessageSubmission;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JobApplicationMethodsTest extends TestCase
{
    use DatabaseMigrations;

    private const MAIN = 'https://canadamb.ca';

    private const LOCAL = 'https://brandonmb.ca';

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => [
            'database/proposed-migrations/2026_11_25_000009_extend_conversations_for_inquiries.php',
            'database/proposed-migrations/2026_11_25_000010_create_message_attachments_and_inquiry_settings.php',
            'database/proposed-migrations/2026_11_27_000022_create_message_documents.php',
        ]])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_creation_editing_and_reuse_keep_only_the_chosen_application_methods(): void
    {
        [$business, $branch, $owner] = $this->business();
        $legacy = JobPosting::create($this->posting($branch) + ['author_id' => $owner->id, 'apply_url' => 'https://employer.example/apply']);
        $this->publish($legacy);
        $manage = '/account/businesses/'.$business->id.'/jobs';

        $input = array_replace($this->posting($branch), [
            'title' => 'Second workshop position', 'application_options' => '1', 'application_methods' => ['email'],
            'application_email' => 'recruitment+shop@employer.example', 'apply_url' => 'https://unused.example/apply',
        ]);
        $this->actingAs($owner)->get(self::LOCAL.$manage)->assertOk()->assertSee('Application methods')
            ->assertDontSee('Provide a working HTTPS application link.')->assertDontSee('Application page (HTTPS)');
        $this->post(self::LOCAL.$manage, $input)->assertSessionHasNoErrors()->assertRedirect();
        $job = JobPosting::whereKeyNot($legacy->id)->sole();
        $this->assertSame('', $job->apply_url);
        $this->assertFalse($job->application_messaging);
        $this->publish($job);
        foreach ([self::MAIN, self::LOCAL] as $host) {
            $this->get($host.'/jobs/'.$job->id)->assertOk()->assertSee('Apply by email')
                ->assertSee('mailto:recruitment%2Bshop@employer.example', false)
                ->assertDontSee('Apply on the employer’s site')->assertDontSee('https://unused.example/apply')->assertDontSee($owner->email);
            $this->get($host.'/jobs/'.$legacy->id)->assertOk()->assertSee('Apply on the employer’s site')
                ->assertSee('https://employer.example/apply')->assertDontSee('Apply by email');
        }

        $editor = $manage.'/'.$job->id;
        foreach ([self::MAIN, self::LOCAL] as $host) {
            $this->get($host.$editor.'/edit')->assertOk()->assertSee('value="email" checked', false);
            $this->get($host.$editor.'/duplicate')->assertOk()->assertSee($input['application_email'])
                ->assertSee('value="email" checked', false);
        }
        $this->put(self::MAIN.$editor, array_replace($input, [
            'version' => $job->fresh()->reviewVersion(), 'application_methods' => ['website'],
            'apply_url' => 'https://employer.example/jobs/second',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $job->refresh();
        $this->assertNull($job->application_email);
        $this->assertSame('https://employer.example/jobs/second', $job->apply_url);
        $this->assertNotNull($legacy->fresh()->apply_url);

        $this->post(self::LOCAL.$manage, array_replace($input, [
            'title' => 'Reused workshop position', 'application_methods' => ['email', 'website'],
            'apply_url' => 'https://employer.example/jobs/reused',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $copy = JobPosting::where('title', 'Reused workshop position')->sole();
        $this->assertSame($input['application_email'], $copy->application_email);
        $this->assertSame('https://employer.example/jobs/reused', $copy->apply_url);
    }

    public function test_application_validation_rejects_missing_methods_insecure_addresses_and_private_account_email(): void
    {
        [$business, $branch, $owner] = $this->business();
        $manage = self::LOCAL.'/account/businesses/'.$business->id.'/jobs';
        $input = $this->posting($branch) + ['application_options' => '1'];
        $this->actingAs(User::factory()->withLaunchTerms()->create())->postJson($manage, $input)->assertNotFound();
        $this->actingAs($owner);
        $this->postJson($manage, $input)->assertUnprocessable()->assertJsonValidationErrors('application_methods');
        $this->postJson($manage, $input + ['application_methods' => ['email'], 'application_email' => 'not-an-address'])
            ->assertUnprocessable()->assertJsonValidationErrors('application_email');
        $this->postJson($manage, $input + ['application_methods' => ['email'], 'application_email' => strtoupper($owner->email)])
            ->assertUnprocessable()->assertJsonValidationErrors('application_email');
        foreach (['http://employer.example/apply', 'https://user:password@employer.example/apply'] as $url) {
            $this->postJson($manage, $input + ['application_methods' => ['website'], 'apply_url' => $url])
                ->assertUnprocessable()->assertJsonValidationErrors('apply_url');
        }
        $this->postJson($manage, $input + ['application_methods' => ['messaging']])
            ->assertUnprocessable()->assertJsonValidationErrors('application_methods');
        $this->assertDatabaseCount('job_postings', 0);
    }

    public function test_job_application_uses_consent_existing_private_documents_and_submission_receipts(): void
    {
        config(['network.extended_messaging' => true, 'network.business_inquiry_controls' => true, 'network.message_documents' => true]);
        Storage::fake(MessageAttachments::DISK);
        [$business, $branch, $owner] = $this->business();
        DB::table('business_inquiry_settings')->insert([
            'business_id' => $business->id, 'owner_id' => $owner->id, 'job_inquiries' => true, 'updated_at' => now(),
        ]);

        $applicant = User::factory()->create();
        $manage = '/account/businesses/'.$business->id.'/jobs';
        $this->actingAs($owner)->post(self::MAIN.$manage, $this->posting($branch) + [
            'application_options' => '1', 'application_methods' => ['messaging'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $job = JobPosting::sole();
        $this->assertSame('', $job->apply_url);
        $this->assertTrue($job->application_messaging);
        $this->publish($job);
        $path = '/jobs/'.$job->id;
        $start = $path.'/message';

        $this->actingAs($applicant);
        foreach ([self::MAIN, self::LOCAL] as $host) {
            $this->get($host.$path)->assertOk()->assertSee('Apply with CanadaMB messaging')->assertSee('name="document"', false)
                ->assertDontSee('Apply on the employer’s site')->assertDontSee($owner->email);
        }
        $this->actingAs($owner)->get(self::LOCAL.$path)->assertOk()->assertDontSee('Apply with CanadaMB messaging');
        $this->postJson(self::LOCAL.$start, ['body' => 'I manage this business.'])->assertForbidden();

        $this->actingAs($applicant);
        $token = MessageSubmission::issue($applicant->id, MessageSubmission::inquiryScope($start, $owner->id));
        $this->postJson(self::MAIN.$start, ['body' => 'Draft', 'submission' => $token,
            'document' => UploadedFile::fake()->createWithContent('invalid.pdf', 'not a PDF')])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);

        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        foreach ([self::MAIN, self::LOCAL] as $host) {
            $this->post($host.$start, ['submission' => $token,
                'document' => UploadedFile::fake()->createWithContent('resume.pdf', $pdf)])->assertSessionHasNoErrors()->assertRedirect();
        }
        $thread = Conversation::sole();
        $this->assertSame($job->id, $thread->inquiry_job_id);
        $this->assertSame($business->id, $thread->inquiry_business_id);
        $this->assertSame($owner->id, $thread->seller_id);
        $this->assertSame($applicant->id, $thread->buyer_id);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('message_documents', 1);
        $this->assertCount(1, Storage::disk(MessageAttachments::DISK)->allFiles('documents'));
        $download = self::LOCAL.'/account/messages/'.$thread->id.'/documents/'.$thread->messages()->sole()->id;
        $this->actingAs($owner)->get($download)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee($pdf, false);
        $this->actingAs(User::factory()->create())->get($download)->assertNotFound();

        DB::table('business_inquiry_settings')->where('business_id', $business->id)->update(['job_inquiries' => false]);
        $this->actingAs($applicant)->get(self::LOCAL.$path)->assertOk()->assertDontSee('Apply with CanadaMB messaging');
        $this->postJson(self::LOCAL.$start, ['body' => 'Try again', 'submission' => $token])->assertNotFound();
        $this->assertDatabaseCount('messages', 1);
    }

    private function business(): array
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['name' => 'Manitoba workshop', 'slug' => 'manitoba-workshop', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Fixture Road']);

        return [$business, $branch->id, $owner];
    }

    private function posting(int $branch): array
    {
        return [
            'business_location_id' => $branch, 'title' => 'Workshop position',
            'description' => 'Help the team with this local workshop position.',
            'employment_type' => 'full-time', 'workplace' => 'on-site',
            'closing_on' => today('America/Winnipeg')->addWeek()->toDateString(),
        ];
    }

    private function publish(JobPosting $job): void
    {
        $job->forceFill(['status' => 'approved', 'published_at' => now()])->save();
    }
}
