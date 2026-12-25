@extends('student.layout.app')

@section('title')
    Live Classes
@endsection

@include('student.live_classes.preload', ['page' => 'LiveClasses', 'url' => '/api/student/live-classes-data'])

@section('content')
    <div id="app"></div>
@endsection