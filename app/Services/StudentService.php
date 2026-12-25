<?php

namespace App\Services;

use App\Models\Student;

class StudentService
{
    public function getStudent($id)
    {
        return Student::findOrFail($id);
    }
    /** What a student sees and edits on their profile. */
    public const PROFILE_FIELDS = [
        'first_name', 'middle_name', 'last_name', 'father_name',
        'phone_number', 'whatsapp_number', 'date_of_birth',
        'address', 'city', 'country',
    ];
    public function profile(Student $student): array
    {
        return $student->only(['email', ...self::PROFILE_FIELDS]);
    }
    public function getAuthenticatedStudent()
    {
        return Student::find(auth()->user()->student->id);
    }
}