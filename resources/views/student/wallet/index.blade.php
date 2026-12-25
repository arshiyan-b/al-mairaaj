@extends('student.layout.app')

@section('title')
    Wallet
@endsection

@include('student.preload', ['page' => 'Wallet', 'url' => '/api/student/wallet-data'])

@section('content')
    <div id="app"></div>
@endsection