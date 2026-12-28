<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A message an admin writes to students or teachers. Everyone gets their own copy. */
class AcademyMessage extends Mailable
{
    public function __construct(
        public string $heading,
        public string $body,
        public string $name,
        public string $role,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.academy_message', text: 'emails.text.academy_message');
    }
}
