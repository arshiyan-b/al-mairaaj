@extends('admin.layout.app')
@section('title', 'Meeting recordings')
@include('scripts.disable_submit_button')
@section('content')
    <div class="container">
        @include('admin.layout.alerts')
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h2>{{ $meeting->title }}</h2>
                <a href="{{ route('admin.meetings.index') }}" class="btn btn-secondary">Back</a>
            </div>
            <div class="card-body">
                <p class="text-muted">{{ $meeting->when() }}. Only admins can watch these.</p>
                @forelse ($meeting->recordings as $recording)
                    <div class="mb-4">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <div class="fw-semibold text-break">
                                {{ $recording->title }}
                                <span class="small text-muted fw-normal">{{ \Illuminate\Support\Number::fileSize($recording->file_size) }}</span>
                            </div>
                            <div>
                                <a href="{{ route('admin.meetings.recordings.stream', $recording) }}" download="{{ $recording->original_filename }}" class="btn btn-sm btn-outline-primary">Download</a>
                                <form action="{{ route('admin.meetings.recordings.destroy', $recording) }}" method="POST" class="d-inline"
                                    onsubmit="return confirm(this.dataset.question)"
                                    data-question="Delete &quot;{{ $recording->title }}&quot;? This can't be undone.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            </div>
                        </div>
                        <video src="{{ route('admin.meetings.recordings.stream', $recording) }}" controls playsinline preload="metadata"
                            class="w-100 rounded bg-black" style="width:100%; max-width:900px; aspect-ratio:16/9;"></video>
                    </div>
                @empty
                    <p class="mb-0">No recording yet. While you are in the meeting, open the three dots menu and choose Start recording. The video appears here a few minutes after the recording stops.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
