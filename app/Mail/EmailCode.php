<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The six-digit code that confirms an email address or a password reset. */
class EmailCode extends Mailable
{
    public function __construct(
        public string $code,
        public string $name,
        public bool $forReset,
        public string $link,
        public int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        // The code comes first, so it can be read from the notification.
        return new Envelope(subject: $this->forReset
            ? "{$this->code} is your code to reset your password"
            : "{$this->code} is your code to confirm your email");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.code', text: 'emails.text.code');
    }
}
