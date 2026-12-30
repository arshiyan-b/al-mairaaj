<?php

namespace App\Services;

use App\Mail\TeacherMeetingNotice;
use App\Models\Teacher;
use App\Models\TeacherMeeting;
use App\Support\MailLater;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TeacherMeetingService
{
    /** @param array $data title, description, date, start_time, end_time, teacher_ids (validated) */
    public function create(array $data): TeacherMeeting
    {
        return $this->open($this->fields($data), $data['teacher_ids'], 'invited');
    }

    /**
     * A meeting that begins now.
     *
     * @param  array  $data  title, description, minutes, teacher_ids (validated)
     */
    public function start(array $data): TeacherMeeting
    {
        $now = now()->startOfMinute();

        return $this->open([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'starts_at' => $now,
            'ends_at' => $now->copy()->addMinutes((int) $data['minutes']),
        ], $data['teacher_ids'], 'started');
    }

    private function open(array $fields, array $teacherIds, string $news): TeacherMeeting
    {
        return DB::transaction(function () use ($fields, $teacherIds, $news) {
            $meeting = TeacherMeeting::create($fields + ['room' => 'meeting-'.Str::uuid(), 'status' => 'scheduled']);
            $meeting->teachers()->sync($teacherIds);
            $this->email($meeting, $meeting->teachers()->get(), $news);

            return $meeting;
        });
    }

    /** Saves the changes and emails only the teachers they matter to. */
    public function update(TeacherMeeting $meeting, array $data): void
    {
        DB::transaction(function () use ($meeting, $data) {
            $meeting->update($this->fields($data));
            $changed = $meeting->wasChanged(['title', 'starts_at', 'ends_at']);

            $before = $meeting->teachers()->get();
            $meeting->teachers()->sync($data['teacher_ids']);
            $after = $meeting->teachers()->get();

            $this->email($meeting, $after->diff($before), 'invited');
            $this->email($meeting, $before->diff($after), 'canceled');
            if ($changed) {
                $this->email($meeting, $after->intersect($before), 'changed');
            }
        });
    }

    public function cancel(TeacherMeeting $meeting): void
    {
        DB::transaction(function () use ($meeting) {
            $meeting->update(['status' => 'canceled']);
            $this->email($meeting, $meeting->teachers()->get(), 'canceled');
        });
    }

    private function fields(array $data): array
    {
        // Typed in the academy's time zone, stored in UTC.
        $at = fn (string $time) => Carbon::parse("{$data['date']} {$time}", config('recordings.timezone'))->utc();

        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'starts_at' => $at($data['start_time']),
            'ends_at' => $at($data['end_time']),
        ];
    }

    private function email(TeacherMeeting $meeting, Collection $teachers, string $news): void
    {
        $teachers->load(['profile', 'user:id,email'])->each(function (Teacher $teacher) use ($meeting, $news) {
            if ($teacher->isActive() && $address = $teacher->contactEmail()) {
                MailLater::to($address, new TeacherMeetingNotice($meeting, $teacher->name, $news));
            }
        });
    }
}
