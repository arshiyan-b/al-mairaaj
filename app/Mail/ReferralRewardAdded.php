<?php

namespace App\Mail;

use App\Models\ReferralReward;
use App\Services\ChatService;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells a student that a friend they invited has paid, and what they earned. */
class ReferralRewardAdded extends Mailable
{
    public function __construct(
        public ReferralReward $reward,
        public float $balance,
        public int $rewardsLeft,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->amount()} has been added to your wallet");
    }

    public function content(): Content
    {
        $friend = $this->reward->friend;

        return new Content(view: 'emails.referral_reward', text: 'emails.text.referral_reward', with: [
            'name' => $this->reward->referrer->first_name,
            'friend' => ChatService::shortName($friend->first_name, $friend->last_name),
            'amount' => $this->amount(),
            'newBalance' => $this->rupees($this->balance),
        ]);
    }

    private function amount(): string
    {
        return $this->rupees($this->reward->amount);
    }

    private function rupees(float $amount): string
    {
        return 'Rs. '.number_format($amount, floor($amount) == $amount ? 0 : 2);
    }
}
