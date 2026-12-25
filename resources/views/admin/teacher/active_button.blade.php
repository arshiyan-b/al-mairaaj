{{-- Switch a teacher on or off. Expects $teacher; $size is a button size class. --}}
@php
    $warning = "Make {$teacher->name} inactive?\n\nStudents will no longer see them or be able to enroll in their batches, and they will be logged out and unable to log in.";
@endphp
<form method="POST" action="{{ route('admin.teacher.active', $teacher->id) }}" class="d-inline-block"
    @if ($teacher->isActive()) onsubmit="return confirm({{ Js::from($warning) }})" @endif>
    @csrf
    @method('PUT')
    <input type="hidden" name="is_active" value="{{ $teacher->isActive() ? 0 : 1 }}">
    <button type="submit" class="btn {{ $size ?? '' }} {{ $teacher->isActive() ? 'btn-outline-danger' : 'btn-primary' }}">
        {{ $teacher->isActive() ? 'Make inactive' : 'Make active' }}
    </button>
</form>
