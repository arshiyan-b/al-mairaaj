@extends('emails.layout')
@section('title', $heading)
@section('preview', Str::limit(Str::squish($body), 120))
@section('content')
    <h1 style="margin:0 0 12px; font-size:24px; line-height:1.3;">{{ $heading }}</h1>
    <p style="margin:0 0 16px;">Dear {{ $name }},</p>
    <div style="overflow-wrap:anywhere;">{!! nl2br(e($body)) !!}</div>
@endsection
@section('footer')
    You are getting this because you are a {{ $role }} at Al Mairaaj.
@endsection
