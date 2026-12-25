@extends('student.layout.app')

@section('title')
    {{ $batchTitle }}
@endsection

@include('student.live_classes.preload', ['page' => 'LiveClassesBatch', 'url' => '/api/student/live-class-batch/'.(int) request()->route('id')])

@section('content')
    <div id="app"></div>
@endsection