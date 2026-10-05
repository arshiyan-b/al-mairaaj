@php
    $formId = isset($video) ? 'editVideoForm' . $video->id : 'addVideoForm';
    $providers = \App\Models\CourseVideo::PROVIDERS;
    if (isset($video) && $video->video_provider === 'upload') {
        $providers += \App\Models\CourseVideo::LEGACY_PROVIDERS;
    }
    $currentProvider = old('video_provider', $video->video_provider ?? 'local');
    $maxMb = intdiv(\App\Services\RecordedCourseService::MAX_UPLOAD_KB, 1024);
@endphp

<div class="mb-3">
    <label class="form-label">Title</label>
    <input type="text" name="title" class="form-control"
        value="{{ old('title', $video->title ?? '') }}" required>
</div>

<div class="mb-3">
    <label class="form-label">Description</label>
    <textarea name="description" class="form-control" rows="2">{{ old('description', $video->description ?? '') }}</textarea>
</div>

<div class="mb-3">
    <label class="form-label">Where should this lecture be uploaded?</label>
    <div class="d-flex flex-column gap-1">
        @foreach ($providers as $value => $label)
            <div class="form-check">
                <input class="form-check-input video-provider-radio" type="radio" name="video_provider"
                    id="{{ $formId }}-provider-{{ $value }}" value="{{ $value }}" data-form="{{ $formId }}"
                    {{ $currentProvider === $value ? 'checked' : '' }} required>
                <label class="form-check-label" for="{{ $formId }}-provider-{{ $value }}">
                    {{ $label }}
                    @if ($value === 'local')
                        <span class="text-muted small">- saved in the server's private folder, streamed only to signed-in users</span>
                    @endif
                </label>
            </div>
        @endforeach
    </div>
</div>

<div class="mb-3 video-id-field" id="{{ $formId }}-video-id-field">
    <label class="form-label">Video ID / URL</label>
    <input type="text" name="video_id" class="form-control"
        value="{{ old('video_id', (isset($video) && ! $video->isStoredFile()) ? $video->video_id : '') }}"
        placeholder="e.g. 1016625668 for Vimeo, or the YouTube video ID">
</div>

<div class="mb-3 video-file-field" id="{{ $formId }}-video-file-field" style="display: none;">
    <label class="form-label">Lecture File <span class="text-muted small">(MP4 / WebM / MOV, up to {{ $maxMb / 1024 }} GB)</span></label>
    <input type="file" name="video_file" class="form-control video-file-input" data-form="{{ $formId }}"
        accept="video/mp4,video/webm,video/quicktime">
    @if (isset($video) && $video->video_provider === 'local')
        <div class="form-text">
            Current file: {{ $video->original_filename ?? basename($video->video_id) }}
            @if ($video->file_size) ({{ number_format($video->file_size / 1048576, 1) }} MB) @endif.
            Choosing a new one replaces it.
        </div>
    @endif
</div>

<div class="row mb-3">
    <div class="col-md-4">
        <label class="form-label">Duration (seconds)</label>
        <input type="number" min="0" name="duration_seconds" class="form-control duration-input" data-form="{{ $formId }}"
            value="{{ old('duration_seconds', $video->duration_seconds ?? '') }}">
        <div class="form-text">Filled in automatically for local files.</div>
    </div>

    <div class="col-md-4">
        <label class="form-label">Sort Order</label>
        <input type="number" min="0" name="sort_order" class="form-control"
            value="{{ old('sort_order', $video->sort_order ?? 0) }}">
    </div>

    <div class="col-md-4">
        <label class="form-label">Status</label>
        <select name="status" class="form-control" required>
            @foreach (['draft' => 'Draft', 'published' => 'Published'] as $value => $label)
                <option value="{{ $value }}"
                    {{ old('status', $video->status ?? 'draft') === $value ? 'selected' : '' }}>
                    {{ $label }}
                </option>
            @endforeach
        </select>
    </div>
</div>

<div class="alert alert-info py-2 small mb-0 upload-progress-note" id="{{ $formId }}-uploading" style="display: none;">
    <span class="spinner-border spinner-border-sm me-2"></span>
    Uploading lecture - large files can take several minutes. Please keep this page open.
</div>

<script>
    (function () {
        const formId = "{{ $formId }}";
        const radios = document.querySelectorAll('.video-provider-radio[data-form="' + formId + '"]');
        const idField = document.getElementById(formId + '-video-id-field');
        const fileField = document.getElementById(formId + '-video-file-field');
        const fileInput = document.querySelector('.video-file-input[data-form="' + formId + '"]');
        const durationInput = document.querySelector('.duration-input[data-form="' + formId + '"]');
        const uploadingNote = document.getElementById(formId + '-uploading');
        const form = fileInput.closest('form');

        function selectedProvider() {
            const checked = Array.from(radios).find((r) => r.checked);
            return checked ? checked.value : null;
        }

        function toggle() {
            const isFile = ['local', 'upload'].includes(selectedProvider());
            idField.style.display = isFile ? 'none' : 'block';
            fileField.style.display = isFile ? 'block' : 'none';
        }

        radios.forEach((r) => r.addEventListener('change', toggle));
        toggle();

        // Read the lecture's length from the file itself so per-minute
        // pricing has an accurate duration without manual entry.
        fileInput.addEventListener('change', function () {
            const file = fileInput.files[0];
            if (!file) return;

            const probe = document.createElement('video');
            probe.preload = 'metadata';
            probe.onloadedmetadata = function () {
                URL.revokeObjectURL(probe.src);
                if (isFinite(probe.duration)) {
                    durationInput.value = Math.round(probe.duration);
                }
            };
            probe.src = URL.createObjectURL(file);
        });

        form.addEventListener('submit', function () {
            if (selectedProvider() === 'local' && fileInput.files.length) {
                uploadingNote.style.display = 'block';
                form.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = true; });
            }
        });
    })();
</script>
