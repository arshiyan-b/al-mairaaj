@extends('admin.layout.app')
@php
    $instant ??= false;
    $heading = $meeting ? 'Edit meeting' : ($instant ? 'Start a meeting now' : 'New teacher meeting');
@endphp
@section('title', $heading)
@include('scripts.disable_submit_button')
@section('content')
    @php $picked = collect(old('teacher_ids', $invited))->map(fn ($id) => (int) $id); @endphp
    <div class="container">
        @include('admin.layout.alerts')
        <form action="{{ $meeting ? route('admin.meetings.update', $meeting) : route($instant ? 'admin.meetings.start.store' : 'admin.meetings.store') }}" method="POST">
            @csrf
            @if ($meeting)
                @method('PUT')
            @endif
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header"><h2>{{ $heading }}</h2></div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label for="title" class="form-label">Title</label>
                                <input type="text" name="title" id="title" class="form-control" maxlength="150" required value="{{ old('title', $meeting?->title ?? ($instant ? 'Quick meeting' : '')) }}">
                            </div>
                            @if ($instant)
                                <div class="mb-3">
                                    <label for="minutes" class="form-label">How long</label>
                                    <select name="minutes" id="minutes" class="form-select">
                                        @foreach (\App\Http\Requests\StartTeacherMeetingRequest::MINUTES as $minutes)
                                            <option value="{{ $minutes }}" @selected((int) old('minutes', 60) === $minutes)>{{ $minutes }} minutes</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">The room stays open {{ \App\Models\TeacherMeeting::OPEN_MINUTES }} minutes longer, in case you run over.</div>
                                </div>
                            @else
                                <div class="row g-3 mb-3">
                                    <div class="col-sm-4">
                                        <label for="date" class="form-label">Date</label>
                                        <input type="date" name="date" id="date" class="form-control" required
                                            min="{{ now(config('recordings.timezone'))->toDateString() }}" value="{{ old('date', $meeting?->localStart()->toDateString()) }}">
                                    </div>
                                    <div class="col-sm-4">
                                        <label for="start_time" class="form-label">Starts</label>
                                        <input type="time" name="start_time" id="start_time" class="form-control" required value="{{ old('start_time', $meeting?->localStart()->format('H:i')) }}">
                                    </div>
                                    <div class="col-sm-4">
                                        <label for="end_time" class="form-label">Ends</label>
                                        <input type="time" name="end_time" id="end_time" class="form-control" required value="{{ old('end_time', $meeting?->localEnd()->format('H:i')) }}">
                                    </div>
                                    <div class="form-text mt-1">Pakistan time.</div>
                                </div>
                            @endif
                            <div class="mb-3">
                                <label for="description" class="form-label">What it is about (optional)</label>
                                <textarea name="description" id="description" class="form-control" rows="4" maxlength="2000">{{ old('description', $meeting?->description) }}</textarea>
                            </div>
                            <p class="text-muted">
                                @if ($instant)
                                    You go straight into the meeting. The teachers you choose get an email and see it in their portal, where they can join.
                                    To record, open the three dots menu in the meeting and choose Start recording.
                                @else
                                    The meeting room is created for you. Teachers get an email and can join from their portal
                                    {{ \App\Models\TeacherMeeting::OPEN_MINUTES }} minutes before the start.
                                    {{ $meeting ? 'If you change the title or time, everyone invited is emailed again.' : '' }}
                                @endif
                            </p>
                            <button type="submit" class="btn btn-primary">{{ $meeting ? 'Save changes' : ($instant ? 'Start meeting' : 'Schedule and send') }}</button>
                            <a href="{{ route('admin.meetings.index') }}" class="btn btn-secondary">Back</a>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <h2>Teachers</h2>
                            <span class="badge bg-primary" id="pickedCount" aria-live="polite"></span>
                        </div>
                        <div class="card-body">
                            <input type="search" id="search" class="form-control mb-3" placeholder="Search name or email" aria-label="Search teachers">
                            <label class="mail-person mail-all">
                                <input type="checkbox" class="form-check-input" id="pickAll">
                                <span>Select all shown</span>
                            </label>
                            <div class="mail-people" id="people">
                                @forelse ($teachers as $teacher)
                                    <label class="mail-person" data-find="{{ mb_strtolower($teacher->name.' '.$teacher->contactEmail()) }}">
                                        <input type="checkbox" class="form-check-input" name="teacher_ids[]" value="{{ $teacher->id }}" @checked($picked->contains($teacher->id))>
                                        <span class="who">{{ $teacher->name }}<small>{{ $teacher->contactEmail() ?: 'No email address' }}</small></span>
                                    </label>
                                @empty
                                    <p class="text-muted text-center my-4">No active teacher has a portal login yet.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const rows = [...document.querySelectorAll('#people .mail-person')];
            const all = document.getElementById('pickAll');
            const box = (row) => row.querySelector('input');
            const refresh = () => {
                const shown = rows.filter((row) => !row.hidden);
                const picked = shown.filter((row) => box(row).checked).length;
                all.checked = shown.length > 0 && picked === shown.length;
                all.indeterminate = picked > 0 && picked < shown.length;
                document.getElementById('pickedCount').textContent = rows.filter((row) => box(row).checked).length + ' selected';
            };
            document.getElementById('search').addEventListener('input', (event) => {
                const text = event.target.value.trim().toLowerCase();
                rows.forEach((row) => { row.hidden = !row.dataset.find.includes(text); });
                refresh();
            });
            all.addEventListener('change', () => {
                rows.filter((row) => !row.hidden).forEach((row) => { box(row).checked = all.checked; });
                refresh();
            });
            document.getElementById('people').addEventListener('change', refresh);
            refresh();
        });
    </script>
@endpush
