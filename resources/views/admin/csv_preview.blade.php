@extends('admin.layout.app')
@section('title')
    Check your file
@endsection
@include('scripts.disable_submit_button')
@section('content')
    @php $count = count($rows); @endphp
    <div class="container">
        <div class="page-head">
            <div>
                <h1>Check your file</h1>
                <p>{{ $heading }}</p>
            </div>
            <a href="{{ $backUrl }}" class="btn btn-secondary">Cancel</a>
        </div>

        @if ($badRows)
            <div class="alert alert-danger" role="alert">
                <strong>{{ $badRows }} of {{ $count }} {{ str('row')->plural($count) }} {{ $badRows === 1 ? 'needs' : 'need' }} fixing.</strong>
                Nothing has been saved. Correct the rows marked below in your spreadsheet, then upload it again.
            </div>
        @else
            <div class="alert alert-success" role="status">
                <strong>{{ $count }} {{ str($noun)->plural($count) }} ready to add.</strong>
                Nothing has been saved yet. Check the dates and names below, then confirm.
            </div>
        @endif

        <div class="card">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Row</th>
                            @foreach (array_keys($rows[0]['show']) as $column)
                                <th>{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr @class(['csv-bad' => $row['errors']])>
                                <td>{{ $row['line'] }}</td>
                                @foreach ($row['show'] as $column => $value)
                                    <td>
                                        {{-- Dates spelled out, so a swapped day and month stands out --}}
                                        {{ str_contains(strtolower($column), 'date') && preg_match('/^\d{4}-\d\d-\d\d$/', $value) ? \Carbon\Carbon::parse($value)->format('D, j M Y') : $value }}
                                    </td>
                                @endforeach
                            </tr>
                            @if ($row['errors'])
                                <tr class="csv-bad csv-why">
                                    <td></td>
                                    <td colspan="{{ count($row['show']) }}">
                                        <ul class="mb-0">
                                            @foreach ($row['errors'] as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3">
            @if ($badRows)
                <a href="{{ $backUrl }}" class="btn btn-primary">Go back and upload again</a>
            @else
                <form method="POST" action="{{ $importUrl }}">
                    @csrf
                    <input type="hidden" name="rows" value="{{ $payload }}">
                    <button type="submit" class="btn btn-primary">Add {{ $count }} {{ str($noun)->plural($count) }}</button>
                </form>
                <a href="{{ $backUrl }}" class="btn btn-secondary">Cancel</a>
            @endif
        </div>
    </div>
@endsection
