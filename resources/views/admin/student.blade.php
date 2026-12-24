@extends('admin.layout.app')
@section('title')
    Students
@endsection
@include('scripts.table')
@section('content')
    <div class="container">
        @include('admin.layout.alerts')
        <div class="page-head">
            <div>
                <h1>Students</h1>
                <p>{{ number_format($studentList->count()) }} registered</p>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <table class="table datatable w-100">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Student</th>
                            <th>Phone</th>
                            <th>Verified</th>
                            <th>Referral code</th>
                            <th>Referred by</th>
                            <th data-orderable="true">Friends joined</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($studentList as $student)
                            <tr>
                                <td>{{ $student->id }}</td>
                                <td>
                                    <div class="person">
                                        <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($student->first_name, 0, 1)) }}</span>
                                        <span>{{ $student->full_name }}<small>{{ $student->email }}</small></span>
                                    </div>
                                </td>
                                <td>{{ $student->phone_number ?? '-' }}</td>
                                <td>
                                    @if ($student->otp_verified)
                                        <span class="badge bg-success">Verified</span>
                                    @else
                                        <span class="badge bg-warning">Not yet</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($student->referral_code)
                                        <code class="code">{{ $student->referral_code }}</code>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td>
                                    @if ($student->referrer)
                                        {{ $student->referrer->full_name }}
                                    @elseif ($student->referral_code_used)
                                        Academy code <code class="code">{{ $student->referral_code_used }}</code>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td>{{ $student->referrals_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
