@extends('student.layout.app')

@section('title')
    Top-up
@endsection

@include('student.preload', ['page' => 'Topup', 'url' => '/api/student/wallet-data'])

@section('content')
    <div id="app"></div>
@endsection