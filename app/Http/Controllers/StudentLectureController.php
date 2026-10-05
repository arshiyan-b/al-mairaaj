<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseVideo;
use App\Models\CourseVideoQuestion;
use App\Models\LectureWatchSession;
use App\Models\Student;
use App\Services\LectureBillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudentLectureController extends Controller
{
    public function __construct(
        protected LectureBillingService $billing,
    ) {}

    public function courses()
    {
        $this->student();

        $courses = Course::with(['grade.board', 'curriculumSubject', 'teacher'])
            ->where('status', 'published')
            ->withCount(['videos' => fn ($q) => $q->where('status', 'published')])
            ->withSum(['videos' => fn ($q) => $q->where('status', 'published')], 'duration_seconds')
            ->latest()
            ->get()
            ->map(fn (Course $course) => $this->courseSummary($course));

        return response()->json(['courses' => $courses]);
    }

    public function course(Course $course)
    {
        $this->student();
        abort_unless($course->status === 'published', 404);

        $course->load(['grade.board', 'curriculumSubject', 'teacher'])
            ->loadCount(['videos' => fn ($q) => $q->where('status', 'published')])
            ->loadSum(['videos' => fn ($q) => $q->where('status', 'published')], 'duration_seconds');

        return response()->json([
            'course' => $this->courseSummary($course) + [
                'videos' => $this->publishedVideos($course)->map(fn ($v) => $this->videoSummary($v))->values(),
            ],
        ]);
    }

    public function lecture(CourseVideo $video)
    {
        $student = $this->student();
        $this->ensureWatchable($video);

        $course = $video->course->load(['grade.board', 'curriculumSubject', 'teacher']);
        $wallet = $this->billing->walletFor($student);

        return response()->json([
            'video' => $this->videoSummary($video) + [
                'description' => $video->description,
                'provider' => $video->video_provider,
                'src' => $this->playbackSrc($video),
                // Correct answers stay on the server - see answer().
                'questions' => $video->questions->map(fn (CourseVideoQuestion $q) => [
                    'id' => $q->id,
                    'trigger_at_seconds' => $q->trigger_at_seconds,
                    'question_type' => $q->question_type,
                    'question_text' => $q->question_text,
                    'options' => $q->options,
                ])->values(),
            ],
            'course' => $this->courseSummary($course),
            'playlist' => $this->publishedVideos($course)->map(fn ($v) => $this->videoSummary($v))->values(),
            'billing' => $this->billingInfo($course->per_minute_cost, $wallet->balance),
        ]);
    }

    public function start(CourseVideo $video)
    {
        $student = $this->student();
        $this->ensureWatchable($video);

        $session = $this->billing->start($student, $video);

        return response()->json($this->sessionState($session, $student));
    }

    public function tick(LectureWatchSession $session)
    {
        $student = $this->student();
        abort_unless((int) $session->student_id === (int) $student->id, 403);

        $session = $this->billing->chargeNextBlock($session);

        return response()->json($this->sessionState($session, $student));
    }

    public function end(LectureWatchSession $session)
    {
        $student = $this->student();
        abort_unless((int) $session->student_id === (int) $student->id, 403);

        $this->billing->end($session);

        return response()->json(['success' => true]);
    }

    public function answer(Request $request, CourseVideoQuestion $question)
    {
        $this->student();
        $this->ensureWatchable($question->video);

        $validated = $request->validate(['option' => 'required|in:a,b,c,d']);

        return response()->json([
            'correct' => $validated['option'] === $question->correct_option,
            'correct_option' => $question->correct_option,
            'explanation' => $question->explanation,
        ]);
    }

    private function student(): Student
    {
        $student = auth()->user()->student;

        abort_unless($student, 403);

        return $student;
    }

    private function ensureWatchable(CourseVideo $video): void
    {
        $video->loadMissing('course');

        abort_unless(
            $video->status === 'published' && $video->course?->status === 'published',
            404
        );
    }

    private function publishedVideos(Course $course)
    {
        return $course->videos()->where('status', 'published')->withCount('questions')->get();
    }

    private function playbackSrc(CourseVideo $video): ?string
    {
        $id = $video->video_id;

        return match ($video->video_provider) {
            'local', 'upload' => $video->stream_url,
            'youtube' => Str::startsWith($id, 'http') ? $id : "https://www.youtube.com/watch?v={$id}",
            'vimeo' => Str::startsWith($id, 'http') ? $id : "https://vimeo.com/{$id}",
            default => null,
        };
    }

    private function billingInfo($perMinuteCost, $balance): array
    {
        return [
            'per_minute_cost' => (float) $perMinuteCost,
            'block_seconds' => LectureBillingService::BLOCK_SECONDS,
            'block_cost' => round((float) $perMinuteCost / 2, 2),
            'balance' => (float) $balance,
        ];
    }

    private function sessionState(LectureWatchSession $session, Student $student): array
    {
        return [
            'session_token' => $session->token,
            'blocks_charged' => $session->blocks_charged,
            'amount_charged' => (float) $session->amount_charged,
            'balance' => (float) $this->billing->walletFor($student)->fresh()->balance,
        ];
    }

    private function courseSummary(Course $course): array
    {
        return [
            'id' => $course->id,
            'title' => $course->title,
            'paper' => $course->paper,
            'description' => $course->description,
            'thumbnail_url' => $course->thumbnail ? Storage::disk('public')->url($course->thumbnail) : null,
            'subject' => $course->curriculumSubject?->name,
            'subject_full' => $course->curriculumSubject?->complete_name,
            'grade' => $course->grade->name ?? null,
            'board' => $course->grade->board->name ?? null,
            'teacher' => $course->teacher?->name,
            'per_minute_cost' => (float) $course->per_minute_cost,
            'videos_count' => $course->videos_count ?? null,
            'total_seconds' => (int) ($course->videos_sum_duration_seconds ?? 0),
        ];
    }

    private function videoSummary(CourseVideo $video): array
    {
        return [
            'id' => $video->id,
            'title' => $video->title,
            'duration_seconds' => $video->duration_seconds,
            'sort_order' => $video->sort_order,
            'questions_count' => $video->questions_count ?? $video->questions()->count(),
        ];
    }
}
