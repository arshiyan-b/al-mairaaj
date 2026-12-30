<?php

namespace App\Http\Requests;

use App\Models\Teacher;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class SaveTeacherMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'teacher_ids' => ['required', 'array', 'min:1'],
            'teacher_ids.*' => ['integer', 'distinct'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->has('date') && Carbon::parse("{$this->date} {$this->end_time}", config('recordings.timezone'))->isPast()) {
                $validator->errors()->add('date', 'This time has already passed. Please choose a later one.');
            }

            // Whoever is already invited may stay, even if they were made inactive since.
            $invited = $this->route('meeting')?->teachers()->pluck('teachers.id') ?? collect();
            $allowed = Teacher::active()->whereNotNull('user_id')->pluck('id')->merge($invited);
            if (collect($this->teacher_ids)->map(fn ($id) => (int) $id)->diff($allowed)->isNotEmpty()) {
                $validator->errors()->add('teacher_ids', 'Only active teachers with a portal login can be invited.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'teacher_ids.required' => 'Please choose at least one teacher.',
            'end_time.after' => 'The meeting must end after it starts.',
        ];
    }
}
