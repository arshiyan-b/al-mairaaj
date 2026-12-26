@extends('emails.layout')
@section('title', $forReset ? 'Reset your password' : 'Confirm your email')
@section('preview', "It works for {$minutes} minutes.")
@section('content')
    <h1 style="margin:0 0 12px; font-size:24px; line-height:1.3;">{{ $forReset ? 'Reset your password' : 'Confirm your email' }}</h1>
    <p style="margin:0 0 20px;">
        Dear {{ $name }}, {{ $forReset ? 'enter this code to choose a new password.' : 'enter this code to finish creating your Al Mairaaj account.' }}
    </p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center" style="background-color:#0b3b3a; border-radius:10px; padding:22px 12px;">
                <span style="font-size:38px; line-height:1.2; font-weight:700; letter-spacing:8px; color:#ffffff;">{{ $code }}</span>
            </td>
        </tr>
    </table>
    <p style="margin:16px 0 24px; color:#4a6664; font-size:14px;">The code works for {{ $minutes }} minutes. Never share it with anyone, even if they say they are from Al Mairaaj.</p>
    <a href="{{ $link }}" style="display:inline-block; background-color:#0f766e; color:#ffffff; text-decoration:none; font-weight:600; padding:13px 26px; border-radius:8px;">{{ $forReset ? 'Enter the code' : 'Confirm without the code' }}</a>
@endsection
@section('footer')
    If you didn't ask for this, you can ignore this email. {{ $forReset ? 'Your password stays the same.' : 'No account is opened without the code.' }}<br>
    &copy; {{ date('Y') }} Noomani Education Hub
@endsection
