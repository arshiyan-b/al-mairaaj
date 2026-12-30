<?php

namespace App\Models;

use App\Support\PersonName;
use Illuminate\Database\Eloquent\Casts\Attribute;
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

    protected static function booted(): void
    {
        // Teachers log in with the email on their profile.
        static::saved(function (self $profile) {
            if ($profile->wasRecentlyCreated || $profile->wasChanged('email')) {
                $profile->teacher?->setRelation('profile', $profile)->syncLoginEmail();
            }
        });
    }

    /** Always stored as "Ahmed Ali", however it was typed. */
    protected function name(): Attribute
    {
        return Attribute::set(fn ($value) => PersonName::format($value));
    }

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
