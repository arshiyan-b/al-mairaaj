<?php

namespace App\Services;

use App\Models\BatchEnrollment;
use App\Models\LiveClass;
use App\Models\LiveClassEnrollment;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

class LiveClassEnrollmentService
{
    /**
     * Enroll the student in every class covered by a batch they paid for as a
     * whole. Also run when their pages load, to pick up classes added since.
     */
    public function addIncludedClasses(Student $student): void
    {
        $missing = fn () => LiveClass::query()
            ->whereHas('batches', fn ($q) => $q->where('charge_per', 'batch')
                ->whereHas('enrollments', fn ($q) => $q->where('student_id', $student->id)))
            ->whereDoesntHave('enrollments', fn ($q) => $q->where('student_id', $student->id))
            ->pluck('id');

        if ($missing()->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($student, $missing) {
            // Two pages loading at once must not both add the same class.
            BatchEnrollment::where('student_id', $student->id)->lockForUpdate()->get();
            $missing()->each(fn ($id) => $this->create($id, $student->id));
        });
    }
    public function getAuthenticatedStudentEnrollments()
    {
        return LiveClassEnrollment::where('student_id', auth()->user()->student->id)
            ->where('status', 'enrolled')
            ->with(['liveClass' => fn ($q) => $q->withRecordingsCount()->with('batches.curriculumSubjects')])
            ->latest()
            ->get();
    }
    public function isEnrolled($liveClassId, $studentId): bool
    {
        return LiveClassEnrollment::where('live_class_id', $liveClassId)
            ->where('student_id', $studentId)
            ->where('status', 'enrolled')
            ->exists();
    }
    public function create($liveClassId, $studentId)
    {
        return LiveClassEnrollment::create([
            'live_class_id' => $liveClassId,
            'student_id'    => $studentId,
            'status'        => 'enrolled',
            'remarks'       => null,
        ]);
    }
}