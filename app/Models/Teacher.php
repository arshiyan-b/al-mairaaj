<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Storage;

class Teacher extends Model
{
    use HasFactory;
    protected $fillable = [
        'name',
        'application_id',
        'user_created',
        'user_id',
        'status',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'application',
    ];

    protected $appends = [
        'picture_url',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function application()
    {
        return $this->belongsTo(TeacherApplication::class, 'application_id');
    }
    public function allowed_classes()
    {
        return $this->hasMany(AllowedClass::class);
    }

    public function wallet()
    {
        return $this->hasOne(TeacherWallet::class);
    }

    public function profile()
    {
        return $this->hasOne(TeacherProfile::class);
    }

    public function getPictureUrlAttribute()
    {
        $picture = $this->application?->teacherDocs
            ?->firstWhere('type', 'picture');

        if (! $picture) {
            return null;
        }

        return Storage::disk('public')->url($picture->file_path);
    }
}