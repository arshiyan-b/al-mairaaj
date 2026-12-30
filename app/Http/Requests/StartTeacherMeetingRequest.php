<?php

namespace App\Http\Requests;

use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** A meeting that begins now: how long it lasts instead of a date and times. */
class StartTeacherMeetingRequest extends SaveTeacherMeetingRequest
{
    public const MINUTES = [30, 45, 60, 90, 120];

    protected function prepareForValidation(): void
    {
        $this->replace($this->except(['date', 'start_time', 'end_time']));
    }

    public function rules(): array
    {
        return Arr::except(parent::rules(), ['date', 'start_time', 'end_time']) + [
            'minutes' => ['required', 'integer', Rule::in(self::MINUTES)],
        ];
    }
}
