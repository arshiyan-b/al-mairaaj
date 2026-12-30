@extends('emails.layout')
@section('title', "{$friendName} joined with your referral code")
@section('preview', "You get {$amount} once they pay for their first whole batch.")
@section('content')
    <h1 style="margin:0 0 12px; font-size:24px; line-height:1.3;">Your friend has joined</h1>
    <p style="margin:0 0 20px;">
        Dear {{ $name }}, {{ $friendName }} has just joined Al Mairaaj with your referral code. Thank you for inviting them.
    </p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td style="background-color:#0b3b3a; border-radius:10px; padding:22px 24px; color:#ffffff;">
                <span style="font-size:14px;">Your reward</span><br>
                <strong style="font-size:34px; line-height:1.3; color:#f2b441;">{{ $amount }}</strong><br>
                <span style="font-size:14px;">Not in your wallet yet</span>
            </td>
        </tr>
    </table>
    <p style="margin:20px 0 24px;">
        Once {{ $friendName }} pays for their first whole batch, or for every class in it, we check the reward, add it to your wallet and email you.
        Free classes don't count.
    </p>
    <a href="{{ route('student.wallet') }}" style="display:inline-block; background-color:#0f766e; color:#ffffff; text-decoration:none; font-weight:600; padding:13px 26px; border-radius:8px;">See my referrals</a>
@endsection
@section('footer')
    You are getting this because a friend used your referral code.
@endsection
