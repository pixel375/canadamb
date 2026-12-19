<?php

namespace App\Support;

final class PublicIdentityMailProfile
{
    /**
     * CanadaMB's approved public identity profile is separate from the
     * legacy preview/null mailer. It cannot send until preview is off.
     * An explicit non-SMTP public setting fails closed to the array mailer.
     */
    public static function resolve(bool $productionPortal, bool $preview, mixed $legacyMailer, mixed $legacyName, mixed $publicMailer): array
    {
        $after = $productionPortal ? ($publicMailer === 'smtp' ? 'smtp' : 'array') : $legacyMailer;
        $afterName = $productionPortal ? 'CanadaMB' : $legacyName;

        return [
            'prepared_public_profile' => $productionPortal,
            'default' => $preview ? 'array' : $after,
            'after_preview' => $after,
            'after_preview_sender_name' => $afterName,
            'sender_name' => $preview ? $legacyName : $afterName,
        ];
    }
}
