<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Board extends Model
{
    use HasFactory;
    protected $fillable = [
        'name',
        'full_name',
        'slug',
    ];

    protected $appends = ['label'];

    /** e.g. "BIEK (Board of Intermediate Education Karachi)" */
    public function getLabelAttribute()
    {
        return $this->full_name ? "{$this->name} ({$this->full_name})" : $this->name;
    }

    public function grades()
    {
        return $this->hasMany(Grade::class);
    }
}