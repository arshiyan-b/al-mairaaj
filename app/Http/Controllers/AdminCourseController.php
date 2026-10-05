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

class AdminCourseController extends Controller
{
    public function __construct(
        protected RecordedCourseService $recordedCourseService,
    ) {}

    public function index()
    {
        $courses = Course::with(['grade.board', 'curriculumSubject', 'subject', 'teacher', 'creator.role'])
            ->withCount('videos')
            ->latest()
            ->get();

        $curriculumSubjects = $this->curriculumSubjectOptions();
        $teachers = Teacher::orderBy('name')->get();

        return view('admin.courses.index', compact('courses', 'curriculumSubjects', 'teachers'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateCourse($request);

        if ($request->hasFile('thumbnail')) {
            $validated['thumbnail'] = $request->file('thumbnail')->store('course_thumbnails', 'public');
        }

        $validated['created_by'] = auth()->id();

        Course::create($validated);

        return redirect()
            ->route('admin.courses.index')
            ->with('success', 'Course created successfully.');
    }

    public function update(Request $request, Course $course)
    {
        $validated = $this->validateCourse($request);

        if ($request->hasFile('thumbnail')) {
            if ($course->thumbnail) {
                Storage::disk('public')->delete($course->thumbnail);
            }
            $validated['thumbnail'] = $request->file('thumbnail')->store('course_thumbnails', 'public');
        }

        $course->update($validated);

        return redirect()
            ->route('admin.courses.index')
            ->with('success', 'Course updated successfully.');
    }

    public function destroy(Course $course)
    {
        $this->recordedCourseService->deleteCourseFiles($course);

        // course_videos and course_video_questions cascade-delete at the
        // database level.
        $course->delete();

        return redirect()
            ->route('admin.courses.index')
            ->with('success', 'Course deleted successfully.');
    }

    public function show(Course $course)
    {
        $course->load(['grade.board', 'curriculumSubject', 'subject', 'teacher', 'videos' => fn ($q) => $q->withCount('questions')]);

        return view('admin.courses.show', compact('course'));
    }

    /**
     * Sync which teachers may create recorded courses from the teacher portal.
     */
    public function updateCourseCreators(Request $request)
    {
        $validated = $request->validate([
            'teacher_ids' => 'nullable|array',
            'teacher_ids.*' => 'integer|exists:teachers,id',
        ]);

        $allowedIds = $validated['teacher_ids'] ?? [];

        Teacher::whereIn('id', $allowedIds)->update(['can_create_courses' => true]);
        Teacher::whereNotIn('id', $allowedIds)->update(['can_create_courses' => false]);

        return redirect()
            ->route('admin.courses.index')
            ->with('success', 'Course creation rights updated.');
    }

    public function updateTeacherCoursePermission(Request $request, Teacher $teacher)
    {
        $teacher->update(['can_create_courses' => $request->boolean('can_create_courses')]);

        return back()->with('success', $teacher->can_create_courses
            ? "{$teacher->name} can now create recorded courses."
            : "{$teacher->name} can no longer create recorded courses.");
    }

    public function storeVideo(Request $request, Course $course)
    {
        $this->recordedCourseService->storeVideo($request, $course);

        return redirect()
            ->route('admin.courses.show', $course)
            ->with('success', 'Video added successfully.');
    }

    public function updateVideo(Request $request, CourseVideo $video)
    {
        $this->recordedCourseService->updateVideo($request, $video);

        return redirect()
            ->route('admin.courses.show', $video->course_id)
            ->with('success', 'Video updated successfully.');
    }

    public function destroyVideo(CourseVideo $video)
    {
        $courseId = $video->course_id;

        $this->recordedCourseService->deleteVideo($video);

        return redirect()
            ->route('admin.courses.show', $courseId)
            ->with('success', 'Video deleted successfully.');
    }

    public function showVideo(CourseVideo $video)
    {
        $video->load(['course', 'questions']);

        return view('admin.courses.videos.show', compact('video'));
    }

    public function storeQuestion(Request $request, CourseVideo $video)
    {
        $validated = $this->recordedCourseService->validateQuestion($request);

        $video->questions()->create($validated);

        return redirect()
            ->route('admin.courses.videos.show', $video)
            ->with('success', 'Question added successfully.');
    }

    public function updateQuestion(Request $request, CourseVideoQuestion $question)
    {
        $validated = $this->recordedCourseService->validateQuestion($request);

        $question->update($validated);

        return redirect()
            ->route('admin.courses.videos.show', $question->course_video_id)
            ->with('success', 'Question updated successfully.');
    }

    public function destroyQuestion(CourseVideoQuestion $question)
    {
        $videoId = $question->course_video_id;

        $question->delete();

        return redirect()
            ->route('admin.courses.videos.show', $videoId)
            ->with('success', 'Question deleted successfully.');
    }

    private function validateCourse(Request $request): array
    {
        $validated = $request->validate([
            'curriculum_subject_id' => 'required|integer|exists:curriculum_subjects,id',
            'teacher_id' => 'nullable|integer|exists:teachers,id',
            'title' => 'required|string|max:255',
            'paper' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'thumbnail' => 'nullable|image|max:2048',
            'per_minute_cost' => 'required|numeric|min:0',
            'teacher_pay_per_minute' => 'required|numeric|min:0',
            'status' => 'required|in:draft,published,archived',
        ]);

        // The curriculum subject already belongs to a grade - keep grade_id in
        // step so board/grade listings keep working.
        $validated['grade_id'] = CurriculumSubject::findOrFail($validated['curriculum_subject_id'])->grade_id;

        return $validated;
    }

    private function curriculumSubjectOptions()
    {
        return CurriculumSubject::with('grade.board')
            ->get()
            ->sortBy(fn ($s) => ($s->grade->board->name ?? '') . '|' . ($s->grade->name ?? '') . '|' . $s->name)
            ->groupBy(fn ($s) => ($s->grade->board->name ?? 'Other') . ' - ' . ($s->grade->name ?? ''));
    }
}
