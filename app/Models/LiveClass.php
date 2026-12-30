<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LiveClass extends Model
{
    use HasFactory;

    protected $table = 'live_classes';

    protected $fillable = [
        'title',
        'description',
        'meeting_provider',
        'meeting_link',
        'meeting_detail_id',
        'meeting_password',
        'class_date',
        'start_time',
        'end_time',
        'duration',
        'status',
        'price',
        'is_free',
    ];

    protected $hidden = [
        'uuid',
        'meeting_provider',
        'meeting_link',
        'meeting_id',
        'meeting_password',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'class_date' => 'date:Y-m-d',
        'start_time' => 'datetime:H:i:s',
        'end_time' => 'datetime:H:i:s',
        'price' => 'decimal:2',
        'is_enrolled' => 'boolean',
        'is_free' => 'boolean',
    ];

    protected $appends = [
        'formatted_class_date',
        'teacher',
        'board',
        'grade',
        'curriculum_subject',
        'curriculum_subjects',
    ];

    protected static function booted(): void
    {
        // One by one, so their files are deleted too.
        static::deleting(fn (self $class) => $class->materials()->get()->each->delete());
    }

    /** What a student pays for this class on its own. */
    public function cost(): float
    {
        return $this->is_free ? 0 : (float) $this->price;
    }
    // A live class has no batch_id of its own - the batch_live_class pivot
    // links it to every batch (at most two) it belongs to.
    public function batches()
    {
        return $this->belongsToMany(Batch::class, 'batch_live_class')
            ->withTimestamps()
            ->orderBy('batch_live_class.id');
    }
    public function isTaughtBy($teacher): bool
    {
        return $teacher && $this->batches()->where('teacher_id', $teacher->id)->exists();
    }
    public function scopeForBatches($query, $batchIds)
    {
        return $query->whereHas('batches', fn ($q) => $q->whereIn('batches.id', (array) $batchIds));
    }
    public function meetingDetail()
    {
        return $this->belongsTo(MeetingDetail::class, 'meeting_detail_id');
    }
    public function enrollments()
    {
        return $this->hasMany(LiveClassEnrollment::class);
    }
    public function recordings()
    {
        return $this->hasMany(ClassRecording::class);
    }
    public function materials()
    {
        return $this->hasMany(BatchMaterial::class);
    }
    /** Canceled, or marked completed: students can no longer go in. */
    public function isClosed(): bool
    {
        return in_array($this->status, ['canceled', 'completed'], true);
    }
    /** Open until 10 minutes after the start; classTime.js shows students the same. */
    public function canEnroll(): bool
    {
        return ! $this->isClosed() && ! $this->hasEnded()
            && ! $this->startsAt()?->addMinutes(10)->isPast();
    }
    /** Over by the clock, or marked completed because it finished early. */
    public function hasEnded(): bool
    {
        if ($this->status === 'canceled') {
            return false;
        }
        if ($this->status === 'completed') {
            return true;
        }

        return (bool) $this->endsAt()?->isPast();
    }
    public function startsAt(): ?Carbon
    {
        return $this->momentAt($this->start_time);
    }
    public function endsAt(): ?Carbon
    {
        return $this->momentAt($this->end_time);
    }
    /** Dates and times are stored as typed, in the academy's time zone. */
    private function momentAt($time): ?Carbon
    {
        return $this->class_date && $time
            ? Carbon::parse($this->class_date->format('Y-m-d').' '.$time->format('H:i:s'), config('recordings.timezone'))
            : null;
    }
    /** Adds recordings_count: how many finished recordings the class has. */
    public function scopeWithRecordingsCount($query)
    {
        return $query->withCount(['recordings' => fn ($q) => $q->ready()]);
    }
    /** Adds materials_count: how many videos and documents were shared for this class. */
    public function scopeWithMaterialsCount($query)
    {
        return $query->withCount(['materials' => fn ($q) => $q->ready()]);
    }
    public function toArray()
    {
        $array = parent::toArray();

        if ($this->is_enrolled ?? false) {
            $detail = $this->meetingDetail;

            $array['meeting_provider'] = $this->meeting_provider;
            $array['meeting_link'] = $detail->link ?? null;
            $array['meeting_id'] = $detail->meeting_id ?? null;
            $array['meeting_password'] = $detail->password ?? null;
        }

        return $array;
    }
    public function getFormattedClassDateAttribute()
    {
        return $this->class_date
            ? Carbon::parse($this->class_date)->format('d M Y')
            : null;
    }
    // First batch the class was attached to. Every batch of a class shares
    // the same teacher, so teacher/board/grade/subject are read from it.
    public function getBatchAttribute()
    {
        return $this->batches->first();
    }
    public function getTeacherAttribute()
    {
        return $this->batch?->teacher;
    }
    public function getBoardAttribute()
    {
        return $this->batch?->grade?->board;
    }
    public function getGradeAttribute()
    {
        return $this->batch?->curriculumSubject?->grade;
    }
    // A class is for everyone in its batches, so it covers all their classes.
    public function getCurriculumSubjectsAttribute()
    {
        return $this->batches->flatMap->curriculumSubjects->unique('id')->values();
    }
    public function getCurriculumSubjectAttribute()
    {
        return $this->batch?->curriculumSubject;
    }
}