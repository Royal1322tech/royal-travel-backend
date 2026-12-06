<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class B2BPasswordRecoveryMail extends Mailable
{
    public function __construct(#[\SensitiveParameter] private readonly string $link) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Royal Vacation | Reset your B2B password');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.b2b-password-recovery', with: ['link' => $this->link]);
    }
}
