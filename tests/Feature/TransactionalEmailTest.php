<?php

namespace Tests\Feature;

use App\Jobs\DeliverTransactionalEmail;
use App\Mail\ActivityEmail;
use App\Models\Conversation;
use App\Models\User;
use App\Notifications\PrivateResetPassword;
use App\Notifications\PrivateVerifyEmail;
use App\Support\MemberEmailPreferences;
use App\Support\OwnerNotifications;
use App\Support\PrivateMail;
use App\Support\StagedActivationPlan;
use App\Support\TransactionalEmail;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TransactionalEmailTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations(): void
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:fresh')->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_only_reviewed_exact_empty_email_schema_is_allowed_in_preflight(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.prelaunch_password_hash' => 'synthetic-preview-gate',
        ]);
        $blocker = 'Standard migration history incomplete; reconcile before ordinary update';
        DB::table('migrations')->where('migration', '2026_12_09_000042_create_transactional_email_tables')->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect(true)['blockers']);
        Schema::drop('transactional_email_events');
        Schema::drop('member_email_preferences');
        $this->assertContains($blocker, StagedActivationPlan::inspect()['blockers']);
        $this->assertNotContains($blocker, StagedActivationPlan::inspect(true)['blockers']);
        config(['network.public_registration_enabled' => true]);
        $this->assertContains($blocker, StagedActivationPlan::inspect(true)['blockers']);
    }

    public function test_only_reviewed_exact_unapplied_weather_schema_is_allowed_in_private_preflight(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.prelaunch_password_hash' => password_hash('synthetic-gate', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $blocker = 'Standard migration history incomplete; reconcile before ordinary update';
        DB::table('migrations')->where('migration', '2026_12_09_000043_create_member_weather_preferences')->delete();
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, true)['blockers']);
        Schema::drop('member_weather_preferences');
        $this->assertContains($blocker, StagedActivationPlan::inspect()['blockers']);
        $this->assertContains($blocker, StagedActivationPlan::inspect(true)['blockers']);
        $this->assertContains($blocker, StagedActivationPlan::inspect(true, true)['blockers']);
        $this->assertNotContains($blocker, StagedActivationPlan::inspect(false, true)['blockers']);
        config(['network.public_indexing_enabled' => true]);
        $this->assertContains($blocker, StagedActivationPlan::inspect(false, true)['blockers']);
    }

    private function allow(User $user): void
    {
        config(['network.prelaunch' => true, 'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false, 'mail.default' => 'array',
            'network.private_activity_mail' => true, 'network.private_identity_mail' => true,
            'network.private_mail_recipient_sha256' => hash('sha256', strtolower($user->email))]);
    }

    public function test_all_member_private_email_stays_gated_and_uses_both_scoped_switches(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $this->allow($member);
        config([
            'network.private_mail_all_members' => true,
            'network.private_mail_recipient_sha256' => null,
            'network.prelaunch_password_hash' => password_hash('preview-fixture', PASSWORD_BCRYPT, ['cost' => 4]),
            'mail.from.address' => 'noreply@canadamb.ca',
            'mail.mailers.smtp.host' => 'smtp.hostinger.com',
            'mail.mailers.smtp.port' => 465,
            'mail.mailers.smtp.scheme' => 'smtps',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.username' => 'noreply@canadamb.ca',
            'mail.mailers.smtp.password' => 'only-a-synthetic-fixture',
        ]);
        $this->assertTrue(PrivateMail::allowed('identity', $member->email));
        $this->assertTrue(PrivateMail::allowed('activity', $other->email));
        $this->assertFalse(PrivateMail::allowed('activity', 'not-an-email'));
        $this->assertFalse(PrivateMail::allowed('broadcast', $other->email));
        $this->assertSame('array', PrivateMail::transport());

        config(['network.private_identity_mail' => false]);
        $this->assertFalse(PrivateMail::allowed('identity', $member->email));
        $this->assertTrue(PrivateMail::allowed('activity', $other->email));
        config(['network.prelaunch_password_hash' => null]);
        $this->assertFalse(PrivateMail::allowed('activity', $other->email));
        config(['network.prelaunch_password_hash' => password_hash('preview-fixture', PASSWORD_BCRYPT, ['cost' => 4]), 'mail.mailers.smtp.password' => null]);
        $this->assertFalse(PrivateMail::allowed('activity', $other->email));
        config(['mail.mailers.smtp.password' => 'only-a-synthetic-fixture', 'network.public_registration_enabled' => true]);
        $this->assertFalse(PrivateMail::allowed('activity', $other->email));
    }

    public function test_public_activity_mail_has_separate_switch_and_refuses_private_pending_events(): void
    {
        Mail::fake();
        Queue::fake();
        $member = User::factory()->create();
        $sender = User::factory()->create();
        $this->allow($member);
        $thread = Conversation::create(['buyer_id' => $sender->id, 'seller_id' => $member->id, 'inquiry_title' => 'scope fixture', 'direct_kind' => 'member']);
        $first = $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'Private fixture']);
        TransactionalEmail::record('message', $first->id, $member->id);
        $privateId = DB::table('transactional_email_events')->sole()->id;
        config([
            'network.prelaunch' => false,
            'network.staging' => false,
            'network.public_activity_mail' => false,
            'mail.default' => 'smtp',
            'mail.from.address' => 'noreply@canadamb.ca',
            'mail.mailers.smtp.host' => 'smtp.hostinger.com',
            'mail.mailers.smtp.port' => 465,
            'mail.mailers.smtp.scheme' => 'smtps',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.username' => 'noreply@canadamb.ca',
            'mail.mailers.smtp.password' => 'synthetic-fixture',
        ]);
        $next = $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'Public fixture']);
        TransactionalEmail::record('message', $next->id, $member->id);
        $this->assertDatabaseCount('transactional_email_events', 1);
        config(['network.public_activity_mail' => true]);
        $this->assertTrue(TransactionalEmail::queueReady());
        TransactionalEmail::deliver($privateId);
        Mail::assertNothingSent();
        TransactionalEmail::record('message', $next->id, $member->id);
        $publicId = DB::table('transactional_email_events')->where('event_id', $next->id)->sole()->id;
        TransactionalEmail::deliver($publicId);
        TransactionalEmail::deliver($publicId);
        Mail::assertSent(ActivityEmail::class, 1);
        $this->assertDatabaseCount('transactional_email_events', 2);
        config(['network.staging' => true]);
        $this->assertFalse(TransactionalEmail::queueReady());
        config(['network.staging' => false, 'mail.mailers.smtp.password' => null]);
        $this->assertFalse(TransactionalEmail::publicReady());
    }

    public function test_account_preferences_are_independent_and_network_wide(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $defaults = ['messages' => true, 'notifications' => true];
        $this->assertSame($defaults, MemberEmailPreferences::forMember($member->id));
        $this->actingAs($member)->post('https://brandonmb.ca/account/settings/email-preferences', [
            'messages' => '0', 'notifications' => '1', 'email_version' => MemberEmailPreferences::version($defaults), 'user_id' => $other->id,
        ])->assertRedirect('/account/settings');
        $this->assertSame(['messages' => false, 'notifications' => true], MemberEmailPreferences::forMember($member->id));
        $this->assertSame($defaults, MemberEmailPreferences::forMember($other->id));
        $this->get('https://canadamb.ca/account/settings')->assertOk()->assertSee('Email notifications');
    }

    public function test_message_delivery_is_generic_single_attempt_and_rechecks_opt_out(): void
    {
        Mail::fake();
        Queue::fake();
        $sender = User::factory()->create();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $this->allow($member);
        $thread = Conversation::create(['buyer_id' => $sender->id, 'seller_id' => $member->id, 'inquiry_title' => 'private fixture', 'direct_kind' => 'member']);
        $message = $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'secret fixture body']);
        TransactionalEmail::record('message', $message->id, $member->id);
        TransactionalEmail::record('message', $message->id, $member->id);
        TransactionalEmail::record('message', $message->id, $other->id);
        $this->assertDatabaseCount('transactional_email_events', 1);
        $id = DB::table('transactional_email_events')->value('id');
        TransactionalEmail::deliver($id);
        TransactionalEmail::deliver($id);
        Mail::assertSent(ActivityEmail::class, 1);
        Mail::assertSent(ActivityEmail::class, fn (ActivityEmail $mail) => $mail->hasTo($member->email)
            && $mail->destination === 'https://canadamb.ca/account/messages');
        $next = $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'second fixture']);
        TransactionalEmail::record('message', $next->id, $member->id);
        DB::table('member_email_preferences')->insert(['user_id' => $member->id, 'messages' => false, 'notifications' => true]);
        TransactionalEmail::deliver(DB::table('transactional_email_events')->max('id'));
        Mail::assertSent(ActivityEmail::class, 1);
        $this->assertDatabaseCount('transactional_email_events', 2);
    }

    public function test_eligible_account_notifications_queue_once_and_recheck_read_status_and_opt_out(): void
    {
        Mail::fake();
        Queue::fake();
        $member = User::factory()->create();
        $this->allow($member);
        config(['network.owner_notifications' => true]);
        $record = fn () => DB::transaction(fn () => OwnerNotifications::record($member->id, 'account', $member->id, 'warned'));

        $record();
        $event = DB::table('transactional_email_events')->sole();
        $this->assertSame('owner', $event->kind);
        Queue::assertPushedOn('private-email', DeliverTransactionalEmail::class, fn (DeliverTransactionalEmail $job) => $job->event === (int) $event->id);
        (new DeliverTransactionalEmail((int) $event->id))->handle();
        (new DeliverTransactionalEmail((int) $event->id))->handle();
        Mail::assertSent(ActivityEmail::class, 1);
        Mail::assertSent(ActivityEmail::class, fn (ActivityEmail $mail) => ! $mail->message
            && $mail->hasTo($member->email) && $mail->destination === 'https://canadamb.ca/account/notifications');

        $record();
        $pending = DB::table('transactional_email_events')->latest('id')->first();
        DB::table('owner_notifications')->where('id', $pending->event_id)->update(['read_at' => now()]);
        (new DeliverTransactionalEmail((int) $pending->id))->handle();
        Mail::assertSent(ActivityEmail::class, 1);

        $record();
        $pending = DB::table('transactional_email_events')->latest('id')->first();
        DB::table('member_email_preferences')->insert(['user_id' => $member->id, 'messages' => true, 'notifications' => false]);
        (new DeliverTransactionalEmail((int) $pending->id))->handle();
        $record();
        $this->assertDatabaseCount('transactional_email_events', 3);
        Mail::assertSent(ActivityEmail::class, 1);
    }

    public function test_identity_mail_requires_separate_controlled_recipient_and_preserves_password(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $other = User::factory()->unverified()->create();
        $password = $member->password;
        $this->allow($member);
        $member->sendPasswordResetNotification('synthetic-token');
        $other->sendEmailVerificationNotification();
        Notification::assertSentTo($member, PrivateResetPassword::class);
        Notification::assertNothingSentTo($other);
        $this->assertSame($password, $member->fresh()->password);
        $this->allow($other);
        $other->sendEmailVerificationNotification();
        $other->sendPasswordResetNotification('synthetic-token');
        Notification::assertSentTo($other, PrivateVerifyEmail::class);
        Notification::assertNotSentTo($other, PrivateResetPassword::class);
        config(['network.private_identity_mail' => false]);
        Notification::fake();
        $other->sendEmailVerificationNotification();
        Notification::assertNothingSent();
    }
}
