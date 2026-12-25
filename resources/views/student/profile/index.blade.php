@extends('student.layout.app')

@section('title')
    Profile
@endsection

@include('student.preload', ['page' => 'Profile', 'url' => '/api/student/profile-data'])

@section('content')
    <div id="app"></div>
@endsection