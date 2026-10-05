<?php

namespace App\Services;

use App\Models\CourseVideo;
use App\Models\LectureWatchSession;
use App\Models\Student;
use App\Models\StudentWallet;
use App\Models\StudentWalletTransaction;
use App\Models\TeacherWallet;
use App\Models\TeacherWalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Pay-as-you-watch billing for recorded lectures.
 *
 * Pressing play opens a session and immediately charges the first 30-second
 * block. While the lecture keeps playing, the player reports every 30 seconds
 * and the next block is charged. Each block costs per_minute_cost / 2 and
 * credits the teacher teacher_pay_per_minute / 2.
 */
class LectureBillingService
{
    public const BLOCK_SECONDS = 30;

    /**
     * A block is only charged once at least this many wall-clock seconds have
     * passed since the previous one, so duplicate or early ticks (double
     * clicks, retries, tampered clients) can never charge twice.
     */
    public const MIN_SECONDS_BETWEEN_CHARGES = 25;

    /** A session with no charge for this long no longer unlocks the private stream. */
    public const STREAM_GRACE_MINUTES = 10;

    public function start(Student $student, CourseVideo $video): LectureWatchSession
    {
        $course = $video->course;

        // Only one active session per student per lecture - close any left
        // open by a previous tab or a closed browser.
        LectureWatchSession::where('student_id', $student->id)
            ->where('course_video_id', $video->id)
            ->where('status', 'active')
            ->update(['status' => 'ended', 'ended_at' => now()]);

        $session = LectureWatchSession::create([
            'token' => (string) Str::uuid(),
            'student_id' => $student->id,
            'course_video_id' => $video->id,
            'course_id' => $course->id,
            'teacher_id' => $course->teacher_id,
            'per_minute_cost' => $course->per_minute_cost,
            'teacher_pay_per_minute' => $course->teacher_pay_per_minute,
            'status' => 'active',
        ]);

        try {
            return $this->chargeNextBlock($session);
        } catch (HttpException $e) {
            // Couldn't pay for the first block - don't leave a session that
            // unlocks the stream.
            $session->update(['status' => 'ended', 'ended_at' => now()]);
            throw $e;
        }
    }

    public function chargeNextBlock(LectureWatchSession $session): LectureWatchSession
    {
        return DB::transaction(function () use ($session) {
            $session = LectureWatchSession::lockForUpdate()->findOrFail($session->id);

            if ($session->status !== 'active') {
                throw new HttpException(410, 'This viewing session has ended. Press play to continue.');
            }

            if ($session->last_charged_at
                && $session->last_charged_at->gt(now()->subSeconds(self::MIN_SECONDS_BETWEEN_CHARGES))) {
                return $session;
            }

            $blocks = $session->blocks_charged + 1;

            // Work from cumulative totals so per-block rounding never drifts.
            $newTotal = round($blocks * (float) $session->per_minute_cost / 2, 2);
            $amount = round($newTotal - (float) $session->amount_charged, 2);

            $newTeacherTotal = round($blocks * (float) $session->teacher_pay_per_minute / 2, 2);
            $teacherAmount = round($newTeacherTotal - (float) $session->teacher_earned, 2);

            if ($amount > 0) {
                $this->debitStudent($session, $amount, $newTotal, $blocks);
            }

            if ($teacherAmount > 0 && $session->teacher_id) {
                $this->creditTeacher($session, $teacherAmount, $newTeacherTotal, $blocks);
            }

            $session->fill([
                'blocks_charged' => $blocks,
                'amount_charged' => $newTotal,
                'teacher_earned' => $newTeacherTotal,
                'last_charged_at' => now(),
            ])->save();

            return $session;
        });
    }

    public function end(LectureWatchSession $session): void
    {
        if ($session->status === 'active') {
            $session->update(['status' => 'ended', 'ended_at' => now()]);
        }
    }

    public function walletFor(Student $student): StudentWallet
    {
        return StudentWallet::firstOrCreate(
            ['student_id' => $student->id],
            ['balance' => 0, 'currency' => 'PKR', 'status' => 'active'],
        );
    }

    /**
     * Whether the student currently has a live, paid-up session that may pull
     * this lecture's private file.
     */
    public function hasStreamAccess(Student $student, CourseVideo $video): bool
    {
        return LectureWatchSession::where('student_id', $student->id)
            ->where('course_video_id', $video->id)
            ->where('status', 'active')
            ->where('last_charged_at', '>', now()->subMinutes(self::STREAM_GRACE_MINUTES))
            ->exists();
    }

    private function debitStudent(LectureWatchSession $session, float $amount, float $sessionTotal, int $blocks): void
    {
        $wallet = StudentWallet::lockForUpdate()->find($this->walletFor($session->student)->id);

        if ((float) $wallet->balance < $amount) {
            throw new HttpException(402, 'Your wallet balance is too low to keep watching. Please top up your wallet.');
        }

        $wallet->balance = round((float) $wallet->balance - $amount, 2);
        $wallet->save();

        $attributes = [
            'amount' => $sessionTotal,
            'balance_after' => $wallet->balance,
            'description' => $this->description($session, $blocks),
        ];

        // One transaction per viewing session that grows as the student
        // watches, instead of a row every 30 seconds.
        $transaction = $session->student_transaction_id
            ? StudentWalletTransaction::find($session->student_transaction_id)
            : null;

        if ($transaction) {
            $transaction->update($attributes);
        } else {
            $transaction = StudentWalletTransaction::create($attributes + [
                'wallet_id' => $wallet->id,
                'type' => 'recorded_lecture',
                'transaction_type' => 'debit',
                'payment_method' => 'wallet',
                'status' => 'completed',
            ]);
            $session->student_transaction_id = $transaction->id;
        }
    }

    private function creditTeacher(LectureWatchSession $session, float $amount, float $sessionTotal, int $blocks): void
    {
        $wallet = TeacherWallet::firstOrCreate(
            ['teacher_id' => $session->teacher_id],
            ['balance' => 0, 'currency' => 'PKR', 'status' => 'active'],
        );
        $wallet = TeacherWallet::lockForUpdate()->find($wallet->id);

        $wallet->balance = round((float) $wallet->balance + $amount, 2);
        $wallet->save();

        $attributes = [
            'amount' => $sessionTotal,
            'balance_after' => $wallet->balance,
            'description' => $this->description($session, $blocks),
        ];

        $transaction = $session->teacher_transaction_id
            ? TeacherWalletTransaction::find($session->teacher_transaction_id)
            : null;

        if ($transaction) {
            $transaction->update($attributes);
        } else {
            $transaction = TeacherWalletTransaction::create($attributes + [
                'wallet_id' => $wallet->id,
                'type' => 'recorded_lecture',
                'transaction_type' => 'credit',
                'status' => 'completed',
            ]);
            $session->teacher_transaction_id = $transaction->id;
        }
    }

    private function description(LectureWatchSession $session, int $blocks): string
    {
        $title = $session->video?->title ?? 'Recorded lecture';
        $seconds = $blocks * self::BLOCK_SECONDS;
        $watched = $seconds >= 60
            ? intdiv($seconds, 60) . ' min' . ($seconds % 60 ? ' 30 sec' : '')
            : $seconds . ' sec';

        return "Recorded lecture: {$title} ({$watched})";
    }
}
