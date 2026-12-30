@extends('emails.layout')
@section('title', $heading)
@section('preview', "{$meeting->title}, {$when}")
@section('content')
    <h1 style="margin:0 0 12px; font-size:24px; line-height:1.3;">{{ $heading }}</h1>
    <p style="margin:0 0 20px;">Dear {{ $name }}, {{ $intro }}</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td style="background-color:#eaf3f1; border-radius:10px; padding:18px 22px; overflow-wrap:anywhere;">
                <strong style="font-size:18px;">{{ $meeting->title }}</strong><br>
                {{ $when }} (Pakistan time)
                @if ($meeting->description && $news !== 'canceled')
                    <br><br><span style="white-space:pre-line;">{{ $meeting->description }}</span>
                @endif
            </td>
        </tr>
    </table>
    @if ($news !== 'canceled')
        <p style="margin:16px 0 24px;">Join from your teacher portal. {{ $news === 'started' ? 'You can join now.' : 'The Join button opens '.$meeting::OPEN_MINUTES.' minutes before the start.' }}</p>
        <a href="{{ route('teacher.meetings') }}" style="display:inline-block; background-color:#0f766e; color:#ffffff; text-decoration:none; font-weight:600; padding:13px 26px; border-radius:8px;">Open my meetings</a>
    @endif
@endsection
@section('footer')
    You are getting this because you are a teacher at Al Mairaaj.
@endsection
