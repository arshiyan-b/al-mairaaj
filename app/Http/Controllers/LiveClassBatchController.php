<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\CurriculumSubject;
use App\Models\Teacher;
use App\Models\Board;
use App\Models\Grade;

use App\Http\Requests\SaveBatchRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;


class LiveClassBatchController extends Controller
{
    public function index($board, $grade)
    {
        $grade = Grade::where('slug', $grade)->whereHas('board', function ($query) use ($board) {
            $query->where('slug', $board);
        })->firstOrFail();
        $board = Board::where('slug', $board)->firstOrFail();

        $teachers = Teacher::active()->with('allowed_classes')->whereHas('allowed_classes')->orderBy('name')->get();
        $subjectGroups = $this->subjectGroups($grade);

        $batches = Batch::forGrade($grade->id)
            ->with(['teacher', 'curriculumSubjects'])
            ->get();

        return view('admin.live_class_batches.index', compact('board', 'grade', 'subjectGroups', 'teachers', 'batches'));
    }

    public function store(SaveBatchRequest $request, $board, $grade)
    {
        $grade = Grade::where('slug', $grade)
            ->whereHas('board', function ($query) use ($board) {
                $query->where('slug', $board);
            })->firstOrFail();

        $data = $request->validated();
        $batch = Batch::createForClasses(
            collect($data)->except('curriculum_subject_ids')->all(),
            $data['curriculum_subject_ids'],
            $grade->id
        );

        if (! $batch) {
            throw ValidationException::withMessages([
                'curriculum_subject_ids' => "Select at least one {$grade->name} class, or create this batch from another grade's page.",
            ]);
        }

        return redirect()->route('admin.live_class_batches.index', [
                'board' => $board,
                'grade' => $grade->slug,
            ])
            ->with('success', 'Batch created successfully.');
    }

    public function show($board, $grade, $batch)
    {
        $grade = Grade::where('slug', $grade)
            ->whereHas('board', function ($query) use ($board) {
                $query->where('slug', $board);
            })->firstOrFail();
        $board = Board::where('slug', $board)->firstOrFail();

        $batch = Batch::where('id', $batch)
            ->forGrade($grade->id)
            ->with(['teacher', 'grade', 'curriculumSubjects', 'liveClasses'])
            ->firstOrFail();
        
        $live_classes = $batch->liveClasses()
            ->with('batches:id,title')
            ->withRecordingsCount()
            ->withMaterialsCount()
            ->orderBy('start_time')
            ->get();

        // Other batches of the same teacher a new live class can also be shared with.
        $shareable_batches = Batch::where('teacher_id', $batch->teacher_id)
            ->where('id', '!=', $batch->id)
            ->orderBy('title')
            ->get(['id', 'title']);

        return view('admin.live_class_batches.show', compact('board', 'grade', 'batch', 'live_classes', 'shareable_batches'));
    }

    public function edit($board, $grade, $batch)
    {
        $grade = Grade::where('slug', $grade)
            ->whereHas('board', function ($query) use ($board) {
                $query->where('slug', $board);
            })->firstOrFail();
        $board = Board::where('slug', $board)->firstOrFail();

        $batch = Batch::where('id', $batch)
            ->forGrade($grade->id)
            ->with(['teacher', 'grade', 'curriculumSubjects'])
            ->firstOrFail();

        $teachers = Teacher::with('allowed_classes')->whereHas('allowed_classes')
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $batch->teacher_id))
            ->orderBy('name')->get();
        $subjectGroups = $this->subjectGroups($grade);

        return view('admin.live_class_batches.edit', compact('board', 'grade', 'batch', 'subjectGroups', 'teachers'));
    }

    public function update(SaveBatchRequest $request, $board, $grade, $batch)
    {
        $grade = Grade::where('slug', $grade)
            ->whereHas('board', function ($query) use ($board) {
                $query->where('slug', $board);
            })->firstOrFail();

        $batch = Batch::where('id', $batch)
            ->forGrade($grade->id)
            ->firstOrFail();

        $data = $request->validated();

        // Switching would charge people twice, or give paid classes away.
        if (($data['charge_per'] ?? $batch->charge_per) !== $batch->charge_per && $batch->enrollments()->exists()) {
            throw ValidationException::withMessages(['charge_per' => "How students pay can't be changed because students have already joined."]);
        }

        DB::transaction(function () use ($batch, $data) {
            $batch->update(collect($data)->except('curriculum_subject_ids')->all());
            $batch->setClasses($data['curriculum_subject_ids']);
        });

        // The batch may no longer be for the grade it was opened from.
        $page = $batch->curriculumSubjects->firstWhere('grade_id', $grade->id)?->grade ?? $batch->load('grade.board')->grade;

        return redirect()->route('admin.live_class_batches.index', [
                'board' => $page->board->slug,
                'grade' => $page->slug,
            ])
            ->with('success', 'Batch updated successfully.');
    }

    public function destroy($board, $grade, $batch)
    {
        $grade = Grade::where('slug', $grade)
            ->whereHas('board', function ($query) use ($board) {
                $query->where('slug', $board);
            })->firstOrFail();

        $batch = Batch::where('id', $batch)
            ->forGrade($grade->id)
            ->firstOrFail();

        $batch->delete();

        return redirect()->route('admin.live_class_batches.index', [
                'board' => $board,
                'grade' => $grade->slug,
            ])
            ->with('success', 'Batch deleted successfully.');
    }

    /** All subjects grouped as "CAIE - O Level", the grade being viewed first. */
    private function subjectGroups(Grade $current)
    {
        return CurriculumSubject::with('grade.board')->orderBy('name')->get()
            ->filter(fn ($subject) => $subject->grade?->board)
            ->sortBy(fn ($subject) => [$subject->grade_id !== $current->id, $subject->grade->board_id, $subject->grade_id])
            ->groupBy(fn ($subject) => "{$subject->grade->board->name} - {$subject->grade->name}");
    }
}
