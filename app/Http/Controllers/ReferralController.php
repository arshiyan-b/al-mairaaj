<?php

namespace App\Http\Controllers;

use App\Models\ReferralReward;
use App\Models\ReferralSetting;
use App\Services\ReferralService;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function index(ReferralService $referrals)
    {
        $incomplete = $referrals->incompleteFriends(); // first, as it adds rewards that became due

        // What needs an admin comes first.
        $rewards = ReferralReward::with(['referrer', 'friend'])->latest('id')->get()
            ->sortBy(fn ($reward) => $reward->status !== 'pending')->values();

        return view('admin.wallet.referrals', [
            'settings' => ReferralSetting::current(),
            'rewards' => $rewards,
            'payments' => $referrals->paymentsOf($rewards->where('status', 'pending')->pluck('friend_id')),
            'atLimit' => $referrals->referrersAtLimit(),
            'incomplete' => $incomplete,
        ]);
    }

    public function approve(ReferralReward $reward, ReferralService $referrals)
    {
        $approved = $referrals->approve($reward);

        return redirect()->route('admin.referrals.index')->with(
            $approved ? 'success' : 'error',
            $approved
                ? 'Rs. '.number_format($reward->amount)." was added to {$reward->referrer?->full_name}'s wallet."
                : 'This reward was already approved.'
        );
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'reward_amount' => 'required|numeric|min:0|max:100000',
            'max_rewards' => 'required|integer|min:0|max:1000',
        ]);

        ReferralSetting::current()->update($data);

        return redirect()->route('admin.referrals.index')->with('success', 'Referral settings saved.');
    }
}
