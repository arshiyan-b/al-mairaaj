<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ClassRecording extends Model
{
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

    protected static function booted(): void
    {
        static::deleted(fn (self $recording) => self::disk()->delete($recording->path));
    }

    /** storage/app/private - only reachable through the checked stream route. */
    public static function disk()
    {
        return Storage::disk('private');
    }

    public function scopeReady($query)
    {
        return $query->where('status', 'ready');
    }

    public function liveClass()
    {
        return $this->belongsTo(LiveClass::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
