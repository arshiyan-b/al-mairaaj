<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentWallet;

class WalletService
{
    public function getAuthenticatedStudentWallet()
    {
        return StudentWallet::where('student_id', auth()->user()->student->id)->first();
    }
    /** The student's wallet, created on the spot if they never had one. */
    public function walletFor(Student $student): StudentWallet
    {
        return StudentWallet::firstOrCreate(
            ['student_id' => $student->id],
            ['balance' => 0, 'currency' => 'PKR', 'status' => 'active'],
        );
    }
    public function credit(StudentWallet $wallet, float $amount): StudentWallet
    {
        $wallet->increment('balance', $amount);
        return $wallet->fresh();
    }
    public function debit(StudentWallet $wallet, float $amount): StudentWallet
    {
        $wallet->decrement('balance', $amount);
        return $wallet->fresh();
    }
}