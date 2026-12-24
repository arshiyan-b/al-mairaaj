<?php

namespace App\Services;

use App\Models\ClassRecording;
use App\Models\LiveClass;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Recordings are long videos, so they arrive in small pieces: that works
 * whatever upload limits the server has, and an interrupted upload carries on
 * from where it stopped.
 */
class ClassRecordingService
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

        // Same person, same file: continue the unfinished upload.
        $unfinished = ClassRecording::where([
            'live_class_id' => $class->id,
            'uploaded_by' => $user->id,
            'original_filename' => $data['filename'],
            'file_size' => $data['size'],
            'status' => 'uploading',
        ])->latest('id')->first();

        if ($unfinished) {
            $unfinished->update(['title' => $data['title']]);
            $unfinished->touch();

            return $unfinished;
        }

        // Clear out uploads nobody came back to finish.
        ClassRecording::where('status', 'uploading')->where('updated_at', '<', now()->subDays(2))->get()->each->delete();

        $disk = ClassRecording::disk();
        $disk->makeDirectory('class_recordings');

        if (disk_free_space($disk->path('class_recordings')) - $data['size'] < config('recordings.keep_free_bytes')) {
            $this->fail('The server does not have enough free space for this video. Please tell the administrator.');
        }

        return ClassRecording::create([
            'live_class_id' => $class->id,
            'uploaded_by' => $user->id,
            'title' => $data['title'],
            'original_filename' => $data['filename'],
            'file_size' => $data['size'],
            'path' => 'class_recordings/'.Str::uuid().'.part',
            'status' => 'uploading',
        ]);
    }

    public function received(ClassRecording $recording): int
    {
        $file = ClassRecording::disk()->path($recording->path);
        clearstatcache(true, $file);

        return is_file($file) ? filesize($file) : 0;
    }

    /**
     * Add the next piece. Returns how many bytes the server now has; if the
     * piece didn't start there, nothing is written and the browser continues
     * from the returned position.
     *
     * @param  resource  $input
     */
    public function append(ClassRecording $recording, $input, int $offset): int
    {
        $file = fopen(ClassRecording::disk()->path($recording->path), 'c+b');
        flock($file, LOCK_EX);

        try {
            fseek($file, 0, SEEK_END);
            if (ftell($file) !== $offset) {
                return ftell($file);
            }

            $written = stream_copy_to_stream($input, $file, $recording->file_size - $offset + 1);

            if ($written === false || $offset + $written > $recording->file_size) {
                ftruncate($file, $offset);
                $this->fail('This is not the file the upload started with. Please choose it again.');
            }
            fflush($file);

            if ($offset === 0 && $written) {
                rewind($file);
                $recording->mime_type = $this->videoType(fread($file, 64));

                if (! $recording->mime_type) {
                    $recording->delete();
                    $this->fail('This is not an MP4, MOV or WebM video. If you recorded with OBS (.mkv), use File > Remux Recordings in OBS first.');
                }
            }

            $total = $offset + $written;
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }

        if ($total === (int) $recording->file_size) {
            $final = Str::replaceLast('.part', $recording->mime_type === 'video/webm' ? '.webm' : '.mp4', $recording->path);
            ClassRecording::disk()->move($recording->path, $final);
            $recording->path = $final;
            $recording->status = 'ready';
        }

        $recording->updated_at = now();
        $recording->save();

        return $total;
    }

    /** The biggest piece PHP will accept, up to our own preference. */
    public function chunkBytes(): int
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        return max(256 * 1024, (int) min(config('recordings.chunk_bytes'), $limit > 0 ? $limit * 0.9 : PHP_INT_MAX));
    }

    /** Judged by the file's first bytes, not its name. */
    private function videoType(string $start): ?string
    {
        if (substr($start, 4, 4) === 'ftyp') {
            $brand = substr($start, 8, 4);

            return preg_match('/^(M4A|M4B|hei|hev|mif|msf|avi[fs])/i', $brand) ? null : 'video/mp4';
        }

        // Older QuickTime files can start straight with one of these blocks.
        if (in_array(substr($start, 4, 4), ['moov', 'mdat', 'wide', 'free'], true)) {
            return 'video/mp4';
        }

        return str_starts_with($start, "\x1A\x45\xDF\xA3") && str_contains($start, 'webm') ? 'video/webm' : null;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
