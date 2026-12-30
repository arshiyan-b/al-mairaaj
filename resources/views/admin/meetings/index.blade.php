@extends('admin.layout.app')
@section('title', 'Teacher meetings')
@include('scripts.table')
@include('scripts.disable_submit_button')
@section('content')
    <div class="container">
        @include('admin.layout.alerts')
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h2>Teacher meetings</h2>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('admin.meetings.start') }}" class="btn btn-primary">Start a meeting now</a>
                    <a href="{{ route('admin.meetings.create') }}" class="btn btn-outline-primary">Schedule a meeting</a>
                </div>
            </div>
            <div class="card-body">
                <table class="table datatable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Meeting</th>
                            <th>Time</th>
                            <th>Teachers</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($meetings as $meeting)
                            @php
                                $joined = $meeting->teachers->filter(fn ($teacher) => $teacher->pivot->joined_at);
                                $status = $meeting->isCanceled() ? 'canceled' : ($meeting->isOver() ? 'completed' : ($meeting->starts_at->isPast() ? 'active' : 'scheduled'));
                            @endphp
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td class="fw-semibold">{{ $meeting->title }}</td>
                                <td data-order="{{ $meeting->starts_at->timestamp }}">{{ $meeting->when() }}</td>
                                <td data-order="{{ $meeting->teachers->count() }}">
                                    <details>
                                        <summary>{{ $meeting->teachers->count() }} invited, {{ $joined->count() }} joined</summary>
                                        @foreach ($meeting->teachers as $teacher)
                                            <div class="small">
                                                {{ $teacher->name }}
                                                @if ($teacher->pivot->joined_at)
                                                    <span class="text-success">joined {{ \Carbon\Carbon::parse($teacher->pivot->joined_at, 'UTC')->setTimezone(config('recordings.timezone'))->format('g:i A') }}</span>
                                                @endif
                                            </div>
                                        @endforeach
                                    </details>
                                </td>
                                <td>@include('admin.partials.status', ['status' => $status])</td>
                                <td>
                                    @unless ($meeting->isCanceled() && ! $meeting->recordings_count)
                                        <a href="{{ route('admin.meetings.recordings', $meeting) }}" class="btn btn-sm btn-outline-primary">Recordings ({{ $meeting->recordings_count }})</a>
                                    @endunless
                                    @if ($meeting->isOpen())
                                        <a href="{{ route('admin.meetings.join', $meeting) }}" target="_blank" rel="noopener" class="btn btn-sm btn-primary">Join</a>
                                        <a href="{{ route('admin.meetings.edit', $meeting) }}" class="btn btn-sm btn-outline-primary">Edit</a>
                                        <form action="{{ route('admin.meetings.cancel', $meeting) }}" method="POST" class="d-inline"
                                            onsubmit="return confirm(this.dataset.question)"
                                            data-question="Cancel &quot;{{ $meeting->title }}&quot;? The invited teachers will be emailed.">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
