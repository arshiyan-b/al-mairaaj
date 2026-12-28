<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Gives a teacher the new password an admin set for them. */
class TeacherPasswordReset extends Mailable
{
    public function __construct(
        public string $name,
        public string $loginEmail,
        #[\SensitiveParameter] public string $password,
    ) {}

    public function envelope(): Envelope
    {
        // No password here: subjects show in phone notifications.
        return new Envelope(subject: 'Your new Al Mairaaj password');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.teacher_password_reset', text: 'emails.text.teacher_password_reset');
    }
}
