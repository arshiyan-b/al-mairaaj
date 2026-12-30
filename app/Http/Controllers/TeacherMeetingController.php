<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveTeacherMeetingRequest;
use App\Http\Requests\StartTeacherMeetingRequest;
use App\Models\Teacher;
use App\Models\TeacherMeeting;
use App\Models\TeacherMeetingRecording;
use App\Services\JitsiTokenService;
use App\Services\TeacherMeetingService;
use Illuminate\Http\Request;

/** Meetings between the academy and its teachers: admins call and host them, teachers join from their portal. */
class TeacherMeetingController extends Controller
{
    public function __construct(private TeacherMeetingService $meetings) {}

    // ---- Admin

    public function index()
    {
        $all = TeacherMeeting::with('teachers')->withCount('recordings')->orderByDesc('starts_at')->get();

        return view('admin.meetings.index', [
            // The next one first, then the past ones, newest first.
            'meetings' => $all->filter->isOpen()->sortBy('starts_at')->concat($all->reject->isOpen()),
        ]);
    }

    public function create()
    {
        return view('admin.meetings.form', ['meeting' => null, 'invited' => collect(), 'teachers' => $this->teachers()]);
    }

    public function store(SaveTeacherMeetingRequest $request)
    {
        $meeting = $this->meetings->create($request->validated());

        return redirect()->route('admin.meetings.index')->with('success', "\"{$meeting->title}\" is scheduled and the teachers are being emailed.");
    }

    /** The form for a meeting that begins straight away. */
    public function startForm()
    {
        return view('admin.meetings.form', ['meeting' => null, 'instant' => true, 'invited' => collect(), 'teachers' => $this->teachers()]);
    }

    /** Begins it, tells the teachers, and takes the admin into the room. */
    public function start(StartTeacherMeetingRequest $request, JitsiTokenService $jitsi)
    {
        return $this->adminJoin($request, $this->meetings->start($request->validated()), $jitsi);
    }

    public function edit(TeacherMeeting $meeting)
    {
        if (! $meeting->isOpen()) {
            return $this->closed();
        }

        $invited = $meeting->teachers;

        return view('admin.meetings.form', [
            'meeting' => $meeting,
            'invited' => $invited->pluck('id'),
            'teachers' => $this->teachers()->concat($invited)->unique('id')->sortBy('name'),
        ]);
    }

    public function update(SaveTeacherMeetingRequest $request, TeacherMeeting $meeting)
    {
        if (! $meeting->isOpen()) {
            return $this->closed();
        }

        $this->meetings->update($meeting, $request->validated());

        return redirect()->route('admin.meetings.index')->with('success', "\"{$meeting->title}\" was updated.");
    }

    public function cancel(TeacherMeeting $meeting)
    {
        if (! $meeting->isOpen()) {
            return $this->closed();
        }

        $this->meetings->cancel($meeting);

        return redirect()->route('admin.meetings.index')->with('success', "\"{$meeting->title}\" was canceled and the teachers are being emailed.");
    }

    /** Admins host, so they can go in at any time before it is over. */
    public function adminJoin(Request $request, TeacherMeeting $meeting, JitsiTokenService $jitsi)
    {
        if (! $meeting->isOpen()) {
            return $this->closed();
        }

        return redirect()->away($jitsi->teacherMeetingUrl($meeting, $request->user(), $request->user()->name, isHost: true));
    }

    public function recordings(TeacherMeeting $meeting)
    {
        return view('admin.meetings.recordings', ['meeting' => $meeting->load('recordings')]);
    }

    /** BinaryFileResponse answers Range requests, so skipping ahead works. */
    public function streamRecording(TeacherMeetingRecording $recording)
    {
        $disk = TeacherMeetingRecording::disk();
        abort_unless($disk->exists($recording->path), 404);

        return response()->file($disk->path($recording->path), [
            'Content-Type' => $recording->mime_type,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroyRecording(TeacherMeetingRecording $recording)
    {
        $recording->delete();

        return redirect()->route('admin.meetings.recordings', $recording->teacher_meeting_id)->with('success', "\"{$recording->title}\" was deleted.");
    }

    private function closed()
    {
        return redirect()->route('admin.meetings.index')->with('error', 'This meeting is over or was canceled.');
    }

    private function teachers()
    {
        return Teacher::active()->whereNotNull('user_id')->with(['profile', 'user:id,email'])->orderBy('name')->get();
    }

    // ---- Teacher portal

    /** The signed-in teacher's meetings: what is ahead, and the last 20 that are done. */
    public function mine(Request $request)
    {
        $teacher = $request->user()->teacher;
        abort_unless($teacher, 403);

        $all = TeacherMeeting::whereHas('teachers', fn ($q) => $q->whereKey($teacher->id))->orderByDesc('starts_at')->get();
        // A canceled one stays in view until its time has passed.
        [$past, $upcoming] = $all->partition->isOver();
        $show = fn (TeacherMeeting $meeting) => [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'description' => $meeting->description,
            'status' => $meeting->status,
            'starts_at' => $meeting->starts_at->toIso8601String(),
            'ends_at' => $meeting->ends_at->toIso8601String(),
            'opens_at' => $meeting->opensAt()->toIso8601String(),
            'closes_at' => $meeting->closesAt()->toIso8601String(),
        ];

        return response()->json([
            'upcoming' => $upcoming->sortBy('starts_at')->map($show)->values(),
            'past' => $past->take(20)->map($show)->values(),
        ]);
    }

    public function join(Request $request, TeacherMeeting $meeting, JitsiTokenService $jitsi)
    {
        $teacher = $request->user()->teacher;
        abort_unless($teacher && $meeting->teachers()->whereKey($teacher->id)->exists(), 403, 'You are not invited to this meeting.');
        abort_if($meeting->isCanceled(), 403, 'This meeting was canceled.');
        abort_if($meeting->isOver(), 403, 'This meeting is over.');
        abort_if($meeting->opensAt()->isFuture(), 403, 'This meeting has not opened yet. You can join '.TeacherMeeting::OPEN_MINUTES.' minutes before it starts.');

        $url = $jitsi->teacherMeetingUrl($meeting, $request->user(), $teacher->name, isHost: false);
        $meeting->teachers()->wherePivotNull('joined_at')->updateExistingPivot($teacher->id, ['joined_at' => now()]);

        return redirect()->away($url);
    }
}
