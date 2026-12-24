<?php

namespace App\Services\Csv;

use App\Http\Requests\StoreLiveClassRequest;
use App\Models\Batch;
use App\Services\LiveClassesService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class LiveClassCsv
{
    public const REQUIRED = ['title', 'class_date', 'start_time', 'end_time', 'price'];
    public const OPTIONAL = ['meeting_provider', 'meeting_link', 'meeting_id', 'meeting_password', 'status', 'description'];

    public function __construct(private Batch $batch) {}

    public function check(array $rows): array
    {
        $taken = $this->batch->liveClasses()->get()
            ->mapWithKeys(fn ($class) => [$class->class_date->format('Y-m-d').' '.$class->start_time->format('H:i') => "\"{$class->title}\""])
            ->all();

        return collect($rows)->map(function ($row) use (&$taken) {
            $data = [
                'batch_id' => $this->batch->id,
                'title' => $row['title'],
                'description' => $row['description'] ?: null,
                'meeting_provider' => strtolower($row['meeting_provider']) ?: 'jitsi',
                'meeting_link' => $row['meeting_link'] ?: null,
                'meeting_id' => $row['meeting_id'] ?: null,
                'meeting_password' => $row['meeting_password'] ?: null,
                'class_date' => CsvFile::date($row['class_date']),
                'start_time' => CsvFile::time($row['start_time']),
                'end_time' => CsvFile::time($row['end_time']),
                'duration' => null,
                'status' => str_replace('cancelled', 'canceled', strtolower($row['status'])) ?: 'scheduled',
                'price' => CsvFile::amount($row['price']),
            ];

            $rules = StoreLiveClassRequest::rulesFor($data);
            $rules['class_date'] = ['required', 'date_format:Y-m-d'];

            $errors = Validator::make($data, $rules, [
                ...StoreLiveClassRequest::messageTexts(),
                'class_date.date_format' => 'The class date should look like 2027-01-31.',
                'start_time.date_format' => 'The start time should look like 17:00 or 5:00 PM.',
                'end_time.date_format' => 'The end time should look like 18:00 or 6:00 PM.',
                'end_time.after' => 'The end time must be after the start time.',
                'meeting_provider.in' => 'The meeting provider must be jitsi or zoom.',
                'status.in' => 'The status must be scheduled, completed or canceled.',
            ])->errors()->all();

            if (! $errors) {
                $data['duration'] = (int) Carbon::parse($data['start_time'])->diffInMinutes(Carbon::parse($data['end_time']));

                $slot = "{$data['class_date']} {$data['start_time']}";
                if (isset($taken[$slot])) {
                    $errors[] = "This batch already has a class at that time: {$taken[$slot]}.";
                }
                $taken[$slot] ??= "row {$row['line']}";
            }

            return ['line' => $row['line'], 'data' => $data, 'errors' => $errors, 'show' => [
                'Title' => $data['title'],
                'Class date' => $data['class_date'],
                'Start' => $data['start_time'],
                'End' => $data['end_time'],
                'Price' => $data['price'],
                'Meeting' => ucfirst($data['meeting_provider']).($data['meeting_link'] ? " {$data['meeting_link']}" : ''),
                'Status' => ucfirst($data['status']),
            ]];
        })->values()->all();
    }

    public function import(array $checked, LiveClassesService $classes): int
    {
        DB::transaction(function () use ($checked, $classes) {
            foreach ($checked as $row) {
                $classes->create($row['data']);
            }
        });

        return count($checked);
    }

    /** One class a week from the start of the batch. */
    public function demoRows(): array
    {
        $first = Carbon::parse($this->batch->start_date ?? now());
        $first = $first->isPast() ? now()->addWeek() : $first;

        return collect(['Introduction', 'Chapter 1', 'Chapter 2'])->map(fn ($title, $week) => [
            $title, $first->copy()->addWeeks($week)->format('Y-m-d'), '17:00', '18:00', 300, 'jitsi', '', '', '', 'scheduled',
            $week === 0 ? 'What we will cover, and how classes work' : '',
        ])->all();
    }
}
