<?php

namespace App\Http\Controllers;

use App\Models\LiveClass;
use App\Models\Teacher;
use App\Models\TeacherMeeting;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** What a teacher needs at a glance: their week, what is next, their batches and the recordings still to add. */
class TeacherHomeController extends Controller
{
    /** How far back a class without a recording is still brought up. */
    private const RECORDING_DAYS = 14;

    public function overview(Request $request)
    {
        $teacher = $this->teacher($request);
        $zone = config('recordings.timezone');
        $day = rescue(fn () => Carbon::createFromFormat('Y-m-d', (string) $request->query('week'), $zone), null, false) ?: now($zone);
        $start = $day->copy()->startOfWeek(Carbon::MONDAY);
        $end = $start->copy()->endOfWeek(Carbon::SUNDAY);

        $week = $this->classes($teacher)
            ->whereDate('class_date', '>=', $start->toDateString())
            ->whereDate('class_date', '<=', $end->toDateString())
            ->get()->map($this->classItem(...))
            ->concat($this->meetings($teacher)->whereBetween('starts_at', [$start->copy()->utc(), $end->copy()->utc()])->get()->map($this->meetingItem(...)))
            ->sortBy('starts_at')->values();

        return response()->json([
            'week' => ['start' => $start->toDateString(), 'items' => $week],
            'next' => $this->next($teacher),
            'missing_recordings' => $this->classes($teacher)
                ->where('status', '!=', 'canceled')
                ->whereDate('class_date', '>=', now($zone)->subDays(self::RECORDING_DAYS)->toDateString())
                ->whereDate('class_date', '<=', now($zone)->toDateString())
                ->whereDoesntHave('recordings', fn ($q) => $q->ready())
                ->orderByDesc('class_date')->get()
                ->filter->hasEnded()->map($this->classItem(...))->values(),
        ]);
    }

    public function batches(Request $request)
    {
        $batches = $this->teacher($request)->batches()
            ->with('curriculumSubjects')
            ->withCount(['liveClasses', 'enrollments', 'materials' => fn ($q) => $q->ready()])
            ->orderByDesc('start_date')->get();

        return response()->json(['batches' => $batches->map(fn ($batch) => [
            'id' => $batch->id,
            'title' => $batch->title,
            'for_classes' => $batch->curriculumSubjects->map->student_label,
            'date_range' => $batch->date_range,
            'ended' => $batch->end_date && Carbon::parse($batch->end_date, config('recordings.timezone'))->endOfDay()->isPast(),
            'classes_count' => $batch->live_classes_count,
            'total_classes' => $batch->total_classes,
            'students_count' => $batch->enrollments_count,
            'materials_count' => $batch->materials_count,
        ])]);
    }

    private function teacher(Request $request): Teacher
    {
        return $request->user()->teacher ?? abort(403);
    }

    private function classes(Teacher $teacher)
    {
        return LiveClass::whereHas('batches', fn ($q) => $q->where('teacher_id', $teacher->id))
            ->with('batches:batches.id,title')->withRecordingsCount()->withMaterialsCount();
    }

    private function meetings(Teacher $teacher)
    {
        return TeacherMeeting::whereHas('teachers', fn ($q) => $q->whereKey($teacher->id));
    }

    /** The class or meeting that is on now, or else the first one to come. */
    private function next(Teacher $teacher): ?array
    {
        $class = $this->classes($teacher)->where('status', 'scheduled')
            ->whereDate('class_date', '>=', now(config('recordings.timezone'))->toDateString())
            ->orderBy('class_date')->orderBy('start_time')->limit(20)->get()
            ->first(fn ($class) => ! $class->hasEnded());
        $meeting = $this->meetings($teacher)->where('status', 'scheduled')->where('ends_at', '>', now())->orderBy('starts_at')->first();

        return collect([$class ? $this->classItem($class) : null, $meeting ? $this->meetingItem($meeting) : null])
            ->filter()->sortBy('starts_at')->first();
    }

    private function classItem(LiveClass $class): array
    {
        return [
            'kind' => 'class',
            'id' => $class->id,
            'title' => $class->title,
            'batch' => $class->batches->pluck('title')->join(', '),
            'status' => $class->status,
            'starts_at' => $class->startsAt()?->utc()->toIso8601String(),
            'ends_at' => $class->endsAt()?->utc()->toIso8601String(),
            'recordings_count' => (int) $class->recordings_count,
            'materials_count' => (int) $class->materials_count,
        ];
    }

    private function meetingItem(TeacherMeeting $meeting): array
    {
        return [
            'kind' => 'meeting',
            'id' => $meeting->id,
            'title' => $meeting->title,
            'batch' => null,
            'status' => $meeting->status,
            'starts_at' => $meeting->starts_at->toIso8601String(),
            'ends_at' => $meeting->ends_at->toIso8601String(),
        ];
    }
}
