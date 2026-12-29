<?php

namespace App\Http\Requests;

use App\Models\Batch;
use Illuminate\Foundation\Http\FormRequest;

class StoreLiveClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::rulesFor($this->all());
    }

    /** Also used for each row of a CSV upload. */
    public static function rulesFor(array $data): array
    {
        return [
            'batch_id' => ['required', 'exists:batches,id'],

            // Optional second batch the class is shared with.
            'shared_batch_id' => [
                'nullable',
                'exists:batches,id',
                'different:batch_id',
                function ($attribute, $value, $fail) use ($data) {
                    $primary = Batch::find($data['batch_id'] ?? null);
                    $shared = Batch::find($value);

                    if ($primary && $shared && $primary->teacher_id !== $shared->teacher_id) {
                        $fail('The shared batch must have the same teacher as this batch.');
                    }
                },
            ],

            'title' => ['required', 'string', 'max:255'],
            'price' => ['required', 'integer', 'min:0'],
            'is_free' => ['sometimes', 'boolean'],

            'description' => [
                'nullable',
                'string',
            ],

            'meeting_provider' => [
                'required',
                'in:jitsi,zoom',
            ],

            // Jitsi rooms are created for us; a Zoom meeting is made in Zoom first.
            'meeting_link' => ['nullable', 'required_if:meeting_provider,zoom', 'url:http,https', 'max:255'],
            'meeting_id' => ['nullable', 'string', 'max:100'],
            'meeting_password' => ['nullable', 'string', 'max:50'],

            'class_date' => [
                'required',
                'date',
            ],

            'start_time' => [
                'required',
                'date_format:H:i',
            ],

            'end_time' => [
                'required',
                'date_format:H:i',
                'after:start_time',
            ],

            'duration' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'in:scheduled,completed,canceled'],
        ];
    }

    public function messages(): array
    {
        return self::messageTexts();
    }

    public static function messageTexts(): array
    {
        return [
            'meeting_link.required_if' => 'Zoom classes need their meeting link.',
        ];
    }
}
