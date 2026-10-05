<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Shared by the admin portal and the teacher portal so both upload, store
 * and validate recorded lectures and their pause questions the same way.
 */
class RecordedCourseService
{
    /** Private disk (storage/app/private) - never web-accessible directly. */
    public const PRIVATE_DISK = 'private';

    /** Max lecture size in KB (2 GB). PHP's upload_max_filesize / post_max_size must allow it too. */
    public const MAX_UPLOAD_KB = 2097152;

    public const VIDEO_MIMETYPES = 'video/mp4,video/webm,video/quicktime';

    public function storeVideo(Request $request, Course $course): CourseVideo
    {
        $validated = $this->validateVideo($request);

        $video = $course->videos()->make($this->withoutFile($validated));

        if ($validated['video_provider'] === 'local') {
            $this->storeLocalFile($request, $video);
        }

        $video->save();

        return $video;
    }

    public function updateVideo(Request $request, CourseVideo $video): CourseVideo
    {
        $validated = $this->validateVideo($request, $video);

        $newProvider = $validated['video_provider'];
        $replacingFile = $newProvider === 'local' && $request->hasFile('video_file');
        $leavingFile = $video->isStoredFile() && $newProvider !== $video->video_provider;

        if ($replacingFile || $leavingFile) {
            $this->deleteVideoFile($video);
        }

        $video->fill($this->withoutFile($validated));

        if ($replacingFile) {
            $this->storeLocalFile($request, $video);
        } elseif ($newProvider !== 'local' && $newProvider !== 'upload') {
            $video->original_filename = null;
            $video->file_size = null;
        }

        $video->save();

        return $video;
    }

    public function deleteVideo(CourseVideo $video): void
    {
        $this->deleteVideoFile($video);

        // course_video_questions cascade-delete at the database level.
        $video->delete();
    }

    public function deleteCourseFiles(Course $course): void
    {
        $course->videos->each(fn (CourseVideo $video) => $this->deleteVideoFile($video));

        if ($course->thumbnail) {
            Storage::disk('public')->delete($course->thumbnail);
        }
    }

    public function deleteVideoFile(CourseVideo $video): void
    {
        if (! $video->video_id) {
            return;
        }

        match ($video->video_provider) {
            'local' => Storage::disk(self::PRIVATE_DISK)->delete($video->video_id),
            'upload' => Storage::disk('public')->delete($video->video_id),
            default => null,
        };
    }

    public function validateQuestion(Request $request): array
    {
        $validated = $request->validate([
            'trigger_at_seconds' => 'required|integer|min:0',
            'question_type' => 'required|in:mcq,true_false',
            'question_text' => 'required|string',
            'option_a' => 'required|string|max:255',
            'option_b' => 'required|string|max:255',
            'option_c' => 'nullable|required_if:question_type,mcq|string|max:255',
            'option_d' => 'nullable|string|max:255',
            'correct_option' => 'required|in:a,b,c,d',
            'explanation' => 'nullable|string',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        // True/false questions only ever have two real options - keep the
        // stored data consistent regardless of what a stray form field
        // might contain, and make sure the correct answer is actually one
        // of the options that exists for this question.
        if ($validated['question_type'] === 'true_false') {
            $validated['option_a'] = $validated['option_a'] ?: 'True';
            $validated['option_b'] = $validated['option_b'] ?: 'False';
            $validated['option_c'] = null;
            $validated['option_d'] = null;

            if (! in_array($validated['correct_option'], ['a', 'b'], true)) {
                throw ValidationException::withMessages([
                    'correct_option' => 'A true/false question\'s correct answer must be True or False.',
                ]);
            }
        } elseif (empty($validated['option_' . $validated['correct_option']])) {
            throw ValidationException::withMessages([
                'correct_option' => 'The correct option must match one of the provided options.',
            ]);
        }

        return $validated;
    }

    private function validateVideo(Request $request, ?CourseVideo $existing = null): array
    {
        $providers = array_keys(CourseVideo::PROVIDERS);

        // An existing legacy public upload may keep its provider untouched.
        if ($existing?->video_provider === 'upload') {
            $providers[] = 'upload';
        }

        // A new file is required unless this video already has a private
        // file and the provider isn't changing.
        $fileRequired = ! ($existing && $existing->video_provider === 'local');

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'video_provider' => ['required', Rule::in($providers)],
            'video_id' => 'required_if:video_provider,vimeo,youtube|nullable|string|max:255',
            'video_file' => [
                $fileRequired ? 'required_if:video_provider,local' : 'nullable',
                'nullable',
                'file',
                'mimetypes:' . self::VIDEO_MIMETYPES,
                'max:' . self::MAX_UPLOAD_KB,
            ],
            'duration_seconds' => 'nullable|integer|min:0',
            'sort_order' => 'nullable|integer|min:0',
            'status' => 'required|in:draft,published',
        ], [
            'video_file.required_if' => 'Choose a lecture file to upload to the local server.',
            'video_file.max' => 'The lecture file may not be larger than 2 GB.',
            'video_file.uploaded' => 'The lecture file failed to upload - it may be larger than the server\'s PHP upload limit.',
        ]);

        // For file-based providers the stored path lives in video_id and must
        // not be overwritten by whatever the text field contained.
        if (in_array($validated['video_provider'], ['local', 'upload'], true)) {
            unset($validated['video_id']);
        }

        $validated['sort_order'] ??= 0;

        return $validated;
    }

    private function storeLocalFile(Request $request, CourseVideo $video): void
    {
        $file = $request->file('video_file');

        $video->video_id = $file->store(
            'recorded_lectures/course_' . $video->course_id,
            self::PRIVATE_DISK
        );
        $video->original_filename = $file->getClientOriginalName();
        $video->file_size = $file->getSize();
    }

    private function withoutFile(array $validated): array
    {
        unset($validated['video_file']);

        return $validated;
    }
}
