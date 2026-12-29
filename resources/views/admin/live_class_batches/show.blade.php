@extends('admin.layout.app')
@section('title')
    Live Classes for {{ $board->name }} - {{ $grade->name }}
@endsection
@include('scripts.disable_submit_button')
@section('content')

<div class="container">
    @include('admin.layout.alerts')

    {{-- Batch info card --}}
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Batch Description</h5>
            <a href="#materials" class="btn btn-sm btn-secondary">Videos and documents</a>
        </div>
        <div class="card-body">
            <table class="table table-bordered table-sm mb-0">
                <tbody>
                    <tr>
                        <th class="w-25 text-muted">Title</th>
                        <td>{{ $batch->title }}</td>
                    </tr>
                    <tr>
                        <th class="text-muted">Status</th>
                        <td>
                            <span class="badge bg-{{ $batch->status === 'active' ? 'success' : 'secondary' }} text-capitalize">
                                {{ $batch->status }}
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <th class="text-muted">Classes</th>
                        <td>
                            @foreach ($batch->curriculumSubjects as $subject)
                                <span class="badge bg-info mb-1">{{ $subject->class_name }}</span>
                            @endforeach
                        </td>
                    </tr>
                    <tr>
                        <th class="text-muted">Teacher</th>
                        <td>{{ $batch->teacher->name }}</td>
                    </tr>
                    <tr>
                        <th class="text-muted">Price</th>
                        <td>{{ $batch->price }} ({{ $batch->coversClasses() ? 'paid once, all classes included' : 'joining is free, each class is paid for separately' }})</td>
                    </tr>
                    <tr>
                        <th class="text-muted">Total Classes</th>
                        <td>{{ $batch->total_classes }}</td>
                    </tr>
                    <tr>
                        <th class="text-muted">Start Date</th>
                        <td>{{ $batch->formatted_start_date }}</td>
                    </tr>
                    <tr>
                        <th class="text-muted">End Date</th>
                        <td>{{ $batch->formatted_end_date }}</td>
                    </tr>
                    <tr>
                        <th class="text-muted">Description</th>
                        <td>{{ $batch->description }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    @include('admin.live_class_batches.materials', ['owner' => "batches/{$batch->id}", 'kind' => 'batch'])

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Live Classes</h5>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-toggle="modal" data-bs-target="#csvUploadModal">
                    <i class="bi bi-upload me-1"></i> Upload CSV
                </button>
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addLiveClassModal">
                    Add Live Class
                </button>
            </div>
        </div>
        <div class="card-body mx-4">
            <div class="table-responsive">
                <table class="table table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Title</th>
                            <th>Description</th>
                            <th>Start Time</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($live_classes as $index => $liveClass)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>
                                    {{ $liveClass->title }}
                                    @if ($liveClass->is_free)
                                        <span class="badge bg-success ms-1">Free</span>
                                    @endif
                                    @foreach ($liveClass->batches->where('id', '!=', $batch->id) as $sharedBatch)
                                        <span class="badge bg-info text-dark ms-1">Shared with {{ $sharedBatch->title }}</span>
                                    @endforeach
                                </td>
                                <td>{{ $liveClass->description }}</td>
                                <td>{{ $liveClass->formatted_class_date }}</td>
                                <td>
                                    <span class="badge bg-{{ $liveClass->status === 'completed' ? 'success' : ($liveClass->status === 'live' ? 'danger' : 'secondary') }} text-capitalize">
                                        {{ $liveClass->status ?? 'scheduled' }}
                                    </span>
                                    @if ($liveClass->recordings_count || $liveClass->hasEnded())
                                        <a class="d-block small mt-1 text-nowrap" href="{{ route('admin.live_classes.index', $liveClass->id) }}#recordings">
                                            {{ $liveClass->recordings_count ? 'Recording uploaded' : 'Add recording' }}
                                        </a>
                                    @endif
                                    <a class="d-block small mt-1 text-nowrap" href="{{ route('admin.live_classes.index', $liveClass->id) }}#materials">
                                        {{ $liveClass->materials_count ? $liveClass->materials_count.' '.Str::plural('file', $liveClass->materials_count) : 'Add content' }}
                                    </a>
                                </td>
                                <td>
                                    <a href="{{ route('admin.live_classes.index', $liveClass->id) }}" class="btn btn-sm btn-outline-secondary">
                                        View
                                    </a>
                                    @include('admin.live_classes.free_button', ['class' => 'btn-sm'])
                                    @if ($liveClass->batches->count() >= 2)
                                        <button type="button" class="btn btn-sm btn-outline-primary" disabled title="Already connected to 2 batches">
                                            Connect Batch
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#connectBatchModal{{ $liveClass->id }}">
                                            Connect Batch
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted">
                                    No live classes found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

@include('admin.partials.csv_upload', [
    'title' => 'Add live classes from a CSV file',
    'previewUrl' => route('admin.csv.classes.preview', [$board->slug, $grade->slug, $batch->id]),
    'demoUrl' => route('admin.csv.classes.demo', [$board->slug, $grade->slug, $batch->id]),
    'columns' => [
        'title' => [true, 'Name of the class, for example its topic.'],
        'class_date' => [true, 'Like 2027-01-31. Dates like 31/01/2027 are read day first.'],
        'start_time' => [true, 'Like 17:00 or 5:00 PM.'],
        'end_time' => [true, 'After the start time, on the same day.'],
        'price' => [true, 'Price of the class in whole rupees.'],
        'meeting_provider' => [false, 'jitsi or zoom. Empty means jitsi.'],
        'meeting_link' => [false, 'Only for Zoom, where it is needed. Jitsi links are created for you.'],
        'meeting_id' => [false, 'Only for Zoom.'],
        'meeting_password' => [false, 'Only for Zoom.'],
        'status' => [false, 'scheduled, completed or canceled. Empty means scheduled.'],
        'description' => [false, 'What the class covers.'],
    ],
])

{{-- Connect a live class to another batch --}}
@foreach ($live_classes as $liveClass)
    @continue($liveClass->batches->count() >= 2)
    @php
        $connectableBatches = $shareable_batches->whereNotIn('id', $liveClass->batches->pluck('id'));
    @endphp
    <div class="modal fade" id="connectBatchModal{{ $liveClass->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('admin.live_classes.connect_batch', $liveClass->id) }}">
                    @csrf

                    <div class="modal-header">
                        <h5 class="modal-title">Connect "{{ $liveClass->title }}" to another batch</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        @if ($connectableBatches->isEmpty())
                            <p class="text-muted mb-0">This teacher has no other batch to connect this class to.</p>
                        @else
                            <label class="form-label">Batch</label>
                            <select name="batch_id" class="form-control" required>
                                <option value="" selected disabled>Select Batch</option>
                                @foreach ($connectableBatches as $connectableBatch)
                                    <option value="{{ $connectableBatch->id }}">{{ $connectableBatch->title }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Students of both batches will attend this same class.</div>
                        @endif
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        @if ($connectableBatches->isNotEmpty())
                            <button type="submit" class="btn btn-primary">Connect</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </div>
@endforeach

<div class="modal fade" id="addLiveClassModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('admin.live_classes.store') }}">
                @csrf
                <input type="hidden" name="batch_id" value="{{ $batch->id }}">

                <div class="modal-header">
                    <h5 class="modal-title">Add Live Class</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <div class="row mb-3">
                        <div class="col-md-8">
                            <label class="form-label">Title</label>
                            <input type="text" name="title" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Price</label>
                            <input type="number" name="price" class="form-control" @if ($batch->coversClasses()) value="0" @endif required>
                            @if ($batch->coversClasses())
                                <div class="form-text">Students in this batch don't pay this. It only applies if you share the class with a batch that charges for each class.</div>
                            @endif
                        </div>
                    </div>

                    <div class="form-check mb-3">
                        <input type="checkbox" name="is_free" value="1" class="form-check-input" id="liveClassFree">
                        <label class="form-check-label" for="liveClassFree">Free class</label>
                        <div class="form-text">Anyone can enroll without paying{{ $batch->coversClasses() ? ', even without buying the batch' : '' }}. The price is only used if you charge for the class later.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Also share with batch <span class="text-muted small">(optional)</span></label>
                        <select name="shared_batch_id" class="form-control">
                            <option value="">None - only this batch</option>
                            @foreach ($shareable_batches as $shareableBatch)
                                <option value="{{ $shareableBatch->id }}" @selected(old('shared_batch_id') == $shareableBatch->id)>
                                    {{ $shareableBatch->title }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Students of both batches will attend this same class.</div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Meeting Provider</label>
                            <select name="meeting_provider" id="meetingProvider" class="form-control" required>
                                <option value="" selected disabled>Select Provider</option>
                                <option value="zoom">Zoom</option>
                                <option value="jitsi">Jitsi</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-control" required>
                                <option value="scheduled" selected>Scheduled</option>
                                <option value="completed">Completed</option>
                                <option value="canceled">Canceled</option>
                            </select>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Class Date</label>
                            <input type="date" name="class_date" class="form-control" required>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Start Time</label>
                            <input type="time" name="start_time" class="form-control" id="liveClassStartTime" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">End Time</label>
                            <input type="time" name="end_time" class="form-control" id="liveClassEndTime" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Duration (mins)</label>
                            <input type="number" name="duration" class="form-control" id="liveClassDuration" min="1">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Meeting Link</label>
                        <input type="url" name="meeting_link" id="meetingLink" class="form-control" placeholder="https://...">
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Meeting ID</label>
                            <input type="text" name="meeting_id" id="meetingId" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Meeting Password</label>
                            <input type="text" name="meeting_password" id="meetingPassword" class="form-control">
                        </div>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success">Add</button>
                </div>

            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Duration auto-calculation logic
        const startInput = document.getElementById('liveClassStartTime');
        const endInput = document.getElementById('liveClassEndTime');
        const durationInput = document.getElementById('liveClassDuration');

        function updateDuration() {
            if (startInput.value && endInput.value) {
                const [sh, sm] = startInput.value.split(':').map(Number);
                const [eh, em] = endInput.value.split(':').map(Number);
                const diff = (eh * 60 + em) - (sh * 60 + sm);
                if (diff > 0) {
                    durationInput.value = diff;
                }
            }
        }

        startInput.addEventListener('change', updateDuration);
        endInput.addEventListener('change', updateDuration);

        // Disable meeting fields if Jitsi is selected
        const meetingProvider = document.getElementById('meetingProvider');
        const meetingLink = document.getElementById('meetingLink');
        const meetingId = document.getElementById('meetingId');
        const meetingPassword = document.getElementById('meetingPassword');

        function toggleMeetingFields() {
            const isJitsi = meetingProvider.value === 'jitsi';
            
            [meetingLink, meetingId, meetingPassword].forEach(field => {
                field.disabled = isJitsi;
                field.required = field === meetingLink && meetingProvider.value === 'zoom';
                if (isJitsi) {
                    field.value = ''; // Clears input value when disabled
                }   
            });
        }

        meetingProvider.addEventListener('change', toggleMeetingFields);
        toggleMeetingFields(); // Run on initial load
    });
</script>

@endsection