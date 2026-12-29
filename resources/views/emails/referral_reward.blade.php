@extends('emails.layout')
@section('title', "{$amount} has been added to your wallet")
@section('preview', "{$friend} joined with your referral code.")
@section('content')
    <h1 style="margin:0 0 12px; font-size:24px; line-height:1.3;">Your referral reward is here</h1>
    <p style="margin:0 0 20px;">
        Dear {{ $name }}, your friend {{ $friend }} joined Al Mairaaj with your referral code and has paid for their first whole batch.
        Thank you for inviting them.
    </p>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td style="background-color:#0b3b3a; border-radius:10px; padding:22px 24px; color:#ffffff;">
                <span style="font-size:14px;">Added to your wallet</span><br>
                <strong style="font-size:34px; line-height:1.3; color:#f2b441;">{{ $amount }}</strong><br>
                <span style="font-size:14px;">New balance: {{ $newBalance }}</span>
            </td>
        </tr>
    </table>
    <p style="margin:20px 0 24px;">
        You can use it to pay for live classes and batches.
        @if ($rewardsLeft > 0)
            You can still earn a reward for {{ $rewardsLeft }} more {{ $rewardsLeft === 1 ? 'friend' : 'friends' }}.
        @else
            You have now earned every referral reward, so your code can no longer be used by new friends.
        @endif
    </p>
    <a href="{{ route('student.wallet') }}" style="display:inline-block; background-color:#0f766e; color:#ffffff; text-decoration:none; font-weight:600; padding:13px 26px; border-radius:8px;">Open my wallet</a>
@endsection
@section('footer')
    You are getting this because a friend used your referral code.
@endsection
