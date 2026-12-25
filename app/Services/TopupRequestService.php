<?php

namespace App\Services;

use App\Services\WalletTransactionService;

use App\Models\TopupRequest;
use App\Models\StudentWallet;
use Illuminate\Http\UploadedFile;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TopupRequestService
{
    protected WalletTransactionService $walletTransactionService;

    public function __construct(WalletTransactionService $walletTransactionService)
    {
        $this->walletTransactionService = $walletTransactionService;
    }
    public function getTopupRequests()
    {
        return TopupRequest::all();
    }
    public function getTopupRequest($id)
    {
        return TopupRequest::findOrFail($id);
    }
    /** What a student is still waiting for, and what was turned down lately and why. */
    public function recentFor(StudentWallet $wallet)
    {
        return TopupRequest::where('wallet_id', $wallet->id)
            ->where(fn ($q) => $q->where('status', 'pending')
                ->orWhere(fn ($q) => $q->where('status', 'rejected')->where('processed_at', '>', now()->subDays(14))))
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'amount' => (float) $r->amount,
                'payment_method' => $r->payment_method,
                'status' => $r->status,
                'note' => $r->status === 'rejected' ? $r->admin_note : null,
                'date' => ($r->requested_at ?? $r->created_at)?->toIso8601String(),
            ]);
    }
    public function create(StudentWallet $wallet, array $data, ?UploadedFile $screenshot): TopupRequest
    {
        return DB::transaction(function () use ($wallet, $data, $screenshot) {

            $proofImage = null;

            if ($screenshot) {
                $proofImage = $screenshot->store('topup_request_screenshots', 'private');
            }

            return TopupRequest::create([
                'wallet_id' => $wallet->id,
                'amount' => $data['amount'],
                'payment_method' => $data['payment_method'],

                'mobile_number' => $data['mobile_number'] ?? null,
                'account_name' => $data['account_name'] ?? null,

                'bank_name' => $data['bank_name'] ?? null,
                'bank_account_name' => $data['bank_account_name'] ?? null,
                'bank_account_number' => $data['bank_account_number'] ?? null,

                'screenshot' => $proofImage,

                'status' => 'pending',
                'requested_at' => now(),
            ]);
        });
    }
    /** Null if the request had already been decided. */
    public function updateStatus(TopupRequest $topupRequest, string $status): ?TopupRequest
    {
        // Decided once: a second click or tab must not credit the wallet again.
        return DB::transaction(function () use ($topupRequest, $status) {
            $topupRequest = TopupRequest::lockForUpdate()->findOrFail($topupRequest->id);

            if ($topupRequest->status !== 'pending') {
                return null;
            }

            $topupRequest->update([
                'status' => $status,
                'processed_at' => now(),
                'processed_by' => Auth::id(),
            ]);

            if ($status === 'approved') {
                $this->walletTransactionService->credit(
                    wallet: $topupRequest->wallet,
                    amount: $topupRequest->amount,
                    type: 'topup',
                    paymentMethod: $topupRequest->payment_method,
                    description: 'Wallet top-up approved'
                );
            }

            return $topupRequest;
        });
    }
}
