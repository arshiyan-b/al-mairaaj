@extends('admin.layout.app')
@section('title')
    Teachers
@endsection
@include('scripts.table')
@include('scripts.disable_submit_button')
@section('content')

    <div class="container">
        @include('admin.layout.alerts')
        <div class="card">
            <div class="card-header">
                <h2>All teachers</h2>
            </div>
            <div class="card-body">
                <div class="table-responsive-wrapper">
                    <table class="table table-bordered datatable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Teacher</th>
                                <th>Batches</th>
                                <th>Login</th>
                                <th>Visibility</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($teachers as $teacher)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>
                                        <div class="person">
                                            @include('admin.teacher.photo')
                                            <div>
                                                <a class="fw-semibold text-decoration-none" href="{{ route('admin.teachers.show', $teacher->id) }}">{{ $teacher->name }}</a>
                                                <small>{{ $teacher->profile?->email }}</small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>{{ $teacher->batches_count }}</td>
                                    <td><span class="badge bg-{{ $teacher->user_id ? 'success' : 'warning' }}">{{ $teacher->user_id ? 'Created' : 'Not created' }}</span></td>
                                    <td><span class="badge bg-{{ $teacher->isActive() ? 'success' : 'secondary' }}">{{ $teacher->isActive() ? 'Active' : 'Inactive' }}</span></td>
                                    <td>
                                        <a href="{{ route('admin.teachers.show', $teacher->id) }}" class="btn btn-sm btn-dark">Details</a>
                                        @include('admin.teacher.active_button', ['size' => 'btn-sm'])
                                        <button type="button" class="btn btn-sm btn-secondary" data-bs-toggle="modal"
                                            data-bs-target="#{{ $teacher->user_id ? 'resetPasswordModal' : 'createUserModal' }}{{ $teacher->id }}">
                                            {{ $teacher->user_id ? 'Reset password' : 'Create login' }}
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @foreach ($teachers as $teacher)
        @include('admin.teacher.login_modals')
    @endforeach

@endsection
