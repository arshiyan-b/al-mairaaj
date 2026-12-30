<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchEnrollment;
use App\Models\LiveClass;
use App\Models\LiveClassEnrollment;
use App\Models\Student;
use App\Models\StudentWallet;
use App\Models\StudentWalletTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BatchEnrollmentService
{
    public function __construct(
        private WalletService $wallets,
        private WalletTransactionService $transactions,
        private LiveClassEnrollmentService $classEnrollments,
        private ReferralService $referrals,
    ) {}

    public function getEnrollmentsByStudentId($studentId)
    {
        return BatchEnrollment::with([
                'batch:id,title,status,start_date,end_date,total_classes,teacher_id,curriculum_subject_id',
                'batch.teacher:id,name,is_active',
                'batch.curriculumSubject:id,name,grade_id',
                'batch.curriculumSubject.grade:id,name,board_id',
                'batch.curriculumSubject.grade.board:id,name',
            ])
            ->where('student_id', $studentId)
            ->get();
    }
    public function batchIds($studentId)
    {
        return BatchEnrollment::where('student_id', $studentId)->pluck('batch_id');
    }
    public function isStudentEnrolled($studentId, $batchId)
    {
        return BatchEnrollment::where('student_id', $studentId)
            ->where('batch_id', $batchId)
            ->exists();
    }
    public function getAuthenticatedStudentEnrollments()
    {
        return BatchEnrollment::with([
                'batch:id,title,status,start_date,end_date,total_classes,teacher_id,curriculum_subject_id',
                'batch.teacher:id,name,is_active',
                'batch.curriculumSubject:id,name,grade_id',
                'batch.curriculumSubject.grade:id,name,board_id',
                'batch.curriculumSubject.grade.board:id,name',
            ])
            ->where('student_id', auth()->user()->student->id)
            ->get();
    }
    /**
     * In a batch that charges by class, paying for a class is what gets a
     * student in. Called once the payment is made, in the same transaction.
     */
    public function joinThroughClass(Student $student, LiveClass $class): void
    {
        foreach ($class->batches()->where('charge_per', 'class')->pluck('batches.id') as $batchId) {
            BatchEnrollment::firstOrCreate(
                ['batch_id' => $batchId, 'student_id' => $student->id],
                ['payment_status' => 'paid', 'status' => 'active'],
            );
        }
    }

    /**
     * Students of batches that charge by class who haven't paid for any of
     * the batch's classes, from when joining was free.
     */
    public function unpaidEnrollments(): Collection
    {
        return BatchEnrollment::whereHas('batch', fn ($q) => $q->where('charge_per', 'class'))
            ->with(['student', 'batch'])->get()
            ->reject(fn ($enrollment) => LiveClassEnrollment::where('student_id', $enrollment->student_id)
                ->whereHas('liveClass.batches', fn ($q) => $q->where('batches.id', $enrollment->batch_id))
                ->whereIn('id', StudentWalletTransaction::where('type', 'live_class_enrollment')
                    ->where('transaction_type', 'debit')->where('amount', '>', 0)
                    ->whereIn('wallet_id', StudentWallet::where('student_id', $enrollment->student_id)->select('id'))
                    ->select('enrollment_id'))
                ->exists())
            ->values();
    }

    /**
     * Join a batch that charges once: its price is taken from the wallet and
     * all its classes open. False if the student was already in it.
     */
    public function join(Student $student, Batch $batch): bool
    {
        $wallet = $this->wallets->walletFor($student);

        // Enrolled and paid, or neither.
        return DB::transaction(function () use ($student, $batch, $wallet) {
            // Holding the wallet makes a double click wait here, then find the enrollment.
            $wallet = StudentWallet::lockForUpdate()->findOrFail($wallet->id);
            $enrollment = BatchEnrollment::firstOrCreate(
                ['batch_id' => $batch->id, 'student_id' => $student->id],
                ['payment_status' => 'paid', 'status' => 'active'],
            );

            if (! $enrollment->wasRecentlyCreated) {
                return false;
            }

            if ($batch->price > 0) {
                $this->transactions->debitForAuthenticatedStudentLiveClassEnrollment(
                    $wallet,
                    $enrollment->id,
                    $batch->price,
                    'batch_enrollment',
                    'wallet',
                    'completed',
                    'Batch enrollment: '.$batch->title,
                );
                $this->referrals->rewardReferrerOf($student);
            }
            $this->classEnrollments->addIncludedClasses($student);

            return true;
        });
    }
}
