<?php

namespace App\Http\Controllers;

use App\Models\ReferralReward;
use App\Models\ReferralSetting;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function index()
    {
        return view('admin.wallet.referrals', [
            'settings' => ReferralSetting::current(),
            'rewards' => ReferralReward::with(['referrer', 'friend'])->latest('id')->get(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'reward_amount' => 'required|numeric|min:0|max:100000',
            'max_rewards' => 'required|integer|min:0|max:1000',
            'include_past' => 'required|boolean',
        ]);

        ReferralSetting::current()->update($data);

        return redirect()->route('admin.referrals.index')->with('success', 'Referral settings saved.');
    }
}
