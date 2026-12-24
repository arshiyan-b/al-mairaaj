@extends('admin.layout.app')
@section('title')
    Teacher applications
@endsection
@include('scripts.table')
@include('scripts.disable_submit_button')
@section('content')

    <div class="container">
        @include('admin.layout.alerts')
        <div class="card">
            <div class="card-header">
                <h2>Teacher applications</h2>
            </div>
            <div class="card-body">
                <div class="table-responsive-wrapper" style="overflow-x: auto;">
                    <table class="table table-bordered datatable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Phone number</th>
                                <th>Email</th>
                                <th>CNIC number</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($teacherApplications as $application)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $application->name }}</td>
                                    <td>{{ $application->phone_number }}</td>
                                    <td>{{ $application->email }}</td>
                                    <td>{{ $application->cnic }}</td>
                                    <td>@include('admin.partials.status', ['status' => $application->status])</td>
                                    <td>
                                        <a href="{{ route('admin.teacher.application.show', ['application' => $application->id]) }}" class="btn btn-sm btn-dark">
                                            View Details
                                        </a>
                                    </td>
                                </tr>

                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>


@endsection