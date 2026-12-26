<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferralReward extends Model
{
    protected $fillable = ['referrer_id', 'friend_id', 'amount'];

    protected $casts = ['amount' => 'float'];

    public function referrer()
    {
        return $this->belongsTo(Student::class, 'referrer_id');
    }

    public function friend()
    {
        return $this->belongsTo(Student::class, 'friend_id');
    }
}
