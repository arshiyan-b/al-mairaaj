<?php

namespace App\Console\Commands;

use App\Models\LiveClass;
use App\Models\TeacherMeeting;
use App\Services\ClassRecordingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Jibri saves each recording as <its folder>/<random id>/<room>_<date>.mp4.
 * The room name tells which class it was, so the video is moved to that class,
 * where its teacher, admins and enrolled students can watch it. Videos of
 * teacher meetings go to the meeting, for admins only.
 */
class ImportJibriRecordings extends Command
{
    /** Jibri writes all the time while recording, so a quiet file is a finished one. */
    private const QUIET_SECONDS = 120;

    protected $signature = 'recordings:import-jibri';

    protected $description = 'Move finished Jitsi recordings to the classes and teacher meetings they belong to';

    public function handle(ClassRecordingService $recordings): int
    {
        $dir = rtrim((string) config('recordings.jibri_dir'), '/');

        if ($dir === '') {
            $this->warn('JIBRI_RECORDINGS_DIR is not set in .env, so there is nothing to import.');

            return self::SUCCESS;
        }
        if (! is_dir($dir) || ! is_readable($dir)) {
            $this->problem($dir, 'the folder does not exist or the web server may not read it');

            return self::FAILURE;
        }

        $result = self::SUCCESS;

        foreach (glob("{$dir}/*/*.mp4") as $file) {
            if (time() - filemtime($file) < self::QUIET_SECONDS) {
                $this->line("Still recording: {$file}");

                continue;
            }

            try {
                $owner = $this->ownerOf($file) ?? throw new \RuntimeException('no class or meeting uses this meeting room');
                $recording = $recordings->import($owner, $file);
                $this->info('Added to '.($owner instanceof LiveClass ? 'class' : 'meeting')." {$owner->id}: {$recording->title}");
                $this->tidy(dirname($file));
            } catch (\Throwable $e) {
                $this->problem($file, $e->getMessage());
                $result = self::FAILURE;
            }
        }

        return $result;
    }

    private function ownerOf(string $file): LiveClass|TeacherMeeting|null
    {
        $info = @json_decode((string) @file_get_contents(dirname($file).'/metadata.json'), true);
        $room = basename((string) parse_url($info['meeting_url'] ?? '', PHP_URL_PATH))
            ?: preg_replace('/_\d{4}(-\d{2}){5}$/', '', basename($file, '.mp4'));

        $room = Str::lower($room);

        return LiveClass::whereHas('meetingDetail', fn ($query) => $query->where('meeting_id', $room))->first()
            ?? TeacherMeeting::firstWhere('room', $room);
    }

    /** Remove Jibri's folder for this recording once nothing else is in it. */
    private function tidy(string $folder): void
    {
        if (array_diff(scandir($folder), ['.', '..', 'metadata.json']) === []) {
            @unlink("{$folder}/metadata.json");
            @rmdir($folder);
        }
    }

    /** This runs every minute, so the same problem is logged once a day. */
    private function problem(string $path, string $why): void
    {
        $this->error("{$path}: {$why}");

        if (Cache::add('jibri-problem:'.md5($path.$why), true, now()->addDay())) {
            Log::error("Jitsi recording not imported, {$why}: {$path}");
        }
    }
}
