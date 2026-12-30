<?php

namespace App\Mail;

use App\Models\TeacherMeeting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Invites a teacher to a meeting, or tells them it changed or was canceled. */
class TeacherMeetingNotice extends Mailable
{
    /** @param string $news invited, started, changed or canceled */
    public function __construct(
        public TeacherMeeting $meeting,
        public string $name,
        public string $news,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading().': '.$this->meeting->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.teacher_meeting', text: 'emails.text.teacher_meeting', with: [
            'heading' => $this->heading(),
            'intro' => match ($this->news) {
                'invited' => 'the academy has invited you to an online meeting.',
                'started' => 'the academy has started an online meeting and is waiting for you to join.',
                'changed' => 'the details of a meeting you are invited to have changed. These are the new details.',
                'canceled' => 'you no longer need to attend this meeting. It was canceled, or you were taken off the list.',
            },
            'when' => $this->meeting->when(),
        ]);
    }

    private function heading(): string
    {
        return match ($this->news) {
            'invited' => 'Meeting invitation',
            'started' => 'Meeting on now',
            'changed' => 'Meeting changed',
            'canceled' => 'Meeting canceled',
        };
    }
}
