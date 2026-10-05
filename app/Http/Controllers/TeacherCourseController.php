<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseVideo;
use App\Models\CourseVideoQuestion;
use App\Models\CurriculumSubject;
use App\Models\Teacher;
use App\Services\RecordedCourseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Recorded courses from the teacher portal. Every teacher can see the
 * courses assigned to them; only teachers the admin has granted
 * can_create_courses may create courses or upload lectures and questions.
 * Pricing, pay rate and publishing stay with the admin.
 */
class TeacherCourseController extends Controller
{
    public function __construct(
        protected RecordedCourseService $recordedCourseService,
    ) {}

    public function index()
    {
        $teacher = $this->teacher();

        $courses = $teacher->courses()
            ->with(['grade.board', 'curriculumSubject'])
            ->withCount('videos')
            ->latest()
            ->get()
            ->map(fn (Course $course) => $this->courseSummary($course));

        $subjects = CurriculumSubject::with('grade.board')
            ->whereIn('id', $teacher->allowedCurriculumSubjectIds())
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->complete_name,
                'grade' => $s->grade->name ?? null,
                'board' => $s->grade->board->name ?? null,
            ])
            ->sortBy(fn ($s) => $s['board'] . '|' . $s['grade'] . '|' . $s['name'])
            ->values();

        return response()->json([
            'can_create_courses' => $teacher->can_create_courses,
            'courses' => $courses,
            'subjects' => $subjects,
        ]);
    }

    public function store(Request $request)
    {
        $teacher = $this->teacher();
        abort_unless($teacher->can_create_courses, 403, 'You do not have permission to create courses.');

        $validated = $request->validate([
            'curriculum_subject_id' => ['required', 'integer', Rule::in($teacher->allowedCurriculumSubjectIds())],
            'title' => 'required|string|max:255',
            'paper' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'thumbnail' => 'nullable|image|max:2048',
        ], [
            'curriculum_subject_id.in' => 'You can only create courses for subjects assigned to you.',
        ]);

        if ($request->hasFile('thumbnail')) {
            $validated['thumbnail'] = $request->file('thumbnail')->store('course_thumbnails', 'public');
        }

        // Teacher-created courses start as drafts with no price or pay rate -
        // the admin reviews, sets both and publishes.
        $course = Course::create($validated + [
            'grade_id' => CurriculumSubject::findOrFail($validated['curriculum_subject_id'])->grade_id,
            'teacher_id' => $teacher->id,
            'per_minute_cost' => 0,
            'teacher_pay_per_minute' => 0,
            'status' => 'draft',
            'created_by' => auth()->id(),
        ]);

        return response()->json([
            'message' => 'Course created. The admin will review and publish it.',
            'course' => $this->courseSummary($course->load(['grade.board', 'curriculumSubject'])),
        ], 201);
    }

    public function show(Course $course)
    {
        $teacher = $this->teacher();
        $this->authorizeCourse($teacher, $course);

        $course->load(['grade.board', 'curriculumSubject', 'videos.questions']);

        return response()->json([
            'can_manage' => $teacher->can_create_courses,
            'providers' => CourseVideo::PROVIDERS,
            'max_upload_mb' => intdiv(RecordedCourseService::MAX_UPLOAD_KB, 1024),
            'course' => $this->courseSummary($course) + [
                'videos' => $course->videos->map(fn (CourseVideo $video) => $this->videoData($video)),
            ],
        ]);
    }

    public function storeVideo(Request $request, Course $course)
    {
        $this->authorizeManage($course);

        $video = $this->recordedCourseService->storeVideo($request, $course);

        return response()->json([
            'message' => 'Lecture uploaded.',
            'video' => $this->videoData($video->load('questions')),
        ], 201);
    }

    public function destroyVideo(CourseVideo $video)
    {
        $this->authorizeManage($video->course);

        $this->recordedCourseService->deleteVideo($video);

        return response()->json(['message' => 'Lecture deleted.']);
    }

    public function storeQuestion(Request $request, CourseVideo $video)
    {
        $this->authorizeManage($video->course);

        $question = $video->questions()->create(
            $this->recordedCourseService->validateQuestion($request)
        );

        return response()->json([
            'message' => 'Question added.',
            'question' => $question,
        ], 201);
    }

    public function destroyQuestion(CourseVideoQuestion $question)
    {
        $this->authorizeManage($question->video->course);

        $question->delete();

        return response()->json(['message' => 'Question deleted.']);
    }

    private function teacher(): Teacher
    {
        $teacher = auth()->user()->teacher;

        abort_unless($teacher, 403);

        return $teacher;
    }

    private function authorizeCourse(Teacher $teacher, Course $course): void
    {
        abort_unless((int) $course->teacher_id === (int) $teacher->id, 403, 'This course is not assigned to you.');
    }

    private function authorizeManage(Course $course): void
    {
        $teacher = $this->teacher();

        $this->authorizeCourse($teacher, $course);
        abort_unless($teacher->can_create_courses, 403, 'You do not have permission to manage course content.');
    }

    private function courseSummary(Course $course): array
    {
        return [
            'id' => $course->id,
            'title' => $course->title,
            'paper' => $course->paper,
            'description' => $course->description,
            'status' => $course->status,
            'thumbnail_url' => $course->thumbnail ? Storage::disk('public')->url($course->thumbnail) : null,
            'curriculum_subject' => $course->curriculumSubject?->complete_name,
            'grade' => $course->grade->name ?? null,
            'board' => $course->grade->board->name ?? null,
            'teacher_pay_per_minute' => $course->teacher_pay_per_minute,
            'videos_count' => $course->videos_count ?? $course->videos()->count(),
        ];
    }

    private function videoData(CourseVideo $video): array
    {
        return [
            'id' => $video->id,
            'title' => $video->title,
            'description' => $video->description,
            'video_provider' => $video->video_provider,
            'provider_label' => $video->provider_label,
            'video_id' => $video->isStoredFile() ? null : $video->video_id,
            'stream_url' => $video->stream_url,
            'original_filename' => $video->original_filename,
            'file_size' => $video->file_size,
            'duration_seconds' => $video->duration_seconds,
            'sort_order' => $video->sort_order,
            'status' => $video->status,
            'questions' => $video->questions,
        ];
    }
}
