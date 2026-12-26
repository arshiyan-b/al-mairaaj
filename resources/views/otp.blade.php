@extends('student.layout.app')

@section('title')
    OTP
@endsection

@push('head')
    <script>
        window.__flash = { success: @json(session('success')), error: @json(session('error')) };
    </script>
@endpush

@section('content')
    <div id="app" 
        data-email="{{ $email }}" 
        data-otp-verify-route="{{ route('otp.verify') }}"
        data-csrf="{{ csrf_token() }}">
    </div>
@endsection
