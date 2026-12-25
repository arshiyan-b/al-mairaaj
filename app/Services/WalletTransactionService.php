<?php

namespace App\Services;

use App\Models\StudentWallet;
use App\Models\StudentWalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class WalletTransactionService
{
    public const PAGE_SIZE = 20;

    /** Newest transactions, or the ones before $beforeId, for the wallet page. */
    public function page(StudentWallet $wallet, ?int $beforeId = null): array
    {
        $rows = StudentWalletTransaction::where('wallet_id', $wallet->id)
            ->when($beforeId, fn ($q) => $q->where('id', '<', $beforeId))
            ->orderByDesc('id')
            ->limit(self::PAGE_SIZE + 1)
            ->get();

        return [
            'has_more' => $rows->count() > self::PAGE_SIZE,
            'items' => $rows->take(self::PAGE_SIZE)->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->description ?: ucfirst(str_replace('_', ' ', $t->type ?? 'transaction')),
                'is_credit' => $t->transaction_type === 'credit',
                'amount' => (float) $t->amount,
                'balance_after' => $t->balance_after === null ? null : (float) $t->balance_after,
                'payment_method' => $t->payment_method,
                'date' => $t->created_at?->toIso8601String(),
            ])->values(),
        ];
    }

    /** Re-read the balance while holding the row, so two payments at once can't overwrite each other. */
    private function lock(StudentWallet $wallet): void
    {
        $wallet->setRawAttributes(StudentWallet::lockForUpdate()->findOrFail($wallet->id)->getAttributes(), true);
    }
    public function credit(
        StudentWallet $wallet,
        float $amount,
        ?string $type,
        ?string $paymentMethod = null,
        ?int $enrollmentId = null,
        ?string $description = null
    ): StudentWalletTransaction {

        return DB::transaction(function () use (
            $wallet,
            $amount,
            $enrollmentId,
            $type,
            $paymentMethod,
            $description
        ) {
            $this->lock($wallet);
            $wallet->balance += $amount;
            $wallet->save();

            return StudentWalletTransaction::create([
                'wallet_id'         => $wallet->id,
                'enrollment_id'     => $enrollmentId,
                'type'              => $type,
                'transaction_type'  => 'credit',
                'amount'            => $amount,
                'balance_after'     => $wallet->balance,
                'payment_method'    => $paymentMethod,
                'description'       => $description,
                'status'            => 'completed',
                'created_by'        => Auth::id(),
            ]);
        });
    }
    public function debitForAuthenticatedStudentLiveClassEnrollment(
        StudentWallet $wallet,
        int $enrollmentId,
        float $amount,
        string $type,
        string $paymentMethod,
        string $status = 'completed',
        ?string $description = null
    ): StudentWalletTransaction {

        return DB::transaction(function () use (
            $wallet,
            $enrollmentId,
            $amount,
            $type,
            $paymentMethod,
            $status,
            $description
        ) {

            $this->lock($wallet);
            abort_if((float) $wallet->balance < $amount, 402, 'Your wallet balance is too low. Please top up your wallet.');
            $wallet->balance -= $amount;
            $wallet->save();

            return StudentWalletTransaction::create([
                'wallet_id'         => $wallet->id,
                'enrollment_id'     => $enrollmentId,
                'type'              => $type,
                'transaction_type'  => 'debit',
                'amount'            => $amount,
                'balance_after'     => $wallet->balance,
                'payment_method'    => $paymentMethod,
                'description'       => $description,
                'status'            => $status,
                'created_by'        => Auth::id(),
            ]);
        });
    }
}