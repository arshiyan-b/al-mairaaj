@extends('admin.layout.app')
@section('title')
    {{ $teacher->name }}
@endsection
@include('scripts.disable_submit_button')
@section('content')

    @php
        $application = $teacher->application;
        $active = $teacher->isActive();
        $whatsapp = preg_replace('/\D/', '', (string) $profile->whatsapp_number);
        $whatsapp = str_starts_with($whatsapp, '0') ? '92'.substr($whatsapp, 1) : $whatsapp; // local numbers
        $details = [
            'Personal' => [
                'CNIC' => $profile->cnic,
                'Gender' => ucfirst($profile->gender),
                'City' => $profile->city,
                'Address' => $profile->address,
            ],
            'Education and experience' => [
                'Highest degree' => $profile->highest_degree,
                'Field of study' => $profile->field_of_study,
                'University' => $profile->university,
                'Experience' => $profile->experience,
            ],
        ];
    @endphp

    <div class="container">
        @include('admin.layout.alerts')

        <div class="card teacher-head">
            <div class="card-body">
                @include('admin.teacher.photo', ['class' => 'avatar-xl'])
                <div class="who">
                    <h1>{{ $teacher->name }}</h1>
                    <div class="d-flex flex-wrap gap-2">
                        <span class="badge bg-{{ $active ? 'success' : 'secondary' }}">{{ $active ? 'Active' : 'Inactive' }}</span>
                        @if ($application)
                            <span class="badge bg-info">Application {{ $application->status }}</span>
                        @endif
                        <span class="badge bg-{{ $teacher->user_id ? 'info' : 'warning' }}">{{ $teacher->user_id ? 'Has a login' : 'No login yet' }}</span>
                    </div>
                    <div class="contact">
                        <a href="mailto:{{ $profile->email }}"><i class="bi bi-envelope"></i> {{ $profile->email }}</a>
                        <a href="tel:{{ $profile->phone_number }}"><i class="bi bi-telephone"></i> {{ $profile->phone_number }}</a>
                        <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> {{ $profile->whatsapp_number }}</a>
                    </div>
                </div>
                <div class="actions">
                    <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#editTeacherModal">
                        <i class="bi bi-pencil me-1"></i> Edit
                    </button>
                    @include('admin.teacher.active_button')
                </div>
            </div>
            <p class="state">
                {{ $active
                    ? 'Students can see this teacher and enroll in their batches.'.($teacher->user_id ? ' The teacher can log in.' : '')
                    : 'Hidden from students, closed to new enrollments, and unable to log in. Students already enrolled keep their batches and recordings.' }}
            </p>
        </div>

        <div class="stats my-4">
            <div class="stat"><span class="label">Batches <i class="bi bi-collection"></i></span><span class="value">{{ $batches->count() }}</span></div>
            <div class="stat"><span class="label">Students in batches <i class="bi bi-people"></i></span><span class="value">{{ $studentCount }}</span></div>
            <div class="stat"><span class="label">Live classes <i class="bi bi-broadcast"></i></span><span class="value">{{ $batches->sum('live_classes_count') }}</span></div>
            <div class="stat"><span class="label">Recorded courses <i class="bi bi-camera-video"></i></span><span class="value">{{ $courseCount }}</span></div>
        </div>

        <div class="row g-4">
            <div class="col-xl-7">
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Classes this teacher can teach</h2>
                        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#createTeacherClass">Assign classes</button>
                    </div>
                    @forelse ($classes as $class)
                        <div class="line-item">
                            <div>
                                <strong>{{ $class->grade?->board?->name }} - {{ $class->grade?->name }}</strong>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    @forelse ($class->curriculum_subjects as $subject)
                                        <span class="badge bg-info">{{ $subject->code }} {{ $subject->name }}</span>
                                    @empty
                                        <span class="text-muted">No subjects assigned</span>
                                    @endforelse
                                </div>
                            </div>
                            <form action="{{ route('admin.teacher.class.destroy', $class->id) }}" method="POST"
                                onsubmit="return confirm('Remove these classes from this teacher?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                            </form>
                        </div>
                    @empty
                        <div class="card-body text-muted">No classes assigned yet. Assign one so this teacher can be given a batch.</div>
                    @endforelse
                </div>

                <div class="card">
                    <div class="card-header"><h2>Batches</h2></div>
                    @forelse ($batches as $batch)
                        @php $main = $batch->curriculumSubjects->first()?->grade; @endphp
                        <div class="line-item">
                            <div>
                                <strong>{{ $batch->title }}</strong>
                                <div class="small text-muted">
                                    {{ $batch->curriculumSubjects->map->class_name->join(', ') }}<br>
                                    {{ $batch->date_range }}<br>
                                    {{ $batch->enrollments_count }} {{ str('student')->plural($batch->enrollments_count) }}, {{ $batch->live_classes_count }} live {{ str('class')->plural($batch->live_classes_count) }}
                                </div>
                            </div>
                            @if ($main?->board)
                                <a class="btn btn-sm btn-secondary" href="{{ route('admin.live_class_batches.show', [$main->board->slug, $main->slug, $batch->id]) }}">Open</a>
                            @endif
                        </div>
                    @empty
                        <div class="card-body text-muted">This teacher has no batches yet.</div>
                    @endforelse
                </div>
            </div>

            <div class="col-xl-5">
                <div class="card mb-4">
                    <div class="card-header"><h2>Account</h2></div>
                    <div class="line-item">
                        <div>
                            <strong>Login</strong>
                            <div class="small text-muted">{{ $teacher->user?->email ?? 'This teacher has no login yet.' }}</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-toggle="modal"
                            data-bs-target="#{{ $teacher->user_id ? 'resetPasswordModal' : 'createUserModal' }}{{ $teacher->id }}">
                            {{ $teacher->user_id ? 'Reset password' : 'Create login' }}
                        </button>
                    </div>
                    <form method="POST" action="{{ route('admin.teacher.course_permission.update', $teacher->id) }}" class="line-item">
                        @csrf
                        @method('PUT')
                        <label for="canCreateCourses">
                            <strong>Recorded courses</strong>
                            <span class="d-block small text-muted">Can create courses and upload lectures</span>
                        </label>
                        <div class="form-check form-switch mb-0">
                            <input type="hidden" name="can_create_courses" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="canCreateCourses"
                                name="can_create_courses" value="1" @checked($teacher->can_create_courses)
                                onchange="this.form.submit()">
                        </div>
                    </form>
                </div>

                <div class="card mb-4">
                    @foreach ($details as $heading => $rows)
                        <div class="card-header"><h2>{{ $heading }}</h2></div>
                        <div class="card-body">
                            <dl class="facts">
                                @foreach ($rows as $label => $value)
                                    <dt>{{ $label }}</dt>
                                    <dd>{{ $value ?: '-' }}</dd>
                                @endforeach
                            </dl>
                        </div>
                    @endforeach
                </div>

                <div class="card">
                    <div class="card-header"><h2>From the application</h2></div>
                    <div class="card-body">
                        <dl class="facts">
                            <dt>Preferred grades</dt>
                            <dd class="d-flex flex-wrap align-items-start gap-1">
                                @forelse ($application?->preferred_grades_list ?? [] as $grade)
                                    <span class="badge bg-secondary">{{ $grade->board?->name }} - {{ $grade->name }}</span>
                                @empty
                                    -
                                @endforelse
                            </dd>
                            <dt>Preferred subjects</dt>
                            <dd class="d-flex flex-wrap align-items-start gap-1">
                                @forelse ($application?->preferred_subjects_list ?? [] as $subject)
                                    <span class="badge bg-secondary">{{ $subject->name }}</span>
                                @empty
                                    -
                                @endforelse
                            </dd>
                            <dt>Preferred timings</dt>
                            <dd>{{ implode(', ', $application?->preferred_timing_list ?? []) ?: '-' }}</dd>
                            <dt>Agreed to terms</dt>
                            <dd>{{ ucfirst($application?->agree ?? '-') }}</dd>
                            <dt>Documents</dt>
                            <dd class="d-flex flex-wrap align-items-start gap-2">
                                @if ($profile->resume_url)
                                    <a href="{{ $profile->resume_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-secondary"><i class="bi bi-file-earmark-text me-1"></i> Resume</a>
                                @endif
                                @if ($profile->picture_url)
                                    <a href="{{ $profile->picture_url }}" target="_blank" rel="noopener" class="btn btn-sm btn-secondary"><i class="bi bi-image me-1"></i> Picture</a>
                                @endif
                                @if (! $profile->resume_url && ! $profile->picture_url)
                                    -
                                @endif
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        @include('admin.teacher.login_modals')

        <div class="modal fade" id="editTeacherModal" tabindex="-1" aria-labelledby="editTeacherModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">

                    <form method="POST" action="{{ route('admin.teacher.update', $teacher->id) }}" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        <div class="modal-header">
                            <h5 class="modal-title" id="editTeacherModalLabel">Edit Teacher</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body">

                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Name</label>
                                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                                        value="{{ old('name', $profile->name) }}" required>
                                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">CNIC</label>
                                    <input type="text" name="cnic" class="form-control @error('cnic') is-invalid @enderror"
                                        value="{{ old('cnic', $profile->cnic) }}" maxlength="13" required>
                                    @error('cnic')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-4">
                                    <label class="form-label">Gender</label>
                                    <select name="gender" class="form-control @error('gender') is-invalid @enderror" required>
                                        @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $value => $label)
                                            <option value="{{ $value }}" {{ old('gender', $profile->gender) === $value ? 'selected' : '' }}>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Phone</label>
                                    <input type="text" name="phone_number" class="form-control @error('phone_number') is-invalid @enderror"
                                        value="{{ old('phone_number', $profile->phone_number) }}" required>
                                    @error('phone_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">WhatsApp</label>
                                    <input type="text" name="whatsapp_number" class="form-control @error('whatsapp_number') is-invalid @enderror"
                                        value="{{ old('whatsapp_number', $profile->whatsapp_number) }}" required>
                                    @error('whatsapp_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                                        value="{{ old('email', $profile->email) }}" required>
                                    <div class="form-text">Also the email they log in with. They are emailed if it changes.</div>
                                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">City</label>
                                    <input type="text" name="city" class="form-control @error('city') is-invalid @enderror"
                                        value="{{ old('city', $profile->city) }}" required>
                                    @error('city')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control @error('address') is-invalid @enderror" rows="2" required>{{ old('address', $profile->address) }}</textarea>
                                @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-4">
                                    <label class="form-label">Highest Degree</label>
                                    <input type="text" name="highest_degree" class="form-control @error('highest_degree') is-invalid @enderror"
                                        value="{{ old('highest_degree', $profile->highest_degree) }}" required>
                                    @error('highest_degree')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Field of Study</label>
                                    <input type="text" name="field_of_study" class="form-control @error('field_of_study') is-invalid @enderror"
                                        value="{{ old('field_of_study', $profile->field_of_study) }}" required>
                                    @error('field_of_study')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">University</label>
                                    <input type="text" name="university" class="form-control @error('university') is-invalid @enderror"
                                        value="{{ old('university', $profile->university) }}" required>
                                    @error('university')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Experience</label>
                                <input type="text" name="experience" class="form-control @error('experience') is-invalid @enderror"
                                    value="{{ old('experience', $profile->experience) }}" required>
                                @error('experience')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>

                            <hr>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Resume</label>

                                    @if ($profile->resume_url)
                                        <div class="mb-2">
                                            <a href="{{ $profile->resume_url }}" target="_blank" class="btn btn-sm btn-outline-secondary">
                                                <i class="fas fa-file-alt me-1"></i> View current resume
                                            </a>
                                        </div>
                                    @endif

                                    <input type="file" name="resume" class="form-control @error('resume') is-invalid @enderror" accept=".pdf,.doc,.docx">
                                    @error('resume')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Uploading a new file replaces the current resume.</div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Picture</label>

                                    @if ($profile->picture_url)
                                        <div class="mb-2">
                                            <img src="{{ $profile->picture_url }}" alt="Current picture"
                                                class="rounded" style="height: 60px; width: 60px; object-fit: cover;">
                                        </div>
                                    @endif

                                    <input type="file" name="picture" class="form-control @error('picture') is-invalid @enderror" accept="image/*">
                                    @error('picture')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <div class="form-text">Uploading a new file replaces the current picture.</div>
                                </div>
                            </div>

                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary">Save changes</button>
                        </div>

                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="createTeacherClass" tabindex="-1" aria-labelledby="createTeacherClassLabel"
            aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="createTeacherClassLabel">Assign classes</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    
                    <form method="POST" action="{{ route('admin.teacher.assign.subjects', $teacher->id) }}">
                        @csrf
                        <div class="modal-body">
                            <input type="hidden" name="teacher_id" value="{{ $teacher->id }}">

                            <div class="mb-2"> 
                                <label for="teacherGrades" class="form-label w-100">Grade</label> 
                                <select name="teacherGrades" class="form-control" id="teacherGrades"> 
                                    <option value="">Select Grade</option>
                                    @foreach ($grades as $grade) 
                                        <option value="{{ $grade->id }}">{{ $grade->board->name }} - {{ $grade->name }}</option> 
                                    @endforeach 
                                </select> 
                            </div>
                            <div class="mb-3">
                                <label for="teacherSubjects" class="form-label">Subjects</label>
                                <select name="teacherSubjects[]" class="form-control" id="teacherSubjects" multiple disabled>
                                    @foreach ($curriculumSubjects as $subject)
                                        <option value="{{ $subject->id }}" data-grade-id="{{ $subject->grade_id }}">
                                            {{ $subject->code }} - {{ $subject->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="btn btn-primary">Assign</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function () {
            $('#createTeacherClass').on('shown.bs.modal', function () {
                $('#teacherSubjects').select2({
                    dropdownParent: $('#createTeacherClass'),
                    placeholder: "Select Subject(s)",
                    allowClear: true,
                });
                $('#teacherGrades').select2({
                    dropdownParent: $('#createTeacherClass'),
                    placeholder: "Select Grade",
                    allowClear: true,
                });
            });

            // Cache the full, unfiltered list of subject options once
            var $allSubjectOptions = $('#teacherSubjects option[data-grade-id]').clone();

            function filterSubjectsByGrade(gradeId) {
                var $subjectSelect = $('#teacherSubjects');

                $subjectSelect.empty();

                if (!gradeId) {
                    $subjectSelect.prop('disabled', true).trigger('change');
                    return;
                }

                var $matching = $allSubjectOptions.filter(function () {
                    return $(this).data('grade-id') == gradeId;
                });

                $subjectSelect
                    .append($matching.clone())
                    .prop('disabled', false)
                    .trigger('change');
            }

            $('#teacherGrades').on('change', function () {
                filterSubjectsByGrade($(this).val());
            });
        });
    </script>

    {{-- A failed edit reopens the dialog, where its messages are --}}
    @if ($errors->hasAny(['name', 'cnic', 'gender', 'phone_number', 'whatsapp_number', 'email', 'city', 'address', 'highest_degree', 'field_of_study', 'university', 'experience', 'resume', 'picture']))
        @push('scripts')
            <script>
                bootstrap.Modal.getOrCreateInstance('#editTeacherModal').show();
            </script>
        @endpush
    @endif
@endsection
