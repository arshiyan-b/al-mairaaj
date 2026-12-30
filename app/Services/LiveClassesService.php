<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\LiveClass;
use App\Models\MeetingDetail;
use App\Models\Student;

use App\Services\Meetings\JitsiMeetingService;
use App\Services\Meetings\ZoomMeetingService;
use App\Services\Meetings\GoogleMeetService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LiveClassesService
{
    public function __construct(
        private JitsiMeetingService $jitsiMeetingService,
        private ZoomMeetingService $zoomMeetingService,
        private GoogleMeetService $googleMeetService,
    ) {}
    public function getLiveClass($id)
    {
        return LiveClass::findOrFail($id);
    }
    public function getLiveClassTitle($id)
    {
        return LiveClass::findOrFail($id)->title;
    }
    public function hasActiveTeacher($id): bool
    {
        return LiveClass::findOrFail($id)->batches()->whereHas('teacher', fn ($q) => $q->active())->exists();
    }
    /** The batches a student is in, newest first. */
    public function studentBatches(Student $student)
    {
        return Batch::whereHas('enrollments', fn ($q) => $q->where('student_id', $student->id))
            ->with(['teacher:id,name,is_active', 'curriculumSubjects'])
            ->withCount('liveClasses')
            ->orderByDesc('start_date')
            ->get();
    }
    /** The classes a student has enrolled in, in date order. */
    public function studentClasses(Student $student)
    {
        return LiveClass::whereHas('enrollments', fn ($q) => $q->where('student_id', $student->id)->where('status', 'enrolled'))
            ->with(['batches:batches.id,title,teacher_id', 'batches.teacher:id,name,is_active'])
            ->withRecordingsCount()
            ->withMaterialsCount()
            ->orderBy('class_date')
            ->orderBy('start_time')
            ->get();
    }
    /** The next classes a student can still go to. */
    public function studentUpcomingClasses(Student $student, int $limit)
    {
        return $this->studentClasses($student)
            ->reject(fn ($class) => $class->isClosed() || $class->hasEnded())
            ->take($limit)
            ->values();
    }
    /**
     * What a student's screen shows for a class. Built by hand because
     * LiveClass::toArray() runs several queries for every class.
     */
    public function forStudent(LiveClass $class): array
    {
        return [
            'id' => $class->id,
            'title' => $class->title,
            'description' => $class->description,
            'status' => $class->status,
            'starts_at' => $class->startsAt()?->toIso8601String(),
            'ends_at' => $class->endsAt()?->toIso8601String(),
            'recordings_count' => (int) $class->recordings_count,
            'materials_count' => (int) $class->materials_count,
        ];
    }
    public function getAuthenticatedStudentLiveClassesByBatchId($batchId)
    {
        return LiveClass::forBatches($batchId)
            ->withRecordingsCount()
            ->withMaterialsCount()
            ->withExists([
                'enrollments as is_enrolled' => function ($query) {
                    $query->where('student_id', auth()->user()->student->id)
                        ->where('status', 'enrolled');
                }
            ])
            ->orderBy('class_date')
            ->orderBy('start_time')
            ->get();
    }
    public function getLiveClassesByBatchId($batchId)
    {
        return LiveClass::forBatches($batchId)
            ->withRecordingsCount()
            ->withMaterialsCount()
            ->orderBy('class_date')
            ->orderBy('start_time')
            ->get();
    }
    public function getUpcomingLiveClassesByBatchIds($batchIds)
    {
        return LiveClass::with(['batches.curriculumSubjects', 'meetingDetail'])
            ->forBatches($batchIds)
            ->whereDate('class_date', '>=', now()->toDateString())
            ->orderBy('class_date')
            ->orderBy('start_time')
            ->get();
    }
    public function checkAuthenticatedStudentWalletBalanceForLiveClass($id)
    {
        $liveClass = LiveClass::findOrFail($id);
        return $liveClass->cost() <= (auth()->user()->student->wallet?->balance ?? 0);
    }
    public function update(LiveClass $liveClass, array $data)
    {
        $liveClass->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'class_date' => $data['class_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'duration' => $data['duration'] ?? null,
            'status' => $data['status'],
            'price' => $data['price'],
        ]);

        return $liveClass;
    }

    public function connectBatch(LiveClass $liveClass, $batchId)
    {
        $liveClass->batches()->syncWithoutDetaching([$batchId]);

        // A class made for a whole-batch batch has no price of its own; without one it would be given away here.
        $batch = Batch::findOrFail($batchId);
        if (! $liveClass->is_free && (float) $liveClass->price <= 0 && ! $batch->coversClasses() && $batch->price > 0) {
            $liveClass->update(['price' => $batch->price]);
        }

        return $liveClass;
    }

    public function create(array $data)
    {
        return DB::transaction(function () use ($data) {

            $liveClass = LiveClass::create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'meeting_provider' => $data['meeting_provider'],
                'class_date' => $data['class_date'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'duration' => $data['duration'] ?? null,
                'status' => $data['status'],
                'price' => $data['price'],
                'is_free' => $data['is_free'] ?? false,
            ]);

            // The batch side holds the link: attach this batch plus the optional shared batch.
            $liveClass->batches()->sync(
                array_values(array_unique(array_filter([
                    $data['batch_id'],
                    $data['shared_batch_id'] ?? null,
                ])))
            );

            $meetingDetail = match ($data['meeting_provider']) {

                'jitsi' => $this->jitsiMeetingService->create($liveClass),
                'zoom' => $this->zoomMeetingService->create($liveClass, $data),
                'google_meet' => $this->googleMeetService->create($liveClass),
                default => null,
            };

            if ($meetingDetail) {
                $liveClass->update([
                    'meeting_detail_id' => $meetingDetail->id,
                ]);
            }

            return $liveClass;
        });
    }
}