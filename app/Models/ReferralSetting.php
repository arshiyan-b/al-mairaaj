<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row, created by the migration and edited from the admin panel. */
class ReferralSetting extends Model
{
    protected $fillable = ['reward_amount', 'max_rewards', 'include_past'];

    protected $casts = [
        'reward_amount' => 'float',
        'max_rewards' => 'integer',
        'include_past' => 'boolean',
        'started_at' => 'datetime',
    ];

    public static function current(): self
    {
        return self::query()->firstOrFail();
    }
}
