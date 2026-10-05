<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LectureWatchSession extends Model
{
    protected $fillable = [
        'token',
        'student_id',
        'course_video_id',
        'course_id',
        'teacher_id',
        'per_minute_cost',
        'teacher_pay_per_minute',
        'blocks_charged',
        'amount_charged',
        'teacher_earned',
        'student_transaction_id',
        'teacher_transaction_id',
        'status',
        'last_charged_at',
        'ended_at',
    ];

    protected $casts = [
        'per_minute_cost' => 'decimal:2',
        'teacher_pay_per_minute' => 'decimal:2',
        'amount_charged' => 'decimal:2',
        'teacher_earned' => 'decimal:2',
        'last_charged_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function video()
    {
        return $this->belongsTo(CourseVideo::class, 'course_video_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }
}
