@extends('admin.layout.app')

@section('title')
    Edit book
@endsection

@include('scripts.disable_submit_button')

@section('content')

<div class="container">

    @include('admin.layout.alerts')

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h2>{{ $book->name }}</h2>
            <a href="{{ route('admin.books.index') }}" class="btn btn-sm btn-secondary">Back to books</a>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.books.update', ['book' => $book->id]) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                {{-- The board follows from the chosen grade --}}
                <input type="hidden" name="board_id" id="board_id">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name" class="form-label">Book name</label>
                        <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $book->name) }}" required>
                    </div>

                    <div class="col-md-6">
                        <label for="grade_id" class="form-label">Grade</label>
                        <select name="grade_id" id="grade_id" class="form-select" required>
                            @foreach ($grades as $grade)
                                <option value="{{ $grade->id }}" data-board="{{ $grade->board_id }}" @selected(old('grade_id', $book->grade_id) == $grade->id)>
                                    {{ $grade->board->name }} - {{ $grade->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="curriculum_subject_id" class="form-label">Subject</label>
                        <select name="curriculum_subject_id" id="curriculum_subject_id" class="form-select" required>
                            <option value="">Select subject</option>
                            @foreach ($curriculum_subjects as $subject)
                                <option value="{{ $subject->id }}" data-grade="{{ $subject->grade_id }}" @selected(old('curriculum_subject_id', $book->curriculum_subject_id) == $subject->id)>
                                    {{ $subject->complete_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="file" class="form-label">Replace PDF (optional)</label>
                        <input type="file" name="file" id="file" class="form-control" accept=".pdf">
                        <small class="text-muted">Leave empty to keep the current file.</small>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary mt-4">Save changes</button>
            </form>
        </div>
    </div>
</div>

<script>
    const gradeSelect = document.getElementById('grade_id');
    const subjectSelect = document.getElementById('curriculum_subject_id');

    function syncToGrade() {
        document.getElementById('board_id').value = gradeSelect.selectedOptions[0]?.dataset.board ?? '';
        for (const option of subjectSelect.options) {
            const mismatch = option.value !== '' && option.dataset.grade !== gradeSelect.value;
            option.hidden = option.disabled = mismatch;
            if (mismatch && option.selected) subjectSelect.value = '';
        }
    }

    gradeSelect.addEventListener('change', syncToGrade);
    syncToGrade();
</script>

@endsection
