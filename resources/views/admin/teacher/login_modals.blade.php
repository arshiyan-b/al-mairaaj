{{-- Create a teacher's login, or reset its password. Expects $teacher. --}}
@php $modalId = ($teacher->user_id ? 'resetPasswordModal' : 'createUserModal').$teacher->id; @endphp
<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route($teacher->user_id ? 'admin.teacher.reset.password' : 'admin.teacher.create.user', $teacher->id) }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $modalId }}Label">{{ $teacher->user_id ? 'Reset password for' : 'Create login for' }} {{ $teacher->name }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if ($teacher->user_id)
                        <div class="mb-3">
                            <label for="password{{ $teacher->id }}" class="form-label">New password</label>
                            <input type="password" name="password" id="password{{ $teacher->id }}" class="form-control" required minlength="8" autocomplete="new-password">
                            <div class="form-text">At least 8 characters.</div>
                        </div>
                        <div>
                            <label for="password_confirmation{{ $teacher->id }}" class="form-label">Confirm new password</label>
                            <input type="password" name="password_confirmation" id="password_confirmation{{ $teacher->id }}" class="form-control" required minlength="8" autocomplete="new-password">
                        </div>
                        <div class="form-check mt-3">
                            <input type="checkbox" name="email_teacher" value="1" id="emailTeacher{{ $teacher->id }}" class="form-check-input">
                            <label for="emailTeacher{{ $teacher->id }}" class="form-check-label">Email the new password to the teacher</label>
                            <div class="form-text mt-0 text-break">Goes to {{ $teacher->contactEmail() }}</div>
                        </div>
                    @else
                        <div class="mb-3">
                            <label for="loginEmail{{ $teacher->id }}" class="form-label">Email</label>
                            <input type="email" name="email" id="loginEmail{{ $teacher->id }}" class="form-control" value="{{ $teacher->profile->email ?? '' }}" required @readonly($teacher->profile?->email)>
                            @if ($teacher->profile?->email)
                                <div class="form-text">The email on their profile. To use another one, change it there first.</div>
                            @endif
                        </div>
                        <div>
                            <label for="loginPassword{{ $teacher->id }}" class="form-label">Password</label>
                            <input type="text" name="password" id="loginPassword{{ $teacher->id }}" class="form-control" required minlength="8" autocomplete="off">
                            <div class="form-text">At least 8 characters. Give it to the teacher so they can log in.</div>
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">{{ $teacher->user_id ? 'Reset password' : 'Create login' }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
