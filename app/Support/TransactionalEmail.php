<?php

namespace App\Support;

use App\Jobs\DeliverTransactionalEmail;
use App\Mail\ActivityEmail;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class TransactionalEmail
{
    private const KINDS = ['message' => 'messages', 'discussion' => 'notifications', 'owner' => 'notifications'];

    public static function publicReady(): bool
    {
        return (bool) config('network.public_activity_mail') && ! config('network.prelaunch')
            && ! config('network.staging') && config('mail.default') === 'smtp'
            && PrivateMail::smtpReady();
    }

    public static function queueReady(): bool
    {
        return self::publicReady() || (PrivateMail::ready('activity') && config('network.private_mail_all_members'));
    }

    private static function allowed(string $email): bool
    {
        return config('network.prelaunch')
            ? PrivateMail::allowed('activity', $email)
            : self::publicReady() && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function fingerprint(User $user): string
    {
        // Preserve private fingerprints; refuse pending events across modes.
        $address = strtolower(trim($user->email));
        $scope = config('network.prelaunch') ? $address : 'public-activity|'.$address;

        return hash_hmac('sha256', $scope, (string) config('app.key'));
    }

    // Only invoked at event creation, never scan historical events.
    public static function record(string $kind, int $event, int $member): void
    {
        if (! isset(self::KINDS[$kind])
            || ! MemberEmailPreferences::available() || ! Schema::hasTable('transactional_email_events')) {
            return;
        }
        $user = User::find($member);
        if (! $user || ! $user->hasVerifiedEmail() || ! self::allowed($user->email)
            || AccountRestrictions::blocked($member) || ! MemberEmailPreferences::forMember($member)[self::KINDS[$kind]]) {
            return;
        }
        $inserted = DB::table('transactional_email_events')->insertOrIgnore([
            'user_id' => $member, 'kind' => $kind, 'event_id' => $event,
            'recipient_fingerprint' => self::fingerprint($user), 'created_at' => now(),
        ]);
        if ($inserted !== 1) {
            return;
        }
        $id = DB::table('transactional_email_events')->where(['user_id' => $member, 'kind' => $kind, 'event_id' => $event])->value('id');
        DB::afterCommit(function () use ($id): void {
            try {
                DeliverTransactionalEmail::dispatch((int) $id)->onQueue('private-email');
            } catch (Throwable) {
                // No sensitive mail data in logs; never retry an uncertain dispatch.
                app(PrivateOperationalMonitor::class)->mailOutcome('dispatch_uncertain');
            }
        });
    }

    public static function deliver(int $id): void
    {
        if ((! PrivateMail::ready('activity') && ! self::publicReady()) || ! Schema::hasTable('transactional_email_events')) {
            return;
        }
        // Burn the attempt before contacting SMTP. An ambiguous transport failure
        // is deliberately not retried; the original in-site activity remains.
        if (DB::table('transactional_email_events')->where('id', $id)->whereNull('claimed_at')
            ->update(['claimed_at' => now()]) !== 1) {
            return;
        }
        try {
            $sent = DB::transaction(function () use ($id): bool {
                $event = DB::table('transactional_email_events')->where('id', $id)->first();
                $user = $event ? User::lockForUpdate()->find($event->user_id) : null;
                if (! $user || ! $user->hasVerifiedEmail() || ! isset(self::KINDS[$event->kind])
                    || ! MemberEmailPreferences::available() || ! self::allowed($user->email)
                    || ! hash_equals($event->recipient_fingerprint, self::fingerprint($user))
                    || AccountRestrictions::blocked($user->id) || ! MemberEmailPreferences::forMember($user->id)[self::KINDS[$event->kind]]
                    || $event->created_at < now()->subMinutes(15)->toDateTimeString() || ! self::eligible($event, $user)) {
                    return false;
                }
                $path = $event->kind === 'message' ? '/account/messages' : '/account/notifications';
                Mail::mailer(PrivateMail::transport())->to($user->email)->send(new ActivityEmail($event->kind === 'message', NetworkUrl::to(NetworkUrl::main(), $path)));

                return true;
            });
            if ($sent) {
                app(PrivateOperationalMonitor::class)->mailOutcome('transport_returned');
            }
        } catch (Throwable) {
            // SMTP acceptance may be ambiguous. Do not log recipient, body or
            // transport exception, and never replay a claimed event.
            app(PrivateOperationalMonitor::class)->mailOutcome('uncertain');
        }
    }

    private static function eligible(object $event, User $user): bool
    {
        $main = NetworkUrl::main();
        if ($event->kind === 'owner') {
            return OwnerNotifications::enabled() && OwnerNotifications::visible($user, $main)
                ->where('alert.id', $event->event_id)->whereNull('alert.read_at')->exists();
        }
        if ($event->kind === 'discussion') {
            return app(Community::class)->enabled($main, 'community')
                && NotificationPreferences::forMember($user->id)['discussion_replies']
                && app(AccountActivity::class)->discussionNotifications($user, $main)
                    ->where('notification.id', $event->event_id)->whereNull('notification.read_at')->exists();
        }
        $message = Message::find($event->event_id);
        $thread = $message ? Conversation::forMember($user->id)->find($message->conversation_id) : null;
        if (! $thread || $message->sender_id !== $thread->other($user->id)
            || $message->id <= $thread->{$thread->marker($user->id)}
            || AccountRestrictions::blocked($message->sender_id)) {
            return false;
        }

        return ! DB::table('user_blocks')->where(fn ($query) => $query
            ->where(['user_id' => $user->id, 'blocked_id' => $message->sender_id])
            ->orWhere(['user_id' => $message->sender_id, 'blocked_id' => $user->id]))->exists();
    }
}
