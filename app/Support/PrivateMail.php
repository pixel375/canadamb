<?php

namespace App\Support;

use App\Models\User;

final class PrivateMail
{
    public static function ready(string $scope): bool
    {
        if (! in_array($scope, ['identity', 'activity'], true) || ! config('network.private_'.$scope.'_mail')
            || ! config('network.prelaunch') || config('network.public_registration_enabled')
            || config('network.public_indexing_enabled') || config('mail.default') !== 'array') {
            return false;
        }
        $allowed = config('network.private_mail_recipient_sha256');

        return is_string($allowed) && preg_match('/^[a-f0-9]{64}$/D', $allowed) === 1;
    }

    public static function allowed(string $scope, string $email): bool
    {
        return self::ready($scope)
            && hash_equals(config('network.private_mail_recipient_sha256'), hash('sha256', strtolower(trim($email))));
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
