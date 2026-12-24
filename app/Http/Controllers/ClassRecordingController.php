<?php

namespace App\Http\Controllers;

use App\Models\ClassRecording;
use App\Models\LiveClass;
use App\Services\ClassRecordingService;
use Illuminate\Http\Request;

class ClassRecordingController extends Controller
{
    public function __construct(private ClassRecordingService $recordings) {}

    /** For the teacher, admin and enrolled students alike. */
    public function index(Request $request, LiveClass $liveClass)
    {
        abort_unless($this->recordings->canWatch($request->user(), $liveClass), 403, 'Only students enrolled in this class can watch its recording.');

        $canManage = $this->recordings->canManage($request->user(), $liveClass);

        return response()->json([
            'live_class' => [
                'id' => $liveClass->id,
                'title' => $liveClass->title,
                'date' => $liveClass->formatted_class_date,
                'teacher' => $liveClass->teacher?->name,
                'batch_id' => $liveClass->batch?->id,
                'batches' => $liveClass->batches->pluck('title'),
            ],
            'recordings' => $liveClass->recordings()->ready()->with('uploader:id,name')->orderBy('id')->get()
                ->map(fn ($recording) => $this->data($recording) + ($canManage ? [
                    'filename' => $recording->original_filename,
                    'uploaded_by' => $recording->uploader?->name,
                ] : [])),
        ] + ($canManage ? [
            'can_upload' => $liveClass->hasEnded(),
            'canceled' => $liveClass->status === 'canceled',
            'max_bytes' => config('recordings.max_bytes'),
        ] : []));
    }

    public function start(Request $request, LiveClass $liveClass)
    {
        $this->authorizeManage($request, $liveClass);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'filename' => 'required|string|max:255',
            'size' => ['required', 'integer', 'min:1', 'max:'.config('recordings.max_bytes')],
        ], [
            'title.required' => 'Give the recording a title.',
            'size.min' => 'This file is empty.',
            'size.max' => 'The recording can be up to '.(config('recordings.max_bytes') / 1024 ** 3).' GB.',
        ]);

        $recording = $this->recordings->start($liveClass, $request->user(), $data);

        return response()->json([
            'id' => $recording->id,
            'received' => $this->recordings->received($recording),
            'chunk_bytes' => $this->recordings->chunkBytes(),
        ]);
    }

    /** One piece of the video as the raw request body. */
    public function chunk(Request $request, ClassRecording $recording)
    {
        $this->authorizeManage($request, $recording->liveClass);
        abort_unless($recording->uploaded_by === $request->user()->id, 403);

        if ($recording->status === 'uploading') {
            $received = $this->recordings->append($recording, $request->getContent(true), (int) $request->header('X-Upload-Offset'));
        }

        return response()->json([
            'received' => $received ?? (int) $recording->file_size,
            'done' => $recording->status === 'ready',
        ]);
    }

    public function destroy(Request $request, ClassRecording $recording)
    {
        $this->authorizeManage($request, $recording->liveClass);

        $recording->delete();

        return response()->json(['message' => 'Recording deleted.']);
    }

    /** BinaryFileResponse answers Range requests, so skipping ahead works. */
    public function stream(Request $request, ClassRecording $recording)
    {
        abort_unless($recording->status === 'ready', 404);
        abort_unless($this->recordings->canWatch($request->user(), $recording->liveClass), 403);

        $disk = ClassRecording::disk();
        abort_unless($disk->exists($recording->path), 404);

        return response()->file($disk->path($recording->path), [
            'Content-Type' => $recording->mime_type,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeManage(Request $request, LiveClass $liveClass): void
    {
        abort_unless($this->recordings->canManage($request->user(), $liveClass), 403, 'Only this class\'s teacher or an admin can do that.');
    }

    private function data(ClassRecording $recording): array
    {
        return [
            'id' => $recording->id,
            'title' => $recording->title,
            'file_size' => $recording->file_size,
            'uploaded_at' => $recording->created_at->timezone(config('recordings.timezone'))->format('d M Y'),
            'stream_url' => route('class_recordings.stream', $recording, false),
        ];
    }
}
