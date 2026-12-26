<?php

namespace App\Services;

use App\Models\StudentWallet;
use App\Models\StudentWalletTransaction;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    /**
     * Undo every redemption: remove the records and take the money back out
     * of the wallets, never below zero. Money already spent stays spent.
     * Students can use their codes again afterwards. Without $apply it only
     * reports what would happen.
     */
    public function clearRedemptions(bool $apply): array
    {
        return DB::transaction(function () use ($apply) {
            $redemptions = VoucherRedemption::with(['voucher', 'student'])->orderBy('id')->lockForUpdate()->get();
            $result = ['redemptions' => $redemptions->count(), 'taken' => 0.0, 'kept' => 0.0, 'students' => [], 'backup' => null];

            if ($apply) {
                $result['backup'] = 'voucher-redemptions-'.now()->format('Ymd-His').'.json';
                $wallets = StudentWallet::whereIn('student_id', $redemptions->pluck('student_id'))->get(['id', 'student_id', 'balance']);
                // Without a saved copy there is no way back, so stop here if it fails.
                throw_unless(Storage::disk('local')->put($result['backup'], json_encode([
                    'redemptions' => $redemptions->map->getAttributes(),
                    'wallets' => $wallets->map->getAttributes(),
                ])), \RuntimeException::class, 'Could not save a copy of the redemptions. Nothing was changed.');
                $result['backup'] = Storage::disk('local')->path($result['backup']);
            }

            foreach ($redemptions->groupBy('student_id') as $studentId => $mine) {
                $wallet = StudentWallet::where('student_id', $studentId)->lockForUpdate()->first();
                $given = round($mine->sum(fn ($r) => $this->amountGiven($r, $wallet)), 2);
                $take = round(max(0, min($given, (float) $wallet?->balance)), 2);

                if ($apply && $take > 0) {
                    $wallet->balance = round((float) $wallet->balance - $take, 2);
                    $wallet->save();
                    StudentWalletTransaction::create([
                        'wallet_id' => $wallet->id,
                        'type' => 'voucher_reversal',
                        'transaction_type' => 'debit',
                        'amount' => $take,
                        'balance_after' => $wallet->balance,
                        'payment_method' => 'wallet',
                        'description' => 'Voucher credit removed',
                        'status' => 'completed',
                    ]);
                }

                $result['taken'] += $take;
                $result['kept'] += $given - $take;
                $result['students'][] = [
                    $mine->first()->student?->full_name ?? "Student {$studentId}",
                    number_format($given, 2),
                    number_format($take, 2),
                    number_format((float) $wallet?->balance - ($apply ? 0 : $take), 2),
                ];
            }

            if ($apply) {
                VoucherRedemption::whereIn('id', $redemptions->pluck('id'))->delete();
            }

            return $result;
        });
    }

    /** What the voucher really added to the wallet; its value may have been edited since. */
    private function amountGiven(VoucherRedemption $redemption, ?StudentWallet $wallet): float
    {
        if (! $wallet || ! $redemption->voucher) {
            return 0;
        }

        return (float) (StudentWalletTransaction::where('wallet_id', $wallet->id)
            ->where('type', 'voucher')
            ->where('description', "Voucher redeemed: {$redemption->voucher->code}")
            ->latest('id')
            ->value('amount') ?? 0);
    }
}
