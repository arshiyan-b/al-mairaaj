<?php

namespace App\Services;

use App\Models\LiveClassEnrollment;

class LiveClassEnrollmentService
{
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