<?php

namespace App\Http\Requests;

use App\Models\Teacher;
use Illuminate\Foundation\Http\FormRequest;

class SaveBatchRequest extends FormRequest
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
            'curriculum_subject_ids' => ['required', 'array', 'min:1'],
            'curriculum_subject_ids.*' => ['integer', 'distinct', 'exists:curriculum_subjects,id'],
            'teacher_id' => [
                'required',
                'exists:teachers,id',
                function ($attribute, $value, $fail) use ($data) {
                    $allowed = Teacher::find($value)?->allowedCurriculumSubjectIds() ?? [];

                    if (array_diff(array_map('intval', (array) ($data['curriculum_subject_ids'] ?? [])), $allowed)) {
                        $fail('This teacher is not assigned to every class you selected. Assign the class on the teacher\'s page first.');
                    }
                },
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'charge_per' => ['sometimes', 'in:class,batch'],
            'price' => ($data['charge_per'] ?? null) === 'batch' ? ['required', 'numeric', 'min:1'] : ['nullable', 'numeric', 'min:0'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'total_classes' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return self::messageTexts();
    }

    public static function messageTexts(): array
    {
        return [
            'curriculum_subject_ids.required' => 'Please select at least one class.',
            'charge_per.in' => 'How students pay must be "class" or "batch".',
            'price.required' => 'Enter the price students pay for the whole batch.',
            'price.min' => 'The price is too low.',
        ];
    }
}
