<?php

namespace App\Models;

use App\Notifications\PrivateResetPassword;
use App\Notifications\PrivateVerifyEmail;
use App\Support\AccountRestrictions;
use App\Support\IdentityMail;
use App\Support\PrivateMail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'homepage_hidden_sections'])]
class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function sendEmailVerificationNotification(): void
    {
        if ($this->hasVerifiedEmail()) {
            return;
        }

        if (config('network.prelaunch')) {
            if (! PrivateMail::identity($this)) {
                return;
            }
        } elseif (! IdentityMail::publicUsable() || AccountRestrictions::blocked($this->id)) {
            IdentityMail::markVerificationUnavailable();

            return;
        }

        try {
            if (config('network.prelaunch')) {
                $this->notify(new PrivateVerifyEmail);
            } else {
                parent::sendEmailVerificationNotification();
            }
        } catch (TransportExceptionInterface) {
            // The account may already be committed. Keep verification required
            // and let the member resend instead of returning a broken signup.
            IdentityMail::transportFailure('verification');
            IdentityMail::markVerificationUnavailable();
        }
    }

    public function sendPasswordResetNotification($token): void
    {
        try {
            if (! config('network.prelaunch') && IdentityMail::publicUsable() && ! AccountRestrictions::blocked($this->id)) {
                parent::sendPasswordResetNotification($token);
            } elseif ($this->hasVerifiedEmail() && PrivateMail::identity($this)) {
                $this->notify(new PrivateResetPassword($token));
            }
        } catch (TransportExceptionInterface) {
            // The public reset response must remain identical for an existing
            // account, a missing account and a failed SMTP attempt.
            IdentityMail::transportFailure('password-reset');
        }
    }

    public function profileVersion(): string
    {
        return hash('sha256', json_encode([$this->id, $this->name], JSON_THROW_ON_ERROR));
    }

    public function testVerificationVersion(): string
    {
        return hash('sha256', json_encode([$this->id, $this->name, $this->email], JSON_THROW_ON_ERROR));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'session_version' => 'integer',
            'homepage_hidden_sections' => 'array',
        ];
    }
}
