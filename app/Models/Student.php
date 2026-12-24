<?php

namespace App\Models;

use App\Services\ReferralService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;

class Student extends Model
{
    use HasFactory;
    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'father_name',
        'phone_number',
        'whatsapp_number',
        'email',
        'date_of_birth',
        'address',
        'city',
        'country',
        'otp_sent',
        'otp_verified',
        'user_created',
        'user_id',
        'referral_code_used',
        'referred_by_id',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'referral_code',
        'referral_code_used',
        'referred_by_id',
    ];

    protected $appends = ['full_name'];

    protected static function booted(): void
    {
        static::creating(function (Student $student) {
            $student->referral_code ??= ReferralService::generateCode();
        });
    }

    public function referrer()
    {
        return $this->belongsTo(Student::class, 'referred_by_id');
    }

    public function referrals()
    {
        return $this->hasMany(Student::class, 'referred_by_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function wallet()
    {
        return $this->hasOne(StudentWallet::class);
    }
    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn () => collect([$this->first_name, $this->middle_name, $this->last_name])
                ->filter()
                ->implode(' '),
        );
    }
}