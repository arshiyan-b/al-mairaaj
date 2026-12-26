<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row, created by the migration and edited from the admin panel. */
class ReferralSetting extends Model
{
    protected $fillable = ['reward_amount', 'max_rewards'];

    protected $casts = [
        'reward_amount' => 'float',
        'max_rewards' => 'integer',
        'started_at' => 'datetime',
    ];

    public static function current(): self
    {
        return self::query()->firstOrFail();
    }
}
