@extends('admin.layout.app')
@section('title')
    Dashboard
@endsection
@section('content')
    <div class="container">
        <div class="page-head">
            <div>
                <h1>Welcome, {{ auth()->user()->name }}</h1>
                <p>{{ now()->format('l, j F Y') }}</p>
            </div>
        </div>

        <div class="stats">
            <a class="stat" href="{{ route('admin.student') }}">
                <span class="label">Students <i class="bi bi-people"></i></span>
                <span class="value">{{ number_format($studentCount) }}</span>
                <span class="note">{{ number_format($newStudentCount) }} joined in the last 7 days</span>
            </a>
            <a class="stat" href="{{ route('admin.teacher.index') }}">
                <span class="label">Teachers <i class="bi bi-person-video3"></i></span>
                <span class="value">{{ number_format($teacherCount) }}</span>
                <span class="note">On the platform</span>
            </a>
            <a class="stat" href="{{ route('admin.courses.index') }}">
                <span class="label">Recorded courses <i class="bi bi-camera-video"></i></span>
                <span class="value">{{ number_format($courseCount) }}</span>
                <span class="note">{{ number_format($publishedCourseCount) }} published</span>
            </a>
            <a class="stat" href="{{ route('admin.student') }}">
                <span class="label">Joined by referral <i class="bi bi-gift"></i></span>
                <span class="value">{{ number_format($referredCount) }}</span>
                <span class="note">Used another student's code</span>
            </a>
        </div>

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header"><h2>Waiting for you</h2></div>
                    <a class="todo" href="{{ route('admin.teacher.applications') }}">
                        <b>{{ $pendingApplicationCount }}</b> Teacher applications <i class="bi bi-chevron-right"></i>
                    </a>
                    <a class="todo" href="{{ route('admin.top-up.requests') }}">
                        <b>{{ $pendingTopupCount }}</b> Top-up requests <i class="bi bi-chevron-right"></i>
                    </a>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Newest students</h2>
                        <a href="{{ route('admin.student') }}" class="btn btn-sm btn-secondary">View all</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Phone</th>
                                    <th>Joined</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recentStudents as $student)
                                    <tr>
                                        <td>
                                            <div class="person">
                                                <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($student->first_name, 0, 1)) }}</span>
                                                <span>{{ $student->full_name }}<small>{{ $student->email }}</small></span>
                                            </div>
                                        </td>
                                        <td>{{ $student->phone_number ?? '-' }}</td>
                                        <td>{{ $student->created_at?->diffForHumans() ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted">No students have registered yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
