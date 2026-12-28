<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ContactSubmission extends Mailable
{
    public function __construct(public string $portal, public string $topic, public string $replyAddress, public string $note) {}

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: [new Address($this->replyAddress)], subject: $this->portal.' contact form — '.$this->topic);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.contact-submission');
    }
}
