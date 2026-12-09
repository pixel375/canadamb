<?php

namespace App\Notifications;

use App\Support\PrivateMail;
use Illuminate\Auth\Notifications\ResetPassword;

final class PrivateResetPassword extends ResetPassword
{
    public function toMail($notifiable)
    {
        return parent::toMail($notifiable)->mailer(PrivateMail::transport());
    }
}
