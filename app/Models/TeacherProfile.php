<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Storage;

class TeacherProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'teacher_id',
        'name',
        'cnic',
        'gender',
        'city',
        'phone_number',
        'whatsapp_number',
        'email',
        'address',
        'highest_degree',
        'field_of_study',
        'university',
        'experience',
        'resume',
        'picture',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    protected $appends = [
        'resume_url',
        'picture_url',
    ];

    public function teacher()
    {
        return $this->belongsTo(Teacher::class);
    }

    public function getResumeUrlAttribute()
    {
        return $this->resume ? Storage::disk('public')->url($this->resume) : null;
    }

    public function getPictureUrlAttribute()
    {
        return $this->picture ? Storage::disk('public')->url($this->picture) : null;
    }
}
