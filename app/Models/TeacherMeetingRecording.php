<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A video of a teacher meeting. Only admins can watch it. */
class TeacherMeetingRecording extends Model
{
    use StoredPrivately;

    protected $fillable = ['teacher_meeting_id', 'title', 'original_filename', 'path', 'mime_type', 'file_size', 'status'];

    public function meeting()
    {
        return $this->belongsTo(TeacherMeeting::class, 'teacher_meeting_id');
    }
}
