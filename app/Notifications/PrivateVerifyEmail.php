<?php

namespace App\Notifications;

use App\Support\PrivateMail;
use Illuminate\Auth\Notifications\VerifyEmail;

final class PrivateVerifyEmail extends VerifyEmail
{
    public function toMail($notifiable)
    {
        return parent::toMail($notifiable)->mailer(PrivateMail::transport());
    }
}
