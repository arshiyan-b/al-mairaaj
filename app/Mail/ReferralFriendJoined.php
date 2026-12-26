<?php

namespace App\Mail;

use App\Models\Student;
use App\Services\ChatService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells a student that a friend joined with their code, and when the reward comes. */
class ReferralFriendJoined extends Mailable
{
    public function __construct(
        public Student $referrer,
        public Student $friend,
        public float $rewardAmount,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->friendName()} joined with your referral code");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.referral_joined', text: 'emails.text.referral_joined', with: [
            'name' => $this->referrer->first_name,
            'friendName' => $this->friendName(),
            'amount' => 'Rs. '.number_format($this->rewardAmount, floor($this->rewardAmount) == $this->rewardAmount ? 0 : 2),
        ]);
    }

    private function friendName(): string
    {
        return ChatService::shortName($this->friend->first_name, $this->friend->last_name);
    }
}
