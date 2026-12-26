<?php

namespace App\Services;

use App\Mail\ReferralFriendJoined;
use App\Mail\ReferralRewardAdded;
use App\Models\ReferralReward;
use App\Models\ReferralSetting;
use App\Models\Student;
use App\Models\StudentWallet;
use App\Support\MailLater;
use Illuminate\Support\Facades\DB;

class ReferralService
{
    // No 0/O, 1/I/L - codes get read out loud and typed by hand.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function normalize(?string $code): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', (string) $code));
    }

    public static function generateCode(): string
    {
        do {
            $code = 'AM';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (
            in_array($code, config('referral.academy_codes'), true)
            || Student::where('referral_code', $code)->exists()
        );

        return $code;
    }

    public function isAcademyCode(string $code): bool
    {
        return in_array(self::normalize($code), config('referral.academy_codes'), true);
    }

    public function findReferrer(?string $code): ?Student
    {
        $code = self::normalize($code);

        return $code === '' ? null : Student::where('referral_code', $code)->first();
    }

    public function isValid(string $code): bool
    {
        return $this->isAcademyCode($code) || $this->findReferrer($code) !== null;
    }

    /** Whether a student's code has already earned them every reward they can get. */
    public function isUsedUp(string $code): bool
    {
        $referrer = $this->isAcademyCode($code) ? null : $this->findReferrer($code);

        return $referrer !== null && $this->limitReached($referrer, ReferralSetting::current());
    }

    /** With a limit of 0 there are no rewards to use up, so codes keep working. */
    private function limitReached(Student $referrer, ReferralSetting $settings): bool
    {
        return $settings->max_rewards > 0
            && ReferralReward::where('referrer_id', $referrer->id)->count() >= $settings->max_rewards;
    }

    /**
     * The student's own code, created on the spot for anyone who somehow
     * doesn't have one yet.
     */
    public function codeFor(Student $student): string
    {
        if (! $student->referral_code) {
            $student->referral_code = self::generateCode();
            $student->save();
        }

        return $student->referral_code;
    }

    /**
     * Called when a new student confirms their email: tells whoever invited
     * them, unless no reward could come of it.
     */
    public function friendJoined(Student $friend): void
    {
        $settings = ReferralSetting::current();
        $referrer = $friend->referrer;

        if ($referrer?->email && $settings->reward_amount > 0 && $this->counts($friend, $settings)
            && ReferralReward::where('referrer_id', $referrer->id)->count() < $settings->max_rewards) {
            MailLater::to($referrer->email, new ReferralFriendJoined($referrer, $friend, $settings->reward_amount));
        }
    }

    /**
     * Called when a student pays for a class: the friend who referred them
     * gets the reward, once per student and up to the admin's limit.
     */
    public function rewardReferrerOf(Student $friend): ?ReferralReward
    {
        $settings = ReferralSetting::current();
        $referrer = $friend->referrer;

        if (! $referrer || $referrer->is($friend) || $settings->reward_amount <= 0 || ! $this->counts($friend, $settings)) {
            return null;
        }

        return DB::transaction(function () use ($friend, $referrer, $settings) {
            // Holding the wallet stops two friends paying at once from passing the limit.
            $wallet = StudentWallet::lockForUpdate()->findOrFail(app(WalletService::class)->walletFor($referrer)->id);

            if (ReferralReward::where('friend_id', $friend->id)->exists()
                || ReferralReward::where('referrer_id', $referrer->id)->count() >= $settings->max_rewards) {
                return null;
            }

            $reward = ReferralReward::create([
                'referrer_id' => $referrer->id,
                'friend_id' => $friend->id,
                'amount' => $settings->reward_amount,
            ]);
            app(WalletTransactionService::class)->credit(
                wallet: $wallet,
                amount: $settings->reward_amount,
                type: 'referral',
                paymentMethod: 'wallet',
                description: 'Referral reward: '.ChatService::shortName($friend->first_name, $friend->last_name),
            );

            $left = $settings->max_rewards - ReferralReward::where('referrer_id', $referrer->id)->count();
            $this->emailReward($reward, (float) $wallet->balance, max(0, $left));

            return $reward;
        });
    }

    private function emailReward(ReferralReward $reward, float $balance, int $left): void
    {
        if (! $reward->referrer->email) {
            return;
        }

        MailLater::to($reward->referrer->email, new ReferralRewardAdded($reward, $balance, $left));
    }

    /** Friends who joined before rewards launched earn nothing. */
    private function counts(Student $friend, ReferralSetting $settings): bool
    {
        return $friend->created_at && $friend->created_at->gte($settings->started_at);
    }

    /** The student's code, their rewards and the friends who used it. */
    public function summary(Student $student): array
    {
        $code = $this->codeFor($student);

        // Only friends who finished registering (verified their email) count.
        $joined = $student->referrals()->where('otp_verified', 1);
        $settings = ReferralSetting::current();
        $rewards = ReferralReward::where('referrer_id', $student->id)->pluck('amount', 'friend_id');
        $open = $settings->reward_amount > 0 && $rewards->count() < $settings->max_rewards;

        return [
            'code' => $code,
            'link' => route('register', ['ref' => $code]),
            'count' => (clone $joined)->count(),
            'reward' => [
                'amount' => $settings->reward_amount,
                'limit' => $settings->max_rewards,
                'earned_count' => $rewards->count(),
                'earned_total' => (float) $rewards->sum(),
                'used_up' => $this->limitReached($student, $settings),
            ],
            'friends' => $joined->latest('id')->take(10)->get()->map(fn ($friend) => [
                'name' => ChatService::shortName($friend->first_name, $friend->last_name),
                'joined' => $friend->created_at?->format('d M Y'),
                'earned' => isset($rewards[$friend->id]) ? (float) $rewards[$friend->id] : null,
                // Still to come once this friend pays for a class.
                'waiting' => $open && ! isset($rewards[$friend->id]) && $this->counts($friend, $settings),
            ]),
        ];
    }
}
