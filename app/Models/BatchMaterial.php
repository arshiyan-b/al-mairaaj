<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A video or document a batch's teacher or an admin shares with its students. */
class BatchMaterial extends Model
{
    use StoredPrivately;

    protected $fillable = [
        'batch_id',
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

    /** "pdf", as the file was named by the person who uploaded it. */
    public function getExtensionAttribute(): string
    {
        return strtolower(pathinfo($this->original_filename, PATHINFO_EXTENSION));
    }
}
