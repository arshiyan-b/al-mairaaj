@extends('admin.layout.app')
@php
    $one = Str::singular($audience);
    $labels = $audience === 'students' ? ['Verified', 'Not verified'] : ['Active', 'Inactive'];
@endphp
@section('title', "Email {$audience}")
@section('content')
    <div class="container">
        <div class="page-head">
            <div>
                <h1>Email {{ $audience }}</h1>
                <p>Tick who should get it, write the message, then send. Nobody sees who else received it.</p>
            </div>
        </div>

        <form id="emailForm" action="{{ route('admin.emails.send', $audience) }}" method="POST"
            data-one="{{ $one }}" data-many="{{ $audience }}" data-per-request="{{ $perRequest }}">
            @csrf
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <h2>Send to</h2>
                            <span class="badge bg-primary" id="pickedCount" aria-live="polite">0 selected</span>
                        </div>
                        <div class="card-body">
                            <fieldset id="picker">
                                <legend class="visually-hidden">Choose {{ $audience }}</legend>
                                <div class="row g-2 mb-3">
                                    <div class="col-sm-7">
                                        <input type="search" id="search" class="form-control" placeholder="Search name or email" aria-label="Search name or email">
                                    </div>
                                    <div class="col-sm-5">
                                        <select id="show" class="form-select" aria-label="Which {{ $audience }} to show">
                                            <option value="ready">{{ $labels[0] }}</option>
                                            <option value="other">{{ $labels[1] }}</option>
                                            <option value="all">All {{ $audience }}</option>
                                            <option value="picked">Selected only</option>
                                        </select>
                                    </div>
                                </div>
                                <label class="mail-person mail-all">
                                    <input type="checkbox" class="form-check-input" id="pickAll">
                                    <span>Select all shown (<span id="shownCount">0</span>)</span>
                                </label>
                                <div class="mail-people" id="people">
                                    @foreach ($people as $person)
                                        <label class="mail-person" data-group="{{ $person['ready'] ? 'ready' : 'other' }}"
                                            data-find="{{ mb_strtolower($person['name'].' '.$person['email']) }}">
                                            <input type="checkbox" class="form-check-input" value="{{ $person['id'] }}" autocomplete="off" @disabled(! $person['email'])>
                                            <span class="who">{{ $person['name'] }}<small>{{ $person['email'] ?: 'No email address' }}</small></span>
                                            @unless ($person['ready'])
                                                <span class="badge bg-warning">{{ $labels[1] }}</span>
                                            @endunless
                                            <span class="result" data-result></span>
                                        </label>
                                    @endforeach
                                    <p class="text-muted text-center my-4" id="nobody" hidden>No {{ $audience }} to show.</p>
                                </div>
                            </fieldset>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header"><h2>Message</h2></div>
                        <div class="card-body">
                            <fieldset id="writer">
                                <div class="mb-3">
                                    <label for="subject" class="form-label">Subject</label>
                                    <input type="text" name="subject" id="subject" class="form-control" maxlength="150" required>
                                </div>
                                <div class="mb-3">
                                    <label for="message" class="form-label">Message</label>
                                    <textarea name="message" id="message" class="form-control" rows="11" maxlength="10000" required aria-describedby="messageHelp"></textarea>
                                    <div class="form-text" id="messageHelp">
                                        Don't write a greeting: each email already starts with "Dear" and the {{ $one }}'s {{ $audience === 'students' ? 'first name' : 'name' }}.
                                    </div>
                                </div>
                            </fieldset>

                            <div id="progress" class="mb-3" hidden>
                                <div class="progress mb-2"><div class="progress-bar" style="width: 0"></div></div>
                                <p class="text-muted mb-0">Keep this page open until it finishes.</p>
                            </div>
                            <div id="outcome" class="alert" role="status" hidden></div>

                            <button type="submit" class="btn btn-primary" id="sendButton">Send email</button>
                            <button type="button" class="btn btn-secondary" id="stopButton" hidden>Stop</button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
@endsection
@push('scripts')
    <script src="{{ asset('js/admin-emails.js') }}?v={{ @filemtime(public_path('js/admin-emails.js')) }}"></script>
@endpush
