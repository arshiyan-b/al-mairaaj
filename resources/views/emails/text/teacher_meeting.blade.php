Dear {!! $name !!},

{!! ucfirst($intro) !!}

{!! $meeting->title !!}
{!! $when !!} (Pakistan time)

@if ($news !== 'canceled')
@if ($meeting->description)
{!! $meeting->description !!}

@endif
Join from your teacher portal. The Join button opens {{ $meeting::OPEN_MINUTES }} minutes before the start.
Open your meetings: {!! route('teacher.meetings') !!}

@endif
You are getting this because you are a teacher at Al Mairaaj.
