<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Storage;

class CourseVideo extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'title',
        'description',
        'video_provider',
        'video_id',
        'original_filename',
        'file_size',
        'duration_seconds',
        'sort_order',
        'status',
    ];

    /**
     * Where the lecture lives. "local" files sit on the private disk and are
     * only reachable through the auth-checked stream route; "upload" is the
     * legacy public-disk option kept so older videos still play.
     */
    public const PROVIDERS = [
        'local' => 'Local Server (private storage)',
        'vimeo' => 'Vimeo',
        'youtube' => 'YouTube',
    ];

    public const LEGACY_PROVIDERS = [
        'upload' => 'Public Upload (legacy)',
    ];

    public function isStoredFile(): bool
    {
        return in_array($this->video_provider, ['local', 'upload'], true);
    }

    public function getStreamUrlAttribute(): ?string
    {
        return match ($this->video_provider) {
            'local' => route('recorded_lectures.stream', $this->id),
            'upload' => Storage::disk('public')->url($this->video_id),
            default => null,
        };
    }

    public function getProviderLabelAttribute(): string
    {
        return (self::PROVIDERS + self::LEGACY_PROVIDERS)[$this->video_provider] ?? ucfirst($this->video_provider);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function questions()
    {
        return $this->hasMany(CourseVideoQuestion::class)->orderBy('trigger_at_seconds');
    }
}