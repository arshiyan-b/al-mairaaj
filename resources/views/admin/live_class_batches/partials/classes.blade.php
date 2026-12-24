{{-- Classes + teacher pickers, shared by the create and edit batch forms.
     Expects $subjectGroups, $teachers, $selectedSubjects and $selectedTeacher. --}}
<div class="row g-3 mb-3">
    <div class="col-md-7">
        <label class="form-label" for="batchClasses">Classes</label>
        <select name="curriculum_subject_ids[]" id="batchClasses" class="form-select" multiple required
            data-placeholder="Select one or more classes">
            @foreach ($subjectGroups as $label => $subjects)
                <optgroup label="{{ $label }}">
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" data-class="{{ $label }}" @selected(in_array($subject->id, $selectedSubjects))>{{ $subject->complete_name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <div class="form-text">Pick more than one to teach them together, for example CAIE O Level and Pearson IGCSE.</div>
    </div>

    <div class="col-md-5">
        <label class="form-label" for="batchTeacher">Teacher</label>
        <select name="teacher_id" id="batchTeacher" class="form-select" required data-selected="{{ $selectedTeacher }}">
            <option value="">Select teacher</option>
            @foreach ($teachers as $teacher)
                <option value="{{ $teacher->id }}" data-subject-ids="{{ implode(',', $teacher->allowedCurriculumSubjectIds()) }}"
                    @selected($teacher->id == $selectedTeacher)>{{ $teacher->name }}</option>
            @endforeach
        </select>
        <div class="form-text" id="batchTeacherHint"></div>
    </div>
</div>

@push('scripts')
    <script>
        $(function () {
            const $classes = $('#batchClasses');
            const $teacher = $('#batchTeacher');
            const teacherOptions = $teacher.find('option[value!=""]').get();
            const modal = $classes.closest('.modal');

            $classes.select2({
                width: '100%',
                closeOnSelect: false,
                dropdownParent: modal.length ? modal : $(document.body),
                // "CAIE - O Level: 5054 - Physics" once picked, as the subject
                // name alone doesn't say which board it belongs to.
                templateSelection: (item) => $(item.element).data('class') + ': ' + item.text,
            });

            // Only teachers assigned to every selected class can take the batch.
            function filterTeachers() {
                const wanted = $classes.val() || [];
                const current = $teacher.val();
                const able = teacherOptions.filter(function (option) {
                    const ids = option.dataset.subjectIds.split(',');
                    return wanted.length > 0 && wanted.every((id) => ids.includes(id));
                });

                $teacher.find('option[value!=""]').remove();
                $teacher.append(able).val(able.some((o) => o.value === current) ? current : '');
                $('#batchTeacherHint').text(
                    wanted.length === 0 ? 'Select the classes first.'
                        : able.length === 0 ? "No teacher is assigned to all of these classes. Assign them on the teacher's page first."
                        : ''
                );
            }

            $classes.on('change', filterTeachers);
            filterTeachers();
        });
    </script>
@endpush
