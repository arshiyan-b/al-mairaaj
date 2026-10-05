@php
    $selectedSubject = old('curriculum_subject_id', $course->curriculum_subject_id ?? '');
    $selectedTeacher = old('teacher_id', $course->teacher_id ?? '');
    $selectedStatus = old('status', $course->status ?? 'draft');
@endphp

<div class="mb-3">
    <label class="form-label">Title</label>
    <input type="text" name="title" class="form-control"
        value="{{ old('title', $course->title ?? '') }}" required>
</div>

<div class="mb-3">
    <label class="form-label">Curriculum Subject</label>
    <select name="curriculum_subject_id" class="form-control" required>
        <option value="">Select a subject</option>
        @foreach ($curriculumSubjects as $group => $subjects)
            <optgroup label="{{ $group }}">
                @foreach ($subjects as $subject)
                    <option value="{{ $subject->id }}" {{ (string) $selectedSubject === (string) $subject->id ? 'selected' : '' }}>
                        {{ $subject->complete_name }}
                    </option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <div class="form-text">The board and grade are taken from the subject.</div>
</div>

<div class="mb-3">
    <label class="form-label">Paper <span class="text-muted small">(optional)</span></label>
    <input type="text" name="paper" class="form-control"
        value="{{ old('paper', $course->paper ?? '') }}" placeholder="e.g. Paper 1">
</div>

<div class="mb-3">
    <label class="form-label">Assigned Teacher</label>
    <select name="teacher_id" class="form-control">
        <option value="">Unassigned</option>
        @foreach ($teachers as $teacher)
            <option value="{{ $teacher->id }}" {{ (string) $selectedTeacher === (string) $teacher->id ? 'selected' : '' }}>
                {{ $teacher->name }}{{ $teacher->can_create_courses ? ' (can upload)' : '' }}
            </option>
        @endforeach
    </select>
    <div class="form-text">The assigned teacher sees this course in their portal and can upload lectures if they have course rights.</div>
</div>

<div class="row mb-3">
    <div class="col-md-6">
        <label class="form-label">Teacher Pay / Minute</label>
        <input type="number" step="0.01" min="0" name="teacher_pay_per_minute" class="form-control"
            value="{{ old('teacher_pay_per_minute', $course->teacher_pay_per_minute ?? 0) }}" required>
        <div class="form-text">Paid to the teacher per minute watched.</div>
    </div>
    <div class="col-md-6">
        <label class="form-label">Student Cost / Minute</label>
        <input type="number" step="0.01" min="0" name="per_minute_cost" class="form-control"
            value="{{ old('per_minute_cost', $course->per_minute_cost ?? 0) }}" required>
        <div class="form-text">Charged to the student per minute watched.</div>
    </div>
</div>

<div class="mb-3">
    <label class="form-label">Status</label>
    <select name="status" class="form-control" required>
        @foreach (['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'] as $value => $label)
            <option value="{{ $value }}" {{ $selectedStatus === $value ? 'selected' : '' }}>{{ $label }}</option>
        @endforeach
    </select>
</div>

<div class="mb-3">
    <label class="form-label">Description <span class="text-muted small">(optional)</span></label>
    <textarea name="description" class="form-control" rows="3">{{ old('description', $course->description ?? '') }}</textarea>
</div>

<div class="mb-3">
    <label class="form-label">Thumbnail <span class="text-muted small">(optional, max 2 MB)</span></label>
    <input type="file" name="thumbnail" class="form-control" accept="image/*">
    @if (! empty($course?->thumbnail))
        <div class="form-text">A thumbnail is already set. Choosing a new one replaces it.</div>
    @endif
</div>
