<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BatchMaterial;
use App\Models\LiveClass;
use App\Services\BatchMaterialService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BatchMaterialController extends Controller
{
    public function __construct(private BatchMaterialService $materials) {}

    /** For the teacher, admin and enrolled students alike. */
    public function index(Request $request, Batch $batch)
    {
        return $this->list($request, $batch);
    }

    public function classIndex(Request $request, LiveClass $liveClass)
    {
        return $this->list($request, $liveClass);
    }

    private function list(Request $request, Batch|LiveClass $owner)
    {
        $kind = $owner instanceof LiveClass ? 'class' : 'batch';
        abort_unless($this->materials->canView($request->user(), $owner), 403, "Only students enrolled in this {$kind} can see its materials.");

        $canManage = $this->materials->canManage($request->user(), $owner);

        return response()->json([
            'materials' => $owner->materials()->ready()->latest('id')
                ->when($canManage, fn ($q) => $q->with('uploader:id,name'))
                ->get()
                ->map(fn ($material) => [
                    'id' => $material->id,
                    'type' => $material->type,
                    'title' => $material->title,
                    'extension' => $material->extension,
                    'file_size' => $material->file_size,
                    'uploaded_at' => $material->created_at->timezone(config('recordings.timezone'))->format('d M Y'),
                    'url' => route('batch_materials.file', $material, false),
                    'viewable' => $this->materials->isViewable($material),
                ] + ($canManage ? ['uploaded_by' => $material->uploader?->name] : [])),
        ] + ($canManage ? [
            'accept' => '.'.implode(',.', BatchMaterialService::extensions()),
            'video_extensions' => BatchMaterialService::VIDEOS,
            'max_bytes' => [
                'video' => config('recordings.max_bytes'),
                'document' => config('recordings.document_max_bytes'),
            ],
        ] : []));
    }

    public function start(Request $request, Batch $batch)
    {
        return $this->begin($request, $batch);
    }

    public function classStart(Request $request, LiveClass $liveClass)
    {
        return $this->begin($request, $liveClass);
    }

    private function begin(Request $request, Batch|LiveClass $owner)
    {
        $this->authorizeManage($request, $owner);

        $material = $this->materials->start($owner, $request->user(), $request->validate([
            'title' => 'required|string|max:255',
            'filename' => 'required|string|max:255',
            'size' => ['required', 'integer', 'min:1', 'max:'.config('recordings.max_bytes')],
        ], [
            'title.required' => 'Give the file a title.',
            'size.min' => 'This file is empty.',
            'size.max' => 'A video can be up to '.(config('recordings.max_bytes') / 1024 ** 3).' GB.',
        ]));

        return response()->json([
            'id' => $material->id,
            'received' => $this->materials->received($material),
            'chunk_bytes' => $this->materials->chunkBytes(),
        ]);
    }

    /** One piece of the file as the raw request body. */
    public function chunk(Request $request, BatchMaterial $material)
    {
        $this->authorizeManage($request, $material->owner());
        abort_unless($material->uploaded_by === $request->user()->id, 403);

        if ($material->status === 'uploading') {
            $received = $this->materials->append($material, $request->getContent(true), (int) $request->header('X-Upload-Offset'));
        }

        return response()->json([
            'received' => $received ?? (int) $material->file_size,
            'done' => $material->status === 'ready',
        ]);
    }

    public function destroy(Request $request, BatchMaterial $material)
    {
        $this->authorizeManage($request, $material->owner());

        $material->delete();

        return response()->json(['message' => 'File deleted.']);
    }

    /** Videos and pictures play in the page, PDFs open in the browser, the rest downloads. */
    public function file(Request $request, BatchMaterial $material)
    {
        abort_unless($material->status === 'ready', 404);
        abort_unless($this->materials->canView($request->user(), $material->owner()), 403);

        $disk = BatchMaterial::disk();
        abort_unless($disk->exists($material->path), 404);

        $headers = [
            'Content-Type' => $material->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($material->type === 'video') {
            return response()->file($disk->path($material->path), $headers + ['Content-Disposition' => 'inline']);
        }

        // Saved under its title, without characters file names can't have.
        $name = trim(preg_replace('/[\s\/\\\\:*?"<>|%\x00-\x1F]+/', ' ', $material->title)) ?: 'document';
        $name = Str::finish($name, '.'.$material->extension);
        $inline = $this->materials->isViewable($material) && ! $request->boolean('download');

        return response()->download($disk->path($material->path), $name, $headers, $inline ? 'inline' : 'attachment');
    }

    private function authorizeManage(Request $request, Batch|LiveClass $owner): void
    {
        abort_unless($this->materials->canManage($request->user(), $owner), 403, 'Only its teacher or an admin can do that.');
    }
}
