<?php

namespace App\Services;

use App\Models\Student;

class ReferralService
{
    // No 0/O, 1/I/L - codes get read out loud and typed by hand.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function normalize(?string $code): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', (string) $code));
    }

    public static function generateCode(): string
    {
        do {
            $code = 'AM';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (
            in_array($code, config('referral.academy_codes'), true)
            || Student::where('referral_code', $code)->exists()
        );

        return $code;
    }

    public function isAcademyCode(string $code): bool
    {
        return in_array(self::normalize($code), config('referral.academy_codes'), true);
    }

    public function findReferrer(?string $code): ?Student
    {
        $code = self::normalize($code);

        return $code === '' ? null : Student::where('referral_code', $code)->first();
    }

    public function isValid(string $code): bool
    {
        return $this->isAcademyCode($code) || $this->findReferrer($code) !== null;
    }

    /**
     * The student's own code, created on the spot for anyone who somehow
     * doesn't have one yet.
     */
    public function codeFor(Student $student): string
    {
        if (! $student->referral_code) {
            $student->referral_code = self::generateCode();
            $student->save();
        }

        return $student->referral_code;
    }
}
