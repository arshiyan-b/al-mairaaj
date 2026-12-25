<?php

namespace App\Services;

use App\Models\StudentWallet;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoucherService
{
    public function __construct(private WalletTransactionService $transactions) {}

    public function getVouchers()
    {
        return Voucher::withCount('redemptions')
            ->latest()
            ->get();
    }
    public function getVoucher($id)
    {
        return Voucher::find($id);
    }
    public function getVoucherWithRedemptions($id)
    {
        return Voucher::with(['redemptions' => function ($query) {
            $query->with('student')->latest('redeemed_at');
        }])->findOrFail($id);
    }
    public function create(array $data)
    {
        return Voucher::create($data);
    }
    /** Adds the voucher's value to the student's wallet, once per student. */
    public function redeem(string $code, StudentWallet $wallet): VoucherRedemption
    {
        return DB::transaction(function () use ($code, $wallet) {
            // Holding the wallet makes a double click wait here, then fail the check.
            StudentWallet::lockForUpdate()->findOrFail($wallet->id);
            $voucher = Voucher::where('code', $code)->firstOrFail();
            $mine = ['student_id' => $wallet->student_id, 'voucher_id' => $voucher->id];

            if (VoucherRedemption::where($mine)->exists()) {
                throw ValidationException::withMessages(['code' => 'You have already redeemed this voucher.']);
            }

            $redemption = VoucherRedemption::create($mine + ['redeemed_at' => now()]);
            $this->transactions->credit(
                wallet: $wallet,
                amount: $voucher->discount_value,
                type: 'voucher',
                paymentMethod: 'wallet',
                description: "Voucher redeemed: {$voucher->code}",
            );

            return $redemption->setRelation('voucher', $voucher);
        });
    }
}
