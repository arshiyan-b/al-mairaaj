<?php

namespace App\Services;

use App\Mail\EmailCode;
use App\Models\Student;
use App\Models\StudentUserOtp;
use App\Support\MailLater;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/** Sends and checks the codes that prove a student owns their email address. */
class EmailCodeService
{
    public const REGISTRATION = 'registration';
    public const RESET = 'reset_password';

    public const MINUTES = 10;
    public const WAIT_SECONDS = 60;
    private const MAX_EMAILS_PER_HOUR = 6;
    private const MAX_WRONG_TRIES = 6;

    /**
     * Email the student a code. Asking again within a minute sends nothing
     * new. While a code still works, asking again repeats it, so it doesn't
     * matter which of the emails they open. Returns the seconds until
     * another email can be sent.
     */
    public function send(Student $student, string $type, ?string $passwordHash = null): int
    {
        $sent = "code-sent:{$type}:{$student->id}";
        $hour = "code-hour:{$type}:{$student->id}";
        $record = $this->latest($student->email, $type);
        $alive = $record && $record->status === 'pending' && ! $record->isExpired() && ! $this->locked($record);

        if ($alive && RateLimiter::tooManyAttempts($sent, 1)) {
            return RateLimiter::availableIn($sent);
        }
        abort_if(RateLimiter::tooManyAttempts($hour, self::MAX_EMAILS_PER_HOUR), 429, 'We have sent several codes already. Please check your spam folder, or try again in an hour.');

        $record = $record?->status === 'pending' ? $record : new StudentUserOtp(['type' => $type, 'email' => $student->email]);
        $record->fill([
            'student_id' => $student->id,
            'otp' => $alive ? $record->otp : random_int(100000, 999999),
            'status' => 'pending',
            'expires_at' => now()->addMinutes(self::MINUTES),
        ] + ($passwordHash ? ['password' => $passwordHash] : []))->save();

        if (! $alive) {
            RateLimiter::clear($this->triesKey($record));
        }
        RateLimiter::hit($sent, self::WAIT_SECONDS);
        RateLimiter::hit($hour, 3600);

        $reset = $type === self::RESET;
        MailLater::to($student->email, new EmailCode(
            code: (string) $record->otp,
            name: (string) $student->first_name,
            forReset: $reset,
            link: $reset
                ? route('reset.password', ['email' => $student->email])
                : URL::temporarySignedRoute('otp.verify.link', $record->expires_at, ['studentUserOtp' => $record->id]),
            minutes: self::MINUTES,
        ));

        return self::WAIT_SECONDS;
    }

    /** One of: ok, wrong, expired, locked, used, none. */
    public function check(?StudentUserOtp $record, string $code): string
    {
        return match (true) {
            ! $record => 'none',
            $record->status === 'verified' => 'used',
            $record->status !== 'pending' || $record->isExpired() => 'expired',
            $this->locked($record) => 'locked',
            hash_equals((string) $record->otp, trim($code)) => 'ok',
            default => tap('wrong', fn () => RateLimiter::hit($this->triesKey($record), 86400)),
        };
    }

    public function latest(string $email, string $type): ?StudentUserOtp
    {
        return StudentUserOtp::where('email', $email)->where('type', $type)->latest('id')->first();
    }

    // Six digits could be guessed with unlimited tries.
    private function locked(StudentUserOtp $record): bool
    {
        return RateLimiter::tooManyAttempts($this->triesKey($record), self::MAX_WRONG_TRIES);
    }

    private function triesKey(StudentUserOtp $record): string
    {
        return "code-tries:{$record->id}";
    }
}
