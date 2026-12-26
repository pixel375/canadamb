<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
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
use ZipArchive;

class MessageDocumentsTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('account_restrictions')->delete();
            DB::table('message_documents')->delete();
            DB::table('message_attachments')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_documents_download_privately_and_invalid_upload_returns_to_chat(): void
    {
        config(['network.message_documents' => true]);
        Storage::fake(MessageAttachments::DISK);
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $thread = Conversation::create(['listing_id' => Listing::create([
            'user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Office document fixture', 'description' => 'Private conversation', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active',
        ])->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $path = '/account/messages/'.$thread->id;
        $url = 'https://canadamb.ca'.$path;
        $this->actingAs($buyer)->post($url, ['body' => 'Preserve draft', 'document' => UploadedFile::fake()->createWithContent('fake.pdf', 'not a PDF')])
            ->assertRedirect($path)->assertSessionHasErrors('document')->assertSessionHasInput('body', 'Preserve draft');
        $interrupted = new UploadedFile(sys_get_temp_dir().'/interrupted-document-fixture', 'incomplete.docx', null, UPLOAD_ERR_PARTIAL, true);
        $this->postJson($url, ['body' => 'Keep my draft', 'document' => $interrupted])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->assertDatabaseCount('messages', 0);
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        $this->post($url, ['document' => UploadedFile::fake()->createWithContent('invoice.pdf', $pdf)])
            ->assertRedirect($path)->assertSessionHasNoErrors();
        $document = DB::table('message_documents')->sole();
        $this->assertSame(strlen($pdf), (int) $document->bytes);
        $this->assertSame(hash('sha256', $pdf), $document->sha256);
        $this->assertCount(1, Storage::disk(MessageAttachments::DISK)->allFiles('documents'));
        $download = $url.'/documents/'.$document->message_id;
        $this->actingAs($seller)->get($download)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="invoice.pdf"')->assertSee($pdf, false);
        $this->actingAs(User::factory()->create())->get($download)->assertNotFound();
        $this->actingAs($buyer);
        foreach (['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml'] as $extension => $entry) {
            $file = tempnam(sys_get_temp_dir(), 'office-');
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            $zip->addFromString('[Content_Types].xml', '<Types/>');
            $zip->addFromString($entry, '<document/>');
            $zip->close();
            try {
                $this->post($url, ['document' => new UploadedFile($file, 'sample.'.$extension, null, null, true)])
                    ->assertRedirect($path)->assertSessionHasNoErrors();
            } finally {
                @unlink($file);
            }
        }
        $this->assertDatabaseCount('message_documents', 3);
    }

    public function test_enhanced_chat_send_confirms_success_and_rotates_token_without_redirect(): void
    {
        config(['network.message_documents' => true]);
        Storage::fake(MessageAttachments::DISK);
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Chat fixture', 'description' => 'Private message', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $url = 'https://canadamb.ca/account/messages/'.$thread->id;
        $token = MessageSubmission::issue($buyer->id, $thread->id);
        $response = $this->actingAs($buyer)->postJson($url, ['body' => 'Sent once', 'submission' => $token])
            ->assertOk()->assertJsonPath('sent', true);
        $next = $response->json('submission');
        $this->assertNotSame($token, $next);
        $this->postJson($url, ['body' => 'Sent once', 'submission' => $token])->assertOk()->assertJsonPath('sent', true);
        $this->assertDatabaseCount('messages', 1);
        $this->postJson($url, ['submission' => $next, 'document' => UploadedFile::fake()->createWithContent('invalid.pdf', 'invalid')])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->assertDatabaseCount('messages', 1);
        $this->postJson($url, ['submission' => $next, 'document' => UploadedFile::fake()->createWithContent('notes.txt', 'Valid notes')])
            ->assertOk()->assertJsonPath('sent', true);
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseCount('message_documents', 1);
    }

    public function test_chat_display_reuses_attachment_and_report_availability_per_request(): void
    {
        config(['network.message_attachments' => true, 'network.message_documents' => true, 'network.content_reports' => true]);
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Chat availability fixture', 'description' => 'Private message fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $message = $thread->messages()->create(['sender_id' => $seller->id, 'body' => 'Incoming fixture']);
        $path = '/account/messages/'.$thread->id;
        $report = '/account/report/message/'.$message->id;
        $this->actingAs($buyer);

        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                DB::flushQueryLog();
                $this->get($host.$path)->assertOk()
                    ->assertSee('aria-label="Attach a photo"', false)
                    ->assertSee('aria-label="Attach a document"', false)
                    ->assertSee('href="'.$report.'"', false)
                    ->assertSee('data-chat-reportable="1"', false);
                $schemaQueries = collect(DB::getQueryLog())->filter(function (array $query) {
                    $sql = strtolower($query['query']);

                    return str_contains($sql, 'pragma') || str_contains($sql, 'information_schema') || str_contains($sql, 'sqlite_master') || str_contains($sql, 'sqlite_schema');
                });
                foreach (['message_attachments', 'message_documents', 'content_reports'] as $table) {
                    $checks = $schemaQueries->filter(fn (array $query) => str_contains(strtolower($query['query'].' '.json_encode($query['bindings'])), $table));
                    $this->assertCount(1, $checks, 'Chat must reuse display availability for '.$table.'.');
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        config(['network.message_attachments' => false, 'network.message_documents' => false, 'network.content_reports' => false]);
        $this->get('https://brandonmb.ca'.$path)->assertOk()
            ->assertDontSee('aria-label="Attach a photo"', false)
            ->assertDontSee('aria-label="Attach a document"', false)
            ->assertDontSee('href="'.$report.'"', false)
            ->assertSee('data-chat-reportable="0"', false);
        $this->postJson('https://brandonmb.ca'.$path, ['body' => 'Paused upload', 'photo' => UploadedFile::fake()->image('photo.png')])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->get('https://brandonmb.ca'.$report)->assertNotFound();
        config(['network.message_attachments' => true, 'network.message_documents' => true, 'network.content_reports' => true]);
        $this->get('https://canadamb.ca'.$path)->assertOk()
            ->assertSee('aria-label="Attach a photo"', false)
            ->assertSee('aria-label="Attach a document"', false)
            ->assertSee('href="'.$report.'"', false);
        $this->get('https://canadamb.ca'.$report)->assertOk();
        $this->actingAs(User::factory()->create())->get('https://canadamb.ca'.$path)->assertNotFound();
    }

    public function test_chat_submission_tokens_prevent_replays_without_suppressing_intentional_repeats(): void
    {
        config(['network.message_documents' => true, 'network.message_attachments' => true]);
        Storage::fake(MessageAttachments::DISK);
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Submission fixture', 'description' => 'Private message fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $url = 'https://brandonmb.ca/account/messages/'.$thread->id;
        $this->actingAs($buyer)->get($url)->assertOk()->assertSee('name="submission"', false);
        $token = MessageSubmission::issue($buyer->id, $thread->id);
        $input = ['submission' => $token, 'body' => 'Identical message'];
        $this->post($url, $input)->assertRedirect();
        $this->post($url, $input)->assertRedirect()->assertSessionHas('status', 'Message already sent.');
        $this->assertDatabaseCount('messages', 1);
        $this->postJson($url, array_replace($input, ['body' => 'Changed message']))->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->post($url, array_replace($input, ['submission' => MessageSubmission::issue($buyer->id, $thread->id)]))->assertRedirect();
        $this->assertDatabaseCount('messages', 2);

        $documentToken = MessageSubmission::issue($buyer->id, $thread->id);
        $this->postJson($url, ['submission' => $documentToken, 'document' => UploadedFile::fake()->createWithContent('invalid.pdf', 'invalid')])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post($url, ['submission' => $documentToken, 'document' => UploadedFile::fake()->createWithContent('notes.txt', 'Valid text fixture')])->assertRedirect();
        }
        $this->assertDatabaseCount('message_documents', 1);
        $photoToken = MessageSubmission::issue($buyer->id, $thread->id);
        $photo = UploadedFile::fake()->image('photo.png');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post($url, ['submission' => $photoToken, 'photo' => $photo])->assertRedirect();
        }
        $this->assertDatabaseCount('message_attachments', 1);
        $this->assertCount(2, Storage::disk(MessageAttachments::DISK)->allFiles('attachments'));
        $this->assertDatabaseCount('messages', 4);
        $this->actingAs($seller)->postJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $expiredUnsent = MessageSubmission::issue($buyer->id, $thread->id);
        $this->actingAs($buyer)->travel(25)->hours();
        $this->postJson($url, $input)->assertOk()->assertJsonPath('sent', true);
        $draft = [
            'body' => 'Draft left open',
            'document' => UploadedFile::fake()->createWithContent('notes.txt', 'Benign draft attachment'),
            'submission' => $expiredUnsent,
        ];
        $fresh = $this->postJson($url, $draft)->assertUnprocessable()->assertJsonValidationErrors('submission')->json('submission');
        $this->assertNotSame($expiredUnsent, $fresh);
        $this->assertDatabaseCount('messages', 4);
        $this->postJson($url, $draft)->assertUnprocessable();
        $draft['submission'] = $fresh;
        $this->postJson($url, $draft)->assertOk()->assertJsonPath('sent', true);
        $this->postJson($url, $draft)->assertOk()->assertJsonPath('sent', true);
        $this->assertDatabaseCount('messages', 5);
        $this->assertDatabaseCount('message_documents', 2);
    }

    public function test_plain_text_documents_are_bounded_private_and_individually_reportable(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Text attachment fixture', 'description' => 'Private document fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $base = 'https://brandonmb.ca';
        $url = $base.'/account/messages/'.$thread->id;
        $body = 'Private text fixture for the recipient.';
        $upload = fn (string $name, string $content) => ['body' => 'Attachment fixture', 'document' => UploadedFile::fake()->createWithContent($name, $content)];
        $this->actingAs($buyer)->post($url, $upload('notes.txt', $body))->assertSessionHasErrors('document');
        config(['network.message_documents' => true, 'network.content_reports' => true]);
        $this->post($url, $upload('notes.pdf', $body))->assertSessionHasErrors('document');
        $this->post($url, $upload('notes.txt', "<?php echo 'bad';"))->assertSessionHasErrors('document');
        $this->post($url, $upload('notes.txt', str_repeat('a', 60001)))->assertSessionHasErrors('document');
        config(['network.message_attachments' => true]);
        $this->post($url, $upload('notes.txt', $body) + ['photo' => UploadedFile::fake()->image('photo.png')])
            ->assertSessionHasErrors(['photo', 'document']);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('message_attachments', 0);
        $this->assertDatabaseCount('message_documents', 0);
        $this->post($url, ['document' => UploadedFile::fake()->createWithContent('notes.txt', $body)])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($base.'/account/messages')->assertOk()->assertSee('You: Document attachment')->assertDontSee($body);
        $document = DB::table('message_documents')->sole();
        $this->assertSame(hash('sha256', $body), $document->sha256);
        $migration = require database_path('proposed-migrations/2026_11_27_000022_create_message_documents.php');
        try {
            $migration->down();
            $this->fail('Rollback must refuse retained private documents.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('retention', $exception->getMessage());
        }
        $this->assertDatabaseCount('message_documents', 1);
        $download = $url.'/documents/'.$document->message_id;
        $this->get($download)->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Content-Disposition', 'attachment; filename="canadamb-document.txt"')->assertSee($body);
        $export = $base.'/account/data-export';
        $input = ['current_password' => 'password', 'section' => 'sent-text-attachment-metadata'];
        $this->post($export, $input)->assertOk()->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.message_id', $document->message_id)->assertJsonMissingPath('records.0.content')->assertJsonMissingPath('records.0.sha256');
        $this->actingAs($admin)->get($download)->assertNotFound();
        $input['section'] = 'received-text-attachment-metadata';
        $this->post($export, $input)->assertOk()->assertJsonCount(0, 'records');
        $this->actingAs($seller)->post($export, $input)->assertOk()->assertJsonCount(1, 'records')
            ->assertJsonPath('records.0.message_id', $document->message_id)->assertJsonPath('records.0.bytes', strlen($body))
            ->assertJsonMissingPath('records.0.content')->assertJsonMissingPath('records.0.sha256');
        $this->get($url)->assertOk()->assertSee('Download document')->assertDontSee($body);
        $this->postJson($url.'/sync', ['after' => 0])->assertJsonPath('messages.0.has_document', true)->assertDontSee($body);
        $this->get($download)->assertOk();
        $this->post($base.'/account/report/message-document/'.$document->message_id, ['reason' => 'spam', 'explanation' => 'Suspicious text attachment reported.'])->assertRedirect();
        $report = DB::table('content_reports')->sole();
        $review = 'https://canadamb.ca/admin/content-reports/'.$report->id;
        $this->actingAs($admin)->get('https://canadamb.ca/admin/content-reports')->assertOk()->assertSee('Download reported document')->assertDontSee($body);
        $this->post($review.'/evidence')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertSee($body);
        $this->assertDatabaseHas('audit_logs', ['action' => 'content.report-document-accessed', 'actor_id' => $admin->id]);
        $this->post($review, ['note' => 'Independent document review complete.'])->assertRedirect();
        $this->post($review.'/evidence')->assertNotFound();
        DB::table('account_restrictions')->insert(['user_id' => $seller->id, 'status' => 'banned', 'reason' => 'review', 'updated_by' => $admin->id, 'updated_at' => now()]);
        $this->actingAs($buyer)->get($download)->assertOk();
        $this->postJson($url.'/sync', ['after' => 0])->assertOk()->assertJsonPath('blocked', true);
        $this->post($url, $upload('notes.txt', $body))->assertForbidden();
        $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        $this->post($base.'/marketplace/'.$listing->id.'/message', ['body' => 'Restricted seller fixture'])->assertForbidden();
        $this->assertDatabaseCount('messages', 1);
        DB::table('account_restrictions')->where('user_id', $seller->id)->delete();
        $this->actingAs($seller)->post($url.'/block')->assertRedirect();
        $this->actingAs($buyer)->post($url, $upload('notes.txt', $body))->assertForbidden();
        $this->assertDatabaseCount('message_documents', 1);
    }
}
