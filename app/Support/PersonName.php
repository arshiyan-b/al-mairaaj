<?php

namespace App\Support;

class PersonName
{
    /**
     * "AHMED  ali" as "Ahmed Ali", also after a hyphen, dot or apostrophe.
     * Names typed with their own capitals (McDonald) and two-letter initials
     * in a mixed name (SM Zaidi) are left as they are.
     */
    public static function format(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $shouting = mb_strtoupper($name) === $name;

        return preg_replace_callback("/[\p{L}\p{M}]+/u", function ($match) use ($shouting) {
            $word = $match[0];
            $isUpper = mb_strtoupper($word) === $word;

            if ($isUpper && mb_strlen($word) === 2 && ! $shouting && ! in_array($word, ['DR', 'MR', 'MS'], true)) {
                return $word;
            }

            return $isUpper || mb_strtolower($word) === $word
                ? mb_convert_case($word, MB_CASE_TITLE)
                : mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1);
        }, $name);
    }
}
