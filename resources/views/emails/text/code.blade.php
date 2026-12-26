Dear {!! $name !!},

{{ $forReset ? 'Enter this code to choose a new password:' : 'Enter this code to finish creating your Al Mairaaj account:' }}

{{ $code }}

The code works for {{ $minutes }} minutes. Never share it with anyone.

{{ $forReset ? 'Enter the code here:' : 'Or confirm with this link:' }}
{!! $link !!}

If you didn't ask for this, you can ignore this email.
