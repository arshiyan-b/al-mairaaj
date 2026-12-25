<?php

namespace App\Services;

use App\Models\Teacher;

class TeacherService
{
    public function getTeachers()
    {
        return Teacher::active()->with([
            'allowed_classes.grade.board',
            'application.teacherDocs',
        ])->orderBy('name')->get();
    }

    public function getTeacher($id)
    {
        return Teacher::active()->with([
            'allowed_classes.grade.board',
            'application.teacherDocs',
        ])->findOrFail($id);
    }
}