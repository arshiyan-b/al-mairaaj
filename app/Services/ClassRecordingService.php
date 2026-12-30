<?php

namespace App\Services;

use App\Models\ClassRecording;
use App\Models\LiveClass;
use App\Models\TeacherMeeting;
use App\Models\TeacherMeetingRecording;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ClassRecordingService extends PiecewiseUploadService
{
    public function canManage(User $user, LiveClass $class): bool
    {
        return match ($user->role?->slug) {
            'admin' => true,
            'teacher' => $class->isTaughtBy($user->teacher),
            default => false,
        };
    }

    /** Students need to be enrolled in this very class, the same as for joining it live. */
    public function canWatch(User $user, LiveClass $class): bool
    {
        if ($user->role?->slug === 'student') {
            return $user->student
                && $class->enrollments()->where('student_id', $user->student->id)->where('status', 'enrolled')->exists();
        }

        return $this->canManage($user, $class);
    }

    public function start(LiveClass $class, User $user, array $data): ClassRecording
    {
        if (! $class->hasEnded()) {
            $this->fail($class->status === 'canceled'
                ? 'This class was canceled.'
                : 'You can upload the recording once the class has ended.');
        }

        return $this->begin(ClassRecording::class, ['live_class_id' => $class->id], $user, $data);
    }

    /** Take over a finished video that is already on this server, moving it out of its folder. */
    public function import(LiveClass|TeacherMeeting $owner, string $file): ClassRecording|TeacherMeetingRecording
    {
        $start = (string) file_get_contents($file, length: 64);
        $type = $this->videoType($start);

        if (! $type || ($type === 'video/mp4' && ! $this->isComplete($file))) {
            throw new \RuntimeException('the video is incomplete or damaged');
        }
        // Moving needs write access to the folder. Without it PHP would leave a copy behind each time.
        if (! is_writable(dirname($file))) {
            throw new \RuntimeException('the web server may not move files out of this folder');
        }

        $disk = ClassRecording::disk();
        $folder = $owner instanceof LiveClass ? 'class_recordings' : 'meeting_recordings';
        $disk->makeDirectory($folder);
        $path = $folder.'/'.Str::uuid().($type === 'video/webm' ? '.webm' : '.mp4');
        $size = filesize($file);

        if (! @rename($file, $disk->path($path))) {
            throw new \RuntimeException('the video could not be moved');
        }

        $parts = $owner->recordings()->ready()->count();

        try {
            return $owner->recordings()->create([
                'title' => $parts ? Str::limit($owner->title, 240, '').' (part '.($parts + 1).')' : $owner->title,
                'original_filename' => basename($file),
                'path' => $path,
                'mime_type' => $type,
                'file_size' => $size,
                'status' => 'ready',
            ]);
        } catch (\Throwable $e) {
            rename($disk->path($path), $file); // try again next time

            throw $e;
        }
    }

    /** An MP4 whose recorder was cut off lacks its "moov" index, and no player can open it. */
    private function isComplete(string $file): bool
    {
        $handle = fopen($file, 'rb');
        $size = filesize($file);
        $at = 0;

        while ($at + 8 <= $size) {
            fseek($handle, $at);
            $box = unpack('Nlength/a4type', fread($handle, 8));
            $length = $box['length'] === 1 ? unpack('J', fread($handle, 8).str_repeat("\0", 8))[1] : $box['length'];
            if ($box['type'] === 'moov' && $at + $length <= $size) {
                return true;
            }
            if ($length < 8) {
                break;
            }
            $at += $length;
        }

        return false;
    }

    protected function mimeType(Model $upload, string $start): ?string
    {
        return $this->videoType($start);
    }

    protected function extension(Model $upload): string
    {
        return $upload->mime_type === 'video/webm' ? 'webm' : 'mp4';
    }

    protected function wrongTypeMessage(Model $upload): string
    {
        return self::NOT_A_VIDEO;
    }
}
