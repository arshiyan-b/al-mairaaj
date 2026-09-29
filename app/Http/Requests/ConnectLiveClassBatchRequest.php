<?php

namespace App\Http\Requests;

use App\Models\Batch;
use App\Models\LiveClass;
use Illuminate\Foundation\Http\FormRequest;

class ConnectLiveClassBatchRequest extends FormRequest
{
    public const MAX_BATCHES = 2;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'batch_id' => [
                'required',
                'exists:batches,id',
                function ($attribute, $value, $fail) {
                    $liveClass = LiveClass::with('batches')->find($this->route('live_class'));
                    $batch = Batch::find($value);

                    if (! $liveClass || ! $batch) {
                        return;
                    }

                    if ($liveClass->batches->contains('id', $batch->id)) {
                        $fail('This live class is already connected to that batch.');
                    } elseif ($liveClass->batches->count() >= self::MAX_BATCHES) {
                        $fail('A live class can be connected to at most ' . self::MAX_BATCHES . ' batches.');
                    } elseif ($liveClass->teacher && $liveClass->teacher->id !== $batch->teacher_id) {
                        $fail('The batch must have the same teacher as this live class.');
                    }
                },
            ],
        ];
    }
}
