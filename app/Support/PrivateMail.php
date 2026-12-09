<?php

namespace App\Support;

use App\Models\User;

final class PrivateMail
{
    public static function ready(string $scope): bool
    {
        if (! in_array($scope, ['identity', 'activity'], true) || ! config('network.private_'.$scope.'_mail')
            || ! config('network.prelaunch') || config('network.staging') || config('network.public_registration_enabled')
            || config('network.public_indexing_enabled') || config('mail.default') !== 'array') {
            return false;
        }
        if (config('network.private_mail_all_members')) {
            $hash = config('network.prelaunch_password_hash');

            return is_string($hash) && password_get_info($hash)['algoName'] === 'bcrypt' && self::smtpReady();
        }

        $allowed = config('network.private_mail_recipient_sha256');

        return is_string($allowed) && preg_match('/^[a-f0-9]{64}$/D', $allowed) === 1;
    }

    public static function allowed(string $scope, string $email): bool
    {
        $email = strtolower(trim($email));

        return self::ready($scope) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && (config('network.private_mail_all_members')
                || hash_equals(config('network.private_mail_recipient_sha256'), hash('sha256', $email)));
    }

    private static function smtpReady(): bool
    {
        $smtp = config('mail.mailers.smtp', []);
        $from = (string) config('mail.from.address');

        return ($smtp['host'] ?? null) === 'smtp.hostinger.com' && (int) ($smtp['port'] ?? 0) === 465
            && ($smtp['scheme'] ?? null) === 'smtps' && blank($smtp['url'] ?? null)
            && filled($smtp['password'] ?? null) && ($smtp['username'] ?? null) === $from
            && filter_var($from, FILTER_VALIDATE_EMAIL) !== false && str_ends_with(strtolower($from), '@canadamb.ca');
    }

    public static function identity(User $user): bool
    {
        return self::allowed('identity', $user->email) && ! AccountRestrictions::blocked($user->id);
    }

    public static function transport(): string
    {
        // A synthetic test cannot reach the SMTP transport even if its flags are enabled.
        return app()->isProduction() ? 'smtp' : 'array';
    }
}
