<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Grade;
use App\Services\Csv\BatchCsv;
use App\Services\Csv\CsvFile;
use App\Services\Csv\LiveClassCsv;
use App\Services\LiveClassesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Upload > preview > import. Nothing is saved until the admin has seen how
 * each row was understood, and a file with any mistake is not imported at all.
 */
class CsvImportController extends Controller
{
    public function batchDemo($board, $grade)
    {
        $grade = $this->grade($board, $grade);

        return CsvFile::download("batches-demo-{$board}-{$grade->slug}.csv", [
            'title', 'classes', 'teacher', 'price', 'charge_per', 'total_classes', 'start_date', 'end_date', 'description',
        ], (new BatchCsv($grade))->demoRows());
    }

    public function batchPreview(Request $request, $board, $grade)
    {
        $grade = $this->grade($board, $grade);

        return $this->batchTable($grade, $this->upload($request, BatchCsv::REQUIRED, BatchCsv::OPTIONAL));
    }

    public function batchImport(Request $request, $board, $grade)
    {
        $grade = $this->grade($board, $grade);
        $rows = $this->previewed($request);
        $csv = new BatchCsv($grade);
        $checked = $csv->check($rows);

        // Something may have changed since the preview, e.g. a teacher's classes.
        if ($this->hasErrors($checked)) {
            return $this->batchTable($grade, $rows);
        }

        $count = $csv->import($checked);

        return redirect()->route('admin.live_class_batches.index', [$board, $grade->slug])
            ->with('success', $count.' '.str('batch')->plural($count).' created from your file.');
    }

    public function classDemo($board, $grade, $batch)
    {
        $batch = $this->batch($this->grade($board, $grade), $batch);

        return CsvFile::download('live-classes-demo.csv', [
            'title', 'class_date', 'start_time', 'end_time', 'price', 'meeting_provider', 'meeting_link', 'meeting_id', 'meeting_password', 'status', 'description',
        ], (new LiveClassCsv($batch))->demoRows());
    }

    public function classPreview(Request $request, $board, $grade, $batch)
    {
        $grade = $this->grade($board, $grade);

        return $this->classTable($grade, $this->batch($grade, $batch), $this->upload($request, LiveClassCsv::REQUIRED, LiveClassCsv::OPTIONAL));
    }

    public function classImport(Request $request, LiveClassesService $classes, $board, $grade, $batch)
    {
        $grade = $this->grade($board, $grade);
        $batch = $this->batch($grade, $batch);
        $rows = $this->previewed($request);
        $csv = new LiveClassCsv($batch);
        $checked = $csv->check($rows);

        if ($this->hasErrors($checked)) {
            return $this->classTable($grade, $batch, $rows);
        }

        $count = $csv->import($checked, $classes);

        return redirect()->route('admin.live_class_batches.show', [$board, $grade->slug, $batch->id])
            ->with('success', $count.' live '.str('class')->plural($count).' added from your file.');
    }

    private function batchTable(Grade $grade, array $rows)
    {
        $place = [$grade->board->slug, $grade->slug];

        return $this->table('batch', "Batches for {$grade->board->name} - {$grade->name}", (new BatchCsv($grade))->check($rows), $rows,
            route('admin.csv.batches.import', $place), route('admin.live_class_batches.index', $place));
    }

    private function classTable(Grade $grade, Batch $batch, array $rows)
    {
        $place = [$grade->board->slug, $grade->slug, $batch->id];

        return $this->table('live class', "Live classes for {$batch->title}", (new LiveClassCsv($batch))->check($rows), $rows,
            route('admin.csv.classes.import', $place), route('admin.live_class_batches.show', $place));
    }

    private function table(string $noun, string $heading, array $checked, array $rows, string $importUrl, string $backUrl)
    {
        return view('admin.csv_preview', [
            'noun' => $noun,
            'heading' => $heading,
            'rows' => $checked,
            'badRows' => count(array_filter($checked, fn ($row) => $row['errors'])),
            // The rows travel with the page, encrypted so they can't be altered.
            'payload' => Crypt::encryptString(json_encode($rows)),
            'importUrl' => $importUrl,
            'backUrl' => $backUrl,
        ]);
    }

    private function upload(Request $request, array $required, array $optional): array
    {
        $request->validateWithBag('csv', ['csv' => ['required', 'file', 'max:1024']], [
            'csv.required' => 'Choose a CSV file first.',
            'csv.uploaded' => 'The file did not upload. It may be larger than 1 MB.',
            'csv.max' => 'The file must be smaller than 1 MB.',
        ]);

        $rows = CsvFile::rows($request->file('csv')->get(), $required, $optional);

        return collect($rows)->map(fn ($row, $line) => $row + ['line' => $line])->values()->all();
    }

    private function previewed(Request $request): array
    {
        $request->validate(['rows' => 'required|string']);

        return json_decode(Crypt::decryptString($request->input('rows')), true);
    }

    private function hasErrors(array $checked): bool
    {
        return collect($checked)->contains(fn ($row) => $row['errors'] !== []);
    }

    private function grade(string $board, string $grade): Grade
    {
        return Grade::with('board')->where('slug', $grade)
            ->whereHas('board', fn ($query) => $query->where('slug', $board))
            ->firstOrFail();
    }

    private function batch(Grade $grade, $id): Batch
    {
        return Batch::forGrade($grade->id)->findOrFail($id);
    }
}
