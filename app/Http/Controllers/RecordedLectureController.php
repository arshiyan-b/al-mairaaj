<?php

namespace App\Http\Controllers;

use App\Models\CourseVideo;
use App\Services\LectureBillingService;
use App\Services\RecordedCourseService;
use Illuminate\Support\Facades\Storage;

class RecordedLectureController extends Controller
{
    /**
     * Streams a lecture stored on the local server's private disk. The file
     * is never exposed under /storage, so this route is the only way to reach
     * it. BinaryFileResponse honours Range requests, so seeking works.
     */
    public function stream(CourseVideo $video)
    {
        abort_unless($video->video_provider === 'local' && $video->video_id, 404);

        $video->loadMissing('course');
        abort_unless($this->canWatch($video), 403);

        $disk = Storage::disk(RecordedCourseService::PRIVATE_DISK);
        abort_unless($disk->exists($video->video_id), 404);

        return response()->file($disk->path($video->video_id), [
            'Content-Type' => $disk->mimeType($video->video_id) ?: 'video/mp4',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function canWatch(CourseVideo $video): bool
    {
        $user = auth()->user();

        return match ($user->role?->slug) {
            'admin' => true,
            'teacher' => $user->teacher && (int) $video->course?->teacher_id === (int) $user->teacher->id,
            // Students must have pressed play (and paid for the current
            // 30-second block) - see LectureBillingService.
            'student' => $user->student
                && $video->status === 'published'
                && $video->course?->status === 'published'
                && app(LectureBillingService::class)->hasStreamAccess($user->student, $video),
            default => false,
        };
    }
}
