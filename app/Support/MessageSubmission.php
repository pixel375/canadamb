<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MessageSubmission
{
    private const PREFIX = 'canadamb:message-submission:';

    public static function issue(int $sender, int|string $conversation): string
    {
        $value = now()->addDay()->timestamp.'.'.Str::random(40);

        return $value.'.'.self::sign($sender, $conversation, $value);
    }

    public static function receipt(int $sender, int|string $conversation, ?string $token, bool $allowExpired = false): ?array
    {
        // Compatibility with earlier clients that do not supply a form token.
        if ($token === null) {
            return null;
        }
        if (! preg_match('/^([0-9]{1,12})\.([a-zA-Z0-9]{40})\.([a-f0-9]{64})$/D', $token, $parts)
            || (! $allowExpired && (int) $parts[1] <= now()->timestamp)
            || ! hash_equals(self::sign($sender, $conversation, $parts[1].'.'.$parts[2]), $parts[3])) {
            throw ValidationException::withMessages(['submission' => 'This message form has expired. Review your message and try again.']);
        }

        return ['key' => self::PREFIX.$sender.':'.hash('sha256', $token), 'expiration' => (int) $parts[1]];
    }

    public static function inquiryScope(string $path, int $recipient): string
    {
        return 'inquiry:'.$path.':'.$recipient;
    }

    public static function fingerprint(string $body, ?string $photo, ?string $document): string
    {
        return hash_hmac('sha256', serialize([$body, $photo, $document]), (string) config('app.key'));
    }

    public static function alreadySent(?array $receipt, string $fingerprint, bool $lock = false): bool
    {
        if ($receipt === null) {
            return false;
        }
        $query = DB::table('cache')->where('key', $receipt['key']);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $row) {
            return false;
        }
        if (! hash_equals($row->value, $fingerprint)) {
            throw ValidationException::withMessages(['submission' => 'This message form was already used. Review your message before sending again.']);
        }

        return true;
    }

    public static function expired(?array $receipt): bool
    {
        return $receipt !== null && $receipt['expiration'] <= now()->timestamp;
    }

    // Written in the same database transaction as the message.
    public static function record(?array $receipt, string $fingerprint, int $sender, bool $retainAfterExpiry = false): void
    {
        if ($receipt === null) {
            return;
        }
        DB::table('cache')->where('key', 'like', self::PREFIX.$sender.':%')
            ->where('expiration', '<=', now()->timestamp)->delete();
        if ($retainAfterExpiry) {
            // A late retry can still acknowledge a previously committed reply.
            $receipt['expiration'] += 7 * 86400;
        }
        DB::table('cache')->insert($receipt + ['value' => $fingerprint]);
    }

    private static function sign(int $sender, int|string $conversation, string $value): string
    {
        return hash_hmac('sha256', 'message-submission|'.$sender.'|'.$conversation.'|'.$value, (string) config('app.key'));
    }
}
