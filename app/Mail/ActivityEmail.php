<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class ActivityEmail extends Mailable
{
    public function __construct(public readonly bool $message, public readonly string $destination) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->message ? 'New CanadaMB message' : 'New CanadaMB notification');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.activity', with: ['isPrivateMessage' => $this->message]);
    }
}
