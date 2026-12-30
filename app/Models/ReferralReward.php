<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Earned when a friend has paid for a whole batch: pending until an admin approves it, then in the wallet. */
class ReferralReward extends Model
{
    protected $fillable = ['referrer_id', 'friend_id', 'amount', 'status', 'approved_at'];

    protected $casts = ['amount' => 'float', 'approved_at' => 'datetime'];

    public function referrer()
    {
        return $this->belongsTo(Student::class, 'referrer_id');
    }

    public function friend()
    {
        return $this->belongsTo(Student::class, 'friend_id');
    }
}
