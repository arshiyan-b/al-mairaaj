<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CurriculumSubject extends Model
{
    protected $table = 'curriculum_subjects';

    protected $fillable = [
        'grade_id',
        'code',
        'name',
    ];

    protected $appends = [ 'complete_name', ];

    protected $hidden = [ 'pivot', ];

    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }
    /** e.g. "CAIE - O Level: 5054 - Physics" */
    public function getClassNameAttribute()
    {
        return "{$this->grade?->board?->name} - {$this->grade?->name}: {$this->complete_name}";
    }
    /** The same for students: "CAIE O Level · 5054 - Physics" */
    public function getStudentLabelAttribute()
    {
        return trim("{$this->grade?->board?->name} {$this->grade?->name}")." · {$this->complete_name}";
    }
    public function getCompleteNameAttribute()
    {
        return $this->code ? $this->code . ' - ' . $this->name : $this->name;
    }
}