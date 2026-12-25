@extends('student.layout.app')

@section('title')
    Browse Live Classes
@endsection

@include('student.live_classes.preload', ['page' => 'BrowseLiveClasses', 'url' => '/api/student/browse-live-classes-data'])

@section('content')
    <div id="app"></div>
@endsection