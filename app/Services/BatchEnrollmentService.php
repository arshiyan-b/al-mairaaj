<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchEnrollment;
use App\Models\Student;
use App\Models\StudentWallet;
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
     * Join the batch. A batch that charges once takes its price from the
     * wallet and opens all its classes; otherwise joining is free. False if
     * the student was already in it.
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

            if ($batch->coversClasses() && $batch->price > 0) {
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
