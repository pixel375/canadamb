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
        $this->actingAs($buyer)->travel(25)->hours();
        $this->postJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->assertDatabaseCount('messages', 4);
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
        $this->get($url)->assertOk()->assertSee('Download text attachment')->assertDontSee($body);
        $this->postJson($url.'/sync', ['after' => 0])->assertJsonPath('messages.0.has_document', true)->assertDontSee($body);
        $this->get($download)->assertOk();
        $this->post($base.'/account/report/message-document/'.$document->message_id, ['reason' => 'spam', 'explanation' => 'Suspicious text attachment reported.'])->assertRedirect();
        $report = DB::table('content_reports')->sole();
        $review = 'https://canadamb.ca/admin/content-reports/'.$report->id;
        $this->actingAs($admin)->get('https://canadamb.ca/admin/content-reports')->assertOk()->assertSee('Download reported text attachment')->assertDontSee($body);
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
