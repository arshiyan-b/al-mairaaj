<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClassRecording extends Model
{
    use StoredPrivately;

    protected $fillable = [
        'live_class_id',
        'uploaded_by',
        'title',
        'original_filename',
        'path',
        'mime_type',
        'file_size',
        'status',
    ];

    public function liveClass()
    {
        return $this->belongsTo(LiveClass::class);
    }
}
