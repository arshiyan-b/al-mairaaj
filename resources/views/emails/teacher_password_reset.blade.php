@extends('emails.layout')
@section('title', 'Your new password')
@section('preview', 'Use it the next time you log in to the teacher portal.')
@section('content')
    <h1 style="margin:0 0 12px; font-size:24px; line-height:1.3;">Your new password</h1>
    <p style="margin:0 0 20px;">Dear {{ $name }}, the academy has reset your password. Use these details to log in to the teacher portal. Your old password no longer works.</p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td style="background-color:#eaf3f1; border-radius:10px; padding:18px 22px; overflow-wrap:anywhere;">
                <span style="font-size:14px; color:#4a6664;">Email</span><br>
                <strong>{{ $loginEmail }}</strong><br><br>
                <span style="font-size:14px; color:#4a6664;">Password</span><br>
                <strong style="font-family:Consolas, Menlo, monospace; font-size:20px; white-space:pre-wrap;">{{ $password }}</strong>
            </td>
        </tr>
    </table>
    <p style="margin:16px 0 24px; color:#4a6664; font-size:14px;">Never share your password with anyone.</p>
    <a href="{{ route('login') }}" style="display:inline-block; background-color:#0f766e; color:#ffffff; text-decoration:none; font-weight:600; padding:13px 26px; border-radius:8px;">Log in</a>
@endsection
@section('footer')
    You are getting this because you are a teacher at Al Mairaaj.
@endsection
