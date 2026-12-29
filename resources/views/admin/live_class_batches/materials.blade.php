{{-- $owner ("batches/4" or "live-classes/9"), $kind ("batch" or "class"): videos and documents; filled in by resources/js/admin-materials.js --}}
<div class="card mb-4" id="materials" data-owner="{{ $owner }}" data-kind="{{ $kind }}">
    <div class="card-header">
        <h5 class="mb-0">Videos and documents for this {{ $kind }}</h5>
    </div>
    <div class="card-body">
        <div class="alert d-none" id="matMessage" role="alert"></div>
        <ul class="list-group mb-4 d-none" id="matList"></ul>
        <p class="text-muted" id="matNote">Loading...</p>

        <form id="matForm" class="d-none">
            <div id="matPick">
                <label class="form-label" for="matFiles">Add videos or documents</label>
                <input type="file" id="matFiles" class="form-control" multiple>
                <div class="form-text" id="matHint"></div>
            </div>
            <ul class="list-group mt-3 d-none" id="matQueue"></ul>
            <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
                <button type="submit" class="btn btn-primary d-none" id="matUpload"></button>
                <button type="button" class="btn btn-secondary d-none" id="matStop">Stop</button>
                <span class="text-muted d-none" id="matWait">Keep this page open until it finishes.</span>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    @vite('resources/js/admin-materials.js')
@endpush
