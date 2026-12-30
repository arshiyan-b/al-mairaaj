<?php

namespace App\Services;

use App\Mail\EmailCode;
use App\Models\Teacher;
use App\Models\User;
use App\Support\MailLater;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The codes that let a teacher choose a new password. They follow the same
 * limits as students' codes (EmailCodeService), but are kept in the cache
 * because the codes table belongs to students.
 */
class TeacherResetCodeService
{
    /** By the email they log in with. */
    public function findByLogin(string $email): ?Teacher
    {
        return User::where('email', $email)->first()?->teacher;
    }

    /** By the contact email on their profile, which can differ from their login. */
    public function findByProfile(string $email): ?Teacher
    {
        return Teacher::whereNotNull('user_id')->whereHas('profile', fn ($q) => $q->where('email', $email))->first();
    }

    /** Emails a code to the address they typed. Returns the seconds until another can be sent. */
    public function send(Teacher $teacher, string $email): int
    {
        $sent = "teacher-code-sent:{$teacher->id}";
        $hour = "teacher-code-hour:{$teacher->id}";
        $code = $this->code($teacher, $email);
        $alive = $code && ! $this->locked($teacher);

        if ($alive && RateLimiter::tooManyAttempts($sent, 1)) {
            return RateLimiter::availableIn($sent);
        }
        abort_if(RateLimiter::tooManyAttempts($hour, 6), 429, 'We have sent several codes already. Please check your spam folder, or try again in an hour.');

        if (! $alive) {
            $code = (string) random_int(100000, 999999);
            RateLimiter::clear($this->triesKey($teacher));
        }
        Cache::put($this->key($teacher), ['code' => $code, 'email' => $this->tidy($email)], now()->addMinutes(EmailCodeService::MINUTES));
        RateLimiter::hit($sent, EmailCodeService::WAIT_SECONDS);
        RateLimiter::hit($hour, 3600);

        MailLater::to($email, new EmailCode(
            code: $code,
            name: $teacher->name,
            forReset: true,
            link: route('reset.password', ['email' => $email]),
            minutes: EmailCodeService::MINUTES,
        ));

        return EmailCodeService::WAIT_SECONDS;
    }

    /** One of: ok, wrong, expired, locked. A right code works once. */
    public function check(Teacher $teacher, string $email, string $typed): string
    {
        $code = $this->code($teacher, $email);

        if (! $code) {
            return 'expired';
        }
        if ($this->locked($teacher)) {
            return 'locked';
        }
        if (! hash_equals($code, trim($typed))) {
            RateLimiter::hit($this->triesKey($teacher), 86400);

            return 'wrong';
        }
        Cache::forget($this->key($teacher));

        return 'ok';
    }

    private function code(Teacher $teacher, string $email): ?string
    {
        $saved = Cache::get($this->key($teacher));

        return $saved && $saved['email'] === $this->tidy($email) ? $saved['code'] : null;
    }

    private function locked(Teacher $teacher): bool
    {
        return RateLimiter::tooManyAttempts($this->triesKey($teacher), 6);
    }

    private function key(Teacher $teacher): string
    {
        return "teacher-reset-code:{$teacher->id}";
    }

    private function triesKey(Teacher $teacher): string
    {
        return "teacher-code-tries:{$teacher->id}";
    }

    private function tidy(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
