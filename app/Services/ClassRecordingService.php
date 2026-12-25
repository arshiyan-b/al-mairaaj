<?php

namespace App\Services;

use App\Models\ClassRecording;
use App\Models\LiveClass;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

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
