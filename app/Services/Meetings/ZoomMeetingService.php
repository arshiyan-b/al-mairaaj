<?php

namespace App\Services\Meetings;

use App\Models\LiveClass;
use App\Models\MeetingDetail;

class ZoomMeetingService
{
    /** The meeting already exists in Zoom; keep the details the admin entered. */
    public function create(LiveClass $liveClass, array $data): MeetingDetail
    {
        return MeetingDetail::create([
            'live_class_id' => $liveClass->id,
            'meeting_id' => $data['meeting_id'] ?? null,
            'link' => $data['meeting_link'],
            'password' => $data['meeting_password'] ?? null,
        ]);
    }
}
