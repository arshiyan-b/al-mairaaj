{{-- Upload dialog for a CSV. Expects $title, $previewUrl, $demoUrl and $columns
     (name => [required, explanation]); the slot-like $names lists values to copy. --}}
<div class="modal fade" id="csvUploadModal" tabindex="-1" aria-labelledby="csvUploadTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="csvUploadTitle">{{ $title }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="{{ $previewUrl }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <p class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <span>Start from the demo file: open it in Excel or Google Sheets, replace the rows, and save it as CSV.</span>
                        <a href="{{ $demoUrl }}" class="btn btn-secondary"><i class="bi bi-download me-1"></i> Download demo CSV</a>
                    </p>

                    <label class="form-label" for="csvFile">Your CSV file</label>
                    <input type="file" name="csv" id="csvFile" accept=".csv,text/csv" required
                        class="form-control @error('csv', 'csv') is-invalid @enderror">
                    @error('csv', 'csv')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div class="form-text">Up to {{ \App\Services\Csv\CsvFile::MAX_ROWS }} rows. You'll see a preview before anything is saved.</div>

                    <details class="mt-3">
                        <summary>What goes in each column</summary>
                        <table class="table table-sm mt-2">
                            <tbody>
                                @foreach ($columns as $name => [$required, $explanation])
                                    <tr>
                                        <td><code class="code">{{ $name }}</code></td>
                                        <td>{{ $explanation }}{{ $required ? '' : ' Can be left empty.' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>

                    @foreach ($names ?? [] as $heading => $list)
                        <details class="mt-2">
                            <summary>{{ $heading }}</summary>
                            <ul class="csv-names">
                                @foreach ($list as $name)
                                    <li>{{ $name }}</li>
                                @endforeach
                            </ul>
                        </details>
                    @endforeach
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Preview</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if ($errors->csv->any())
    @push('scripts')
        <script>
            bootstrap.Modal.getOrCreateInstance('#csvUploadModal').show();
        </script>
    @endpush
@endif
