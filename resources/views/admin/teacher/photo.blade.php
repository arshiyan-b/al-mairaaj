{{-- Expects $teacher with its profile; $class can make it larger. --}}
@if ($teacher->profile?->picture_url)
    <img src="{{ $teacher->profile->picture_url }}" alt="" class="avatar {{ $class ?? '' }}" loading="lazy">
@else
    <span class="avatar {{ $class ?? '' }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($teacher->name, 0, 1)) }}</span>
@endif
