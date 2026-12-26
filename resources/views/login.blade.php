@extends('student.layout.app')

@section('title')
    Login
@endsection

@push('head')
    <script>
        window.__flash = { success: @json(session('success')), error: @json(session('error')) };
    </script>
@endpush

@section('content')
    <div id="app" data-login-route="{{ route('login.auth') }}" data-csrf="{{ csrf_token() }}">
    </div>
@endsection