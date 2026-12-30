<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** An online meeting between the academy and the teachers an admin invited. */
class TeacherMeeting extends Model
{
    /** Teachers can go in this long before the start, and until this long after the end. */
    public const OPEN_MINUTES = 30;

    protected $fillable = ['title', 'description', 'starts_at', 'ends_at', 'room', 'status'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function teachers()
    {
        return $this->belongsToMany(Teacher::class, 'teacher_meeting_invites')
            ->withPivot('joined_at')
            ->withTimestamps()
            ->orderBy('teachers.name');
    }

    public function recordings()
    {
        return $this->hasMany(TeacherMeetingRecording::class)->orderBy('id');
    }

    public function isCanceled(): bool
    {
        return $this->status === 'canceled';
    }

    public function opensAt(): Carbon
    {
        return $this->starts_at->copy()->subMinutes(self::OPEN_MINUTES);
    }

    /** Meetings run over, so the door stays open a little after the end. */
    public function closesAt(): Carbon
    {
        return $this->ends_at->copy()->addMinutes(self::OPEN_MINUTES);
    }

    public function isOver(): bool
    {
        return $this->closesAt()->isPast();
    }

    /** Still to come or going on. */
    public function isOpen(): bool
    {
        return ! $this->isCanceled() && ! $this->isOver();
    }

    public function localStart(): Carbon
    {
        return $this->starts_at->copy()->setTimezone(config('recordings.timezone'));
    }

    public function localEnd(): Carbon
    {
        return $this->ends_at->copy()->setTimezone(config('recordings.timezone'));
    }

    /** "Sun 10 Jan 2027, 5:00 PM to 6:00 PM" */
    public function when(): string
    {
        return $this->localStart()->format('D j M Y, g:i A').' to '.$this->localEnd()->format('g:i A');
    }
}
