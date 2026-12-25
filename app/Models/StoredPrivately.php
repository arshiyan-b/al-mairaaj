<?php

namespace App\Models;

use Illuminate\Support\Facades\Storage;

/** A row with a file in storage/app/private, only reachable through a checked route. */
trait StoredPrivately
{
    protected static function bootStoredPrivately(): void
    {
        static::deleted(fn (self $upload) => self::disk()->delete($upload->path));
    }

    public static function disk()
    {
        return Storage::disk('private');
    }

    public function scopeReady($query)
    {
        return $query->where('status', 'ready');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
