<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class IdentityMail
{
    public const VERIFICATION_UNAVAILABLE = 'Your account is safe, but verification email could not be sent right now. Try resending in a minute or contact support.';

    public const RECOVERY_UNAVAILABLE = 'Password reset email is temporarily unavailable. Try again later or contact support.';

    // Inspect the configured post-preview mailer while the effective preview
    // mailer is still array. This is configuration evidence, not delivery proof.
    public static function publicConfigured(): bool
    {
        return ! in_array(false, self::configurationChecks(), true);
    }

    public static function configurationChecks(): array
    {
        $futureName = config('mail.prepared_public_profile')
            ? config('mail.after_preview_sender_name')
            : config('mail.from.name');

        return [
            'post_preview_smtp_selected' => config('mail.after_preview') === 'smtp',
            'authenticated_smtp_profile_ready' => PrivateMail::smtpReady(),
            'post_preview_sender_name_approved' => $futureName === 'CanadaMB',
            'active_sender_name_approved' => (bool) config('network.prelaunch') || config('mail.from.name') === 'CanadaMB',
        ];
    }

    public static function publicUsable(): bool
    {
        return ! config('network.staging')
            && (! app()->isProduction() || (config('mail.default') === 'smtp' && self::publicConfigured()));
    }

    public static function publicRegistrationPaused(): bool
    {
        return ! config('network.prelaunch') && config('network.public_registration_enabled') && ! self::publicUsable();
    }

    public static function markVerificationUnavailable(): void
    {
        request()->attributes->set('identity_verification_unavailable', true);
    }

    public static function verificationUnavailable(Request $request): bool
    {
        return $request->attributes->get('identity_verification_unavailable') === true;
    }

    public static function transportFailure(string $purpose): void
    {
        // Never report the exception, SMTP dialogue, recipient, token or link.
        Log::warning('Identity email transport failed.', ['purpose' => $purpose]);
    }
}
