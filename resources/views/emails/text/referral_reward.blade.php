Dear {!! $name !!},

Your friend {!! $friend !!} joined Al Mairaaj with your referral code and has paid for their first whole batch. Thank you for inviting them.

Added to your wallet: {{ $amount }}
New balance: {{ $newBalance }}

@if ($rewardsLeft > 0)
You can still earn a reward for {{ $rewardsLeft }} more {{ $rewardsLeft === 1 ? 'friend' : 'friends' }}.

@else
You have now earned every referral reward, so your code can no longer be used by new friends.

@endif
Open your wallet: {!! route('student.wallet') !!}
