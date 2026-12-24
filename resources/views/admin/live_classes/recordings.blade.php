{{-- Class recordings; filled in by resources/js/admin-recordings.js --}}
<div class="card shadow-sm border-0 mb-4" id="recordings" data-class-id="{{ $liveClass->id }}" data-class-title="{{ $liveClass->title }}">
    <div class="card-header bg-white border-bottom">
        <h5 class="mb-0"><i class="bi bi-camera-reels me-2"></i> Class Recording</h5>
    </div>
    <div class="card-body">
        <div class="alert d-none" id="recMessage" role="alert"></div>
        <ul class="list-group mb-3 d-none" id="recList"></ul>
        <p class="text-muted mb-0" id="recNote">Loading...</p>

        <form id="recForm" class="d-none">
            <div class="row g-3 align-items-end">
                <div class="col-lg-5">
                    <label class="form-label" for="recFile">Video file</label>
                    <input type="file" id="recFile" class="form-control" required accept="video/mp4,video/quicktime,video/webm,.mp4,.mov,.m4v,.webm">
                </div>
                <div class="col-lg-5">
                    <label class="form-label" for="recTitle">Title students will see</label>
                    <input type="text" id="recTitle" class="form-control" required maxlength="255">
                </div>
                <div class="col-lg-2">
                    <button type="submit" class="btn btn-primary w-100">Upload</button>
                </div>
            </div>
            <div class="form-text" id="recHint"></div>
        </form>

        <div id="recProgress" class="d-none">
            <div class="d-flex justify-content-between gap-3 mb-2">
                <strong class="text-break" id="recName"></strong>
                <button type="button" class="btn btn-sm btn-secondary" id="recStop">Stop</button>
            </div>
            <div class="progress" role="progressbar" aria-label="Upload progress" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar"></div>
            </div>
            <div class="form-text" id="recStatus"></div>
        </div>
    </div>
</div>

@push('scripts')
    @vite('resources/js/admin-recordings.js')
@endpush
