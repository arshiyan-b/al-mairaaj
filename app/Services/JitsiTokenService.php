<?php

namespace App\Services;

use App\Models\JitsiMeetingSession;
use App\Models\LiveClass;
use App\Models\TeacherMeeting;
use App\Models\User;
use Carbon\Carbon;
use Firebase\JWT\JWT;
use Illuminate\Support\Str;

class JitsiTokenService
{
    /**
     * Generate a Jitsi JWT and create a tracked meeting session.
     *
     * @param LiveClass $liveClass
     * @param int $userId
     * @param string $userName
     * @param string $userEmail
     * @param bool $isModerator
     * @return array
     */
    public function generate(
        LiveClass $liveClass,
        int $userId,
        string $userName,
        string $userEmail,
        bool $isModerator = false,
        bool $suggestRecording = false
    ): array {
        /*
         * Make sure the class has Jitsi meeting details.
         */
        if (
            $liveClass->meeting_provider !== 'jitsi' ||
            !$liveClass->meetingDetail
        ) {
            throw new \RuntimeException(
                'Jitsi meeting is not available for this live class.'
            );
        }

        /*
         * Generate unique identifiers.
         */
        $uuid = (string) Str::uuid();
        $sessionId = (string) Str::uuid();
        $jti = (string) Str::uuid();

        /*
         * JWT/session expiration.
         */
        $expiresAt = $this->expiresAt($liveClass);

        /*
         * Create the Laravel-side meeting session.
         *
         * This is used for one-device/session tracking.
         */
        JitsiMeetingSession::create([
            'uuid' => $uuid,
            'user_id' => $userId,
            'live_class_id' => $liveClass->id,
            'session_id' => $sessionId,
            'jti' => $jti,
            'status' => 'issued',
            'expires_at' => $expiresAt,
        ]);

        /*
         * Get the actual Jitsi room.
         */
        $room = $liveClass->meetingDetail->meeting_id;

        [$token, $meetingUrl] = $this->sign($room, $userId, $userName, $userEmail, $jti, $expiresAt, $isModerator, $isModerator, $suggestRecording);

        /*
         * Return everything required by the frontend.
         */
        return [
            'token' => $token,

            'session_id' => $sessionId,

            'expires_at' => $expiresAt,

            'meeting_url' => $meetingUrl,

            'domain' => config('services.jitsi.domain'),

            'room' => $room,

            'is_moderator' => $isModerator,
        ];
    }

    /** Signs a token for one person and one room. Returns the token and the link to open. */
    private function sign(
        string $room,
        int $userId,
        string $userName,
        string $userEmail,
        string $jti,
        Carbon $expiresAt,
        bool $isModerator,
        bool $canRecord,
        bool $suggestRecording = false
    ): array {
        /*
         * Build JWT payload.
         */
        $payload = [
            'iss' => config('services.jitsi.app_id'),

            'aud' => 'jitsi',

            'sub' => config('services.jitsi.domain'),

            'room' => $room,

            'jti' => $jti,

            'iat' => now()->timestamp,

            'exp' => $expiresAt->timestamp,

            'context' => [
                'user' => [
                    'id' => (string) $userId,
                    'name' => $userName,
                    'email' => $userEmail,

                    /*
                     * This is the field Jitsi/Prosody's token auth plugin
                     * actually checks to decide room ownership. Without it,
                     * Jitsi falls back to its default behaviour of making
                     * whoever joins the room first the owner/moderator -
                     * regardless of who they are. 'owner' grants moderator
                     * rights, 'member' explicitly denies them.
                     */
                    'affiliation' => $isModerator ? 'owner' : 'member',

                    /*
                     * Some Jitsi/Prosody deployments check this boolean
                     * instead of (or alongside) 'affiliation' above -
                     * included for compatibility.
                     */
                    'moderator' => $isModerator,
                ],

                'features' => [
                    /*
                     * Students and teachers cannot start livestreaming.
                     */
                    'livestreaming' => false,

                    /*
                     * Only a class's teacher or an admin receives recording
                     * capability.
                     */
                    'recording' => $canRecord,

                    /*
                     * Only the teacher receives moderator privileges.
                     */
                    'moderation' => $isModerator,
                ],
            ],
        ];

        /*
         * Sign the JWT.
         */
        $token = JWT::encode(
            $payload,
            config('services.jitsi.app_secret'),
            'HS256'
        );

        /*
         * Build the direct Jitsi URL.
         */
        $url =
            'https://' .
            config('services.jitsi.domain') .
            '/' .
            $room .
            '?jwt=' .
            urlencode($token);

        /*
         * Jitsi then asks "Record this meeting" with a Start button as they
         * come in, unless it is being recorded already.
         */
        if ($suggestRecording) {
            $url .= '#config.recordings.suggestRecording=true';
        }

        return [$token, $url];
    }

    /**
     * The link into a meeting with teachers. The admin hosts it, and only the
     * host can record.
     */
    public function teacherMeetingUrl(TeacherMeeting $meeting, User $user, string $name, bool $isHost): string
    {
        $expiresAt = $meeting->closesAt()->max(now()->addHour())->min(now()->addHours(6));

        return $this->sign($meeting->room, $user->id, $name, $user->email, (string) Str::uuid(), $expiresAt, $isHost, $isHost, $isHost)[1];
    }

    /**
     * Jitsi checks the token again on every reconnect, so it has to outlast
     * the class: until 30 minutes after it ends, but never less than an hour
     * or more than six hours from now.
     */
    private function expiresAt(LiveClass $liveClass): Carbon
    {
        $expiresAt = $liveClass->endsAt()?->addMinutes(30)->utc() ?? now()->addHour();

        return $expiresAt->max(now()->addHour())->min(now()->addHours(6));
    }

    /**
     * Create a Jitsi token for a student.
     *
     * Students:
     * - Are not moderators
     * - Cannot record
     * - Cannot livestream
     */
    public function createTokenForStudent(
        LiveClass $liveClass,
        int $userId,
        string $userName,
        string $userEmail
    ): array {
        return $this->generate(
            liveClass: $liveClass,
            userId: $userId,
            userName: $userName,
            userEmail: $userEmail,
            isModerator: false
        );
    }

    /**
     * Create a Jitsi token for a teacher.
     *
     * Teachers:
     * - Are moderators
     * - Can record, and are asked to when they come in
     * - Cannot livestream
     */
    public function createTokenForTeacher(
        LiveClass $liveClass,
        int $userId,
        string $userName,
        string $userEmail
    ): array {
        return $this->generate(
            liveClass: $liveClass,
            userId: $userId,
            userName: $userName,
            userEmail: $userEmail,
            isModerator: true,
            suggestRecording: true
        );
    }

    /**
     * Create a Jitsi token for an admin.
     *
     * Admins:
     * - Are moderators
     * - Can record
     * - Cannot livestream
     */
    public function createTokenForAdmin(
        LiveClass $liveClass,
        int $userId,
        string $userName,
        string $userEmail
    ): array {
        return $this->generate(
            liveClass: $liveClass,
            userId: $userId,
            userName: $userName,
            userEmail: $userEmail,
            isModerator: true
        );
    }
}