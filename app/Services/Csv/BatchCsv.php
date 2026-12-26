<?php

namespace App\Services\Csv;

use App\Http\Requests\SaveBatchRequest;
use App\Models\Batch;
use App\Models\CurriculumSubject;
use App\Models\Grade;
use App\Models\Teacher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BatchCsv
{
    public const REQUIRED = ['title', 'classes', 'teacher', 'total_classes', 'start_date', 'end_date'];
    public const OPTIONAL = ['price', 'charge_per', 'description'];

    private Collection $subjects;
    private Collection $teachers;

    public function __construct(private Grade $grade)
    {
        $this->subjects = CurriculumSubject::with('grade.board')->get()->filter(fn ($s) => $s->grade?->board);
        $this->teachers = Teacher::active()->with(['allowed_classes', 'user:id,email'])->whereHas('allowed_classes')->orderBy('name')->get();
    }

    /**
     * Turn the rows into batches ready to save, each with its own errors.
     */
    public function check(array $rows): array
    {
        $seen = [];

        return collect($rows)->map(function ($row) use (&$seen) {
            $errors = [];
            $subjects = $this->findClasses($row['classes'], $errors);
            $teacher = $this->findTeacher($row['teacher'], $errors);

            $data = [
                'title' => $row['title'],
                'curriculum_subject_ids' => $subjects->modelKeys(),
                'teacher_id' => $teacher?->id,
                'price' => $row['price'] === '' ? null : CsvFile::amount($row['price']),
                'charge_per' => strtolower($row['charge_per'] ?? '') ?: 'class',
                'total_classes' => $row['total_classes'],
                'start_date' => CsvFile::date($row['start_date']),
                'end_date' => CsvFile::date($row['end_date']),
                'description' => $row['description'] ?: null,
            ];

            $rules = SaveBatchRequest::rulesFor($data);
            foreach (['start_date', 'end_date'] as $field) {
                $rules[$field][array_search('date', $rules[$field], true)] = 'date_format:Y-m-d';
            }
            // Comparing with a start date that can't be read would only confuse.
            if (Validator::make($data, ['start_date' => 'required|date_format:Y-m-d'])->fails()) {
                $rules['end_date'] = ['required', 'date_format:Y-m-d'];
            }
            // Names that weren't found are already reported, with more detail.
            if ($errors) {
                unset($rules['teacher_id'], $rules['curriculum_subject_ids'], $rules['curriculum_subject_ids.*']);
            }

            $errors = [...$errors, ...Validator::make($data, $rules, [
                ...SaveBatchRequest::messageTexts(),
                'end_date.after_or_equal' => 'The end date is before the start date.',
                'date_format' => 'The :attribute should look like 2027-01-31.',
            ])->errors()->all()];

            if (! $errors && ! $subjects->contains('grade_id', $this->grade->id)) {
                $errors[] = "At least one class must be {$this->grade->board->name} - {$this->grade->name}. Upload other batches from their own grade's page.";
            }

            $key = CsvFile::key($data['title'])."|{$data['teacher_id']}|{$data['start_date']}";
            if (! $errors && (isset($seen[$key]) || $this->exists($data))) {
                $errors[] = isset($seen[$key])
                    ? "This is the same batch as row {$seen[$key]}."
                    : 'This teacher already has a batch with this title and start date.';
            }
            $seen[$key] ??= $row['line'];

            return ['line' => $row['line'], 'data' => $data, 'errors' => $errors, 'show' => [
                'Title' => $data['title'],
                'Classes' => $subjects->isEmpty() ? $row['classes'] : $subjects->map->class_name->join(', '),
                'Teacher' => $teacher?->name ?? $row['teacher'],
                'Price' => $data['price'] ?? '-',
                'Students pay' => ['class' => 'For each class', 'batch' => 'Once for the batch'][$data['charge_per']] ?? $data['charge_per'],
                'Total classes' => $data['total_classes'],
                'Start date' => $data['start_date'],
                'End date' => $data['end_date'],
            ]];
        })->values()->all();
    }

    public function import(array $checked): int
    {
        DB::transaction(function () use ($checked) {
            foreach ($checked as $row) {
                Batch::createForClasses(
                    collect($row['data'])->except('curriculum_subject_ids')->all(),
                    $row['data']['curriculum_subject_ids'],
                    $this->grade->id
                );
            }
        });

        return count($checked);
    }

    /** Example rows built from real classes and teachers, so the file uploads as it is. */
    public function demoRows(): array
    {
        $start = now()->addMonth()->startOfMonth();
        $here = $this->subjects->where('grade_id', $this->grade->id);
        $rows = [];

        foreach ($this->teachers as $teacher) {
            $allowed = $teacher->allowedCurriculumSubjectIds();
            $own = $here->first(fn ($s) => in_array($s->id, $allowed));
            if (! $own) {
                continue;
            }
            // A second class from another grade shows how to combine them.
            $other = $this->subjects->first(fn ($s) => $s->grade_id !== $own->grade_id && in_array($s->id, $allowed)
                && CsvFile::key($s->name) === CsvFile::key($own->name));

            $rows[] = [
                "{$own->name} batch ".(count($rows) + 1),
                collect([$own, $other])->filter()->map->class_name->join('; '),
                $teacher->name, 5000, 'batch', 24,
                $start->format('Y-m-d'), $start->copy()->addMonths(3)->format('Y-m-d'),
                'Covers the full syllabus',
            ];
            if (count($rows) === 3) {
                break;
            }
        }

        return $rows ?: [[
            'Physics batch 1', $here->first()?->class_name ?? 'CAIE - O Level: 5054 - Physics', 'Teacher name', 5000, 'batch', 24,
            $start->format('Y-m-d'), $start->copy()->addMonths(3)->format('Y-m-d'), 'Covers the full syllabus',
        ]];
    }

    private function exists(array $data): bool
    {
        return Batch::where('teacher_id', $data['teacher_id'])
            ->where('title', $data['title'])
            ->whereDate('start_date', $data['start_date'])
            ->exists();
    }

    /** Classes are separated by ";" and named in full, or by code or name if that is clear enough. */
    private function findClasses(string $text, array &$errors): Collection
    {
        $found = $this->subjects->take(0);

        foreach (array_filter(array_map('trim', explode(';', $text))) as $name) {
            $key = CsvFile::key($name);
            $matches = $this->subjects->filter(fn ($s) => CsvFile::key($s->class_name) === $key);

            if ($matches->isEmpty()) {
                $matches = $this->subjects->filter(fn ($s) => in_array($key, array_map([CsvFile::class, 'key'], [
                    $s->code, $s->name, $s->complete_name, "{$s->grade->board->name} {$s->grade->name} {$s->name}", "{$s->grade->board->name} {$s->grade->name} {$s->code}",
                ]), true));
                $here = $matches->where('grade_id', $this->grade->id);
                $matches = $here->count() === 1 ? $here : $matches;
            }

            if ($matches->count() === 1) {
                $found->push($matches->first());
            } elseif ($matches->isEmpty()) {
                $errors[] = "No class called \"{$name}\". Copy the name from the list on the upload form.";
            } else {
                $errors[] = "\"{$name}\" could be ".$matches->map->class_name->join(' or ').'. Please use the full name.';
            }
        }

        return $found->unique('id')->values();
    }

    private function findTeacher(string $text, array &$errors): ?Teacher
    {
        if ($text === '') {
            $errors[] = 'The teacher is missing.';

            return null;
        }

        $key = CsvFile::key($text);
        $matches = $this->teachers->filter(fn ($t) => in_array($key, [CsvFile::key($t->name), CsvFile::key($t->user?->email)], true));

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $errors[] = $matches->isEmpty()
            ? "No active teacher called \"{$text}\" has any classes assigned."
            : "There is more than one teacher called \"{$text}\". Use the teacher's email address instead.";

        return null;
    }
}
