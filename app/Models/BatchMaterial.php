<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A video or document a teacher or an admin shares with the students of a batch, or of one live class. */
class BatchMaterial extends Model
{
    use StoredPrivately;

    protected $fillable = [
        'batch_id',
        'live_class_id',
        'uploaded_by',
        'type',
        'title',
        'original_filename',
        'path',
        'mime_type',
        'file_size',
        'status',
    ];

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public function liveClass()
    {
        return $this->belongsTo(LiveClass::class);
    }

    /** What it was shared with. */
    public function owner(): Batch|LiveClass
    {
        return $this->liveClass ?? $this->batch;
    }

    /** "pdf", as the file was named by the person who uploaded it. */
    public function getExtensionAttribute(): string
    {
        return strtolower(pathinfo($this->original_filename, PATHINFO_EXTENSION));
    }
}
