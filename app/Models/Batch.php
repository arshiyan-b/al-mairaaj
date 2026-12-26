<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class Batch extends Model
{
    use HasFactory;

    protected $table = 'batches';

    protected $fillable = [
        'teacher_id',
        'grade_id',
        'curriculum_subject_id',
        'title',
        'description',
        'price',
        'charge_per',
        'start_date',
        'end_date',
        'total_classes',
        'status',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    protected $appends = [
        'formatted_start_date',
        'formatted_end_date',
        'duration',
        'date_range',
    ];

    protected static function booted(): void
    {
        // One by one, so their files are deleted too.
        static::deleting(fn (self $batch) => $batch->materials()->get()->each->delete());
    }

    /** Paid for once on joining, instead of class by class. */
    public function coversClasses(): bool
    {
        return $this->charge_per === 'batch';
    }
    /** What a class in these batches costs: the price of the one that charges by class. */
    public static function classPrice(iterable $batches)
    {
        $perClass = collect($batches)->filter()->first(fn ($batch) => ! $batch->coversClasses());

        return $perClass ? $perClass->price : 0;
    }
    public function teacher()
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }
    public function grade()
    {
        return $this->belongsTo(Grade::class);
    }
    public function curriculumSubject()
    {
        return $this->belongsTo(CurriculumSubject::class, 'curriculum_subject_id');
    }
    // Every class this batch is taught to, the main one included.
    public function curriculumSubjects()
    {
        return $this->belongsToMany(CurriculumSubject::class, 'batch_curriculum_subject')
            ->withTimestamps()
            ->with('grade.board')
            ->orderBy('batch_curriculum_subject.id');
    }
    public function scopeForGrade($query, $gradeId)
    {
        return $query->whereHas('curriculumSubjects', fn ($q) => $q->where('curriculum_subjects.grade_id', $gradeId));
    }
    /**
     * Create a batch for the given classes. $gradeId decides which of them is
     * the main one; it returns null if none belongs to that grade.
     */
    public static function createForClasses(array $data, array $subjectIds, $gradeId): ?self
    {
        $main = CurriculumSubject::whereIn('id', $subjectIds)->where('grade_id', $gradeId)->first();

        if (! $main) {
            return null;
        }

        return DB::transaction(function () use ($data, $subjectIds, $main) {
            $batch = self::create([
                ...$data,
                'grade_id' => $main->grade_id,
                'curriculum_subject_id' => $main->id,
            ]);
            $batch->setClasses($subjectIds);

            return $batch;
        });
    }
    /**
     * Save which classes the batch is for. The main class (grade_id and
     * curriculum_subject_id) is kept if it is still one of them.
     */
    public function setClasses(array $subjectIds): void
    {
        $this->curriculumSubjects()->sync($subjectIds);
        $subjects = $this->load('curriculumSubjects')->curriculumSubjects;
        $main = $subjects->firstWhere('id', $this->curriculum_subject_id) ?? $subjects->first();

        $this->update(['curriculum_subject_id' => $main->id, 'grade_id' => $main->grade_id]);
    }
    public function liveClasses()
    {
        return $this->belongsToMany(LiveClass::class, 'batch_live_class')->withTimestamps();
    }
    public function materials()
    {
        return $this->hasMany(BatchMaterial::class);
    }
    public function enrollments()
    {
        return $this->hasMany(BatchEnrollment::class, 'batch_id');
    }
    public function students()
    {
        return $this->belongsToMany(Student::class, 'enrollments', 'batch_id', 'student_id');
    }
        public function getFormattedStartDateAttribute()
    {
        return $this->start_date
            ? Carbon::parse($this->start_date)->format('d M Y')
            : null;
    }
    public function getFormattedEndDateAttribute()
    {
        return $this->end_date
            ? Carbon::parse($this->end_date)->format('d M Y')
            : null;
    }
    public function getDateRangeAttribute()
    {
        if (!$this->start_date || !$this->end_date) {
            return null;
        }
        return Carbon::parse($this->start_date)->format('d M Y') . ' - ' . Carbon::parse($this->end_date)->format('d M Y');
    }
    public function getDurationAttribute()
    {
        if (!$this->start_date || !$this->end_date) {
            return null;
        }

        return Carbon::parse($this->start_date)
            ->diffInDays(Carbon::parse($this->end_date)) . ' days';
    }
}