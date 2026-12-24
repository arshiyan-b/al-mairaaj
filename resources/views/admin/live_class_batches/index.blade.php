@extends('admin.layout.app')
@section('title')
    Live Classes for {{ $board->name }} - {{ $grade->name }}
@endsection
@include('scripts.table')
@include('scripts.disable_submit_button')
@section('content')

<div class="container">
    @include('admin.layout.alerts')
    <div class="card shadow">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <h4 class="mb-0">
                Live Classes for {{ $board->name }} - {{ $grade->name }}
            </h4>

            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#csvUploadModal">
                    <i class="bi bi-upload me-1"></i> Upload CSV
                </button>
                <button
                    type="button"
                    class="btn btn-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#createBatchModal">
                    <i class="bi bi-plus-lg me-1"></i> Create Batch
                </button>
            </div>
        </div>
        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered w-100 datatable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Teacher</th>
                            <th>Classes</th>
                            <th>Title</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($batches as $index => $batch)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $batch->teacher->name }}</td>
                                <td>
                                    @foreach ($batch->curriculumSubjects as $subject)
                                        <span class="badge bg-info mb-1">{{ $subject->class_name }}</span>
                                    @endforeach
                                </td>
                                <td>{{ $batch->title }}</td>
                                <td>{{ $batch->formatted_start_date }}</td>
                                <td>{{ $batch->formatted_end_date }}</td>
                                <td>@include('admin.partials.status', ['status' => $batch->status])</td>
                                <td>
                                    <a href="{{ route('admin.live_class_batches.show', ['board' => $board->slug, 'grade' => $grade->slug, 'batch' => $batch->id]) }}" class="btn btn-primary btn-sm">View</a>
                                    <a href="{{ route('admin.live_class_batches.edit', ['board' => $board->slug, 'grade' => $grade->slug, 'batch' => $batch->id]) }}" class="btn btn-warning btn-sm">Edit</a>
                                    <form action="{{ route('admin.live_class_batches.destroy', ['board' => $board->slug, 'grade' => $grade->slug, 'batch' => $batch->id]) }}" method="POST" style="display:inline-block;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this batch?')">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

            </div>

        </div>
    </div>
</div>

@include('admin.partials.csv_upload', [
    'title' => 'Create batches from a CSV file',
    'previewUrl' => route('admin.csv.batches.preview', [$board->slug, $grade->slug]),
    'demoUrl' => route('admin.csv.batches.demo', [$board->slug, $grade->slug]),
    'columns' => [
        'title' => [true, 'Name of the batch.'],
        'classes' => [true, "Which classes it is for. Separate several with a semicolon (;). At least one must be {$board->name} - {$grade->name}."],
        'teacher' => [true, "The teacher's name, or email address."],
        'price' => [false, 'Price of the batch, numbers only.'],
        'total_classes' => [true, 'How many live classes the batch has.'],
        'start_date' => [true, 'Like 2027-01-31. Dates like 31/01/2027 are read day first.'],
        'end_date' => [true, 'On or after the start date.'],
        'description' => [false, 'What the batch covers.'],
    ],
    'names' => [
        'Class names you can copy' => $subjectGroups->flatten()->map->class_name,
        'Teacher names you can copy' => $teachers->pluck('name'),
    ],
])

<div class="modal fade" id="createBatchModal" tabindex="-1" aria-labelledby="createBatchModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title" id="createBatchModalLabel">
                    Create Batch
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <form action="{{ route('admin.live_class_batches.store', [
                    'board' => $board->slug,
                    'grade' => $grade->slug
                ]) }}" method="POST">
                @csrf

                <div class="modal-body">

                    @include('admin.live_class_batches.partials.classes', [
                        'selectedSubjects' => array_map('intval', old('curriculum_subject_ids', [])),
                        'selectedTeacher' => old('teacher_id'),
                    ])

                    <div class="mb-3">
                        <label class="form-label">Batch Title</label>
                        <input type="text" name="title" class="form-control" value="{{ old('title') }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3">{{ old('description') }}</textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <label class="form-label">Price</label>
                            <input type="number" step="0.01" name="price" class="form-control" value="{{ old('price') }}">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Total Classes</label>
                            <input type="number" name="total_classes" class="form-control" value="{{ old('total_classes') }}" required>
                        </div>
                    </div>

                    <div class="row mt-3">
                        <div class="col-md-6">
                            <label class="form-label">Start Date</label>
                            <input type="date" name="start_date" class="form-control" value="{{ old('start_date') }}" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">End Date</label>
                            <input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}" required>
                        </div>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        Close
                    </button>

                    <button type="submit" class="btn btn-primary">
                        Create Batch
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>


@if ($errors->any())
    @push('scripts')
        <script>
            // Bring the form back with the entered values after a mistake.
            bootstrap.Modal.getOrCreateInstance('#createBatchModal').show();
        </script>
    @endpush
@endif

@endsection