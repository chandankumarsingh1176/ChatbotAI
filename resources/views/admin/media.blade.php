@php
\Layout::header('Rich Media Content', 'media', 'Manage Text, Images, Videos (max 30s), and PDFs for Web Chat &
WhatsApp.');
@endphp

<div class="card-panel mb-4">
    <h2 class="mb-3">Content Type Controls</h2>
    <form method="post" action="{{ route('admin.media.action') }}" class="d-flex flex-wrap align-items-center gap-4">
        @csrf
        <input type="hidden" name="action" value="toggle_channels">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" id="enable_media_text" name="enable_media_text" value="1" {{
                ($s['enable_media_text'] ?? '1' )==='1' ? 'checked' : '' }}>
            <label class="form-check-label" for="enable_media_text">Text Content</label>
        </div>
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" id="enable_media_image" name="enable_media_image" value="1"
                {{ ($s['enable_media_image'] ?? '1' )==='1' ? 'checked' : '' }}>
            <label class="form-check-label" for="enable_media_image">Images</label>
        </div>
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" id="enable_media_video" name="enable_media_video" value="1"
                {{ ($s['enable_media_video'] ?? '1' )==='1' ? 'checked' : '' }}>
            <label class="form-check-label" for="enable_media_video">Videos (&le; 30s)</label>
        </div>
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" id="enable_media_pdf" name="enable_media_pdf" value="1" {{
                ($s['enable_media_pdf'] ?? '1' )==='1' ? 'checked' : '' }}>
            <label class="form-check-label" for="enable_media_pdf">PDF Files</label>
        </div>
        <button type="submit" class="btn btn-sm btn-primary ms-auto">Save Controls</button>
    </form>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card-panel">
            <h2>Add Rich Media Content</h2>
            <form method="post" action="{{ route('admin.media.action') }}" enctype="multipart/form-data"
                id="mediaUploadForm">
                @csrf
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="client_duration" id="client_duration" value="0">

                <div class="mb-3">
                    <label class="form-label" for="media_type">Content Type</label>
                    <select class="form-select" id="media_type" name="media_type" onchange="toggleMediaInputs()">
                        <option value="image">Image (JPG, PNG, WEBP, GIF)</option>
                        <option value="video">Video (MP4, WEBM, MOV — Max 30 seconds)</option>
                        <option value="pdf">PDF Document (.pdf)</option>
                        <option value="text">Text Snippet</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="title">Title</label>
                    <input class="form-control" id="title" name="title"
                        placeholder="e.g., Course Brochure 2026 or Campus Tour" required>
                </div>

                <div class="mb-3" id="fileInputGroup">
                    <label class="form-label" for="media_file">Upload File</label>
                    <input class="form-control" id="media_file" name="media_file" type="file"
                        accept=".jpg,.jpeg,.png,.webp,.gif" onchange="validateMediaFile(this)">
                    <small class="text-muted" id="fileHelpText">Allowed: JPG, PNG, WEBP, GIF.</small>
                    <div class="text-danger small mt-1 d-none" id="videoDurationError"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="keywords">Trigger Keywords (comma-separated)</label>
                    <input class="form-control" id="keywords" name="keywords"
                        placeholder="e.g., brochure, syllabus, fee structure, demo video">
                    <small class="text-muted">When a user asks about these words, the bot attaches this media.</small>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="description">Description / Caption</label>
                    <textarea class="form-control" id="description" name="description" rows="4"
                        placeholder="Write a helpful caption or text content..."></textarea>
                </div>

                <button class="btn btn-primary" type="submit" id="mediaSubmitBtn">
                    <i class="fa-solid fa-upload"></i> Save &amp; Approve Content
                </button>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card-panel">
            <h2>Managed Media Library</h2>
            @if (count($items) === 0)
            <p class="text-muted">No media content uploaded yet.</p>
            @else
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $item['title'] }}</div>
                                @if (!empty($item['keywords']))
                                <small class="text-muted d-block">Keywords: {{ $item['keywords'] }}</small>
                                @endif
                                @if (!empty($item['file_path']))
                                <a href="{{ asset($item['file_path']) }}" target="_blank"
                                    class="small text-primary">Preview File &nearr;</a>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border text-uppercase">{{ $item['media_type']
                                    }}</span>
                                @if ($item['media_type'] === 'video' && !empty($item['duration_sec']))
                                <small class="d-block text-muted">{{ $item['duration_sec'] }}s</small>
                                @endif
                            </td>
                            <td>
                                @if ((int) $item['is_active'] === 1 && (int) $item['is_approved'] === 1)
                                <span class="badge-pill badge-active">Active &amp; Approved</span>
                                @else
                                <span class="badge-pill bg-secondary text-white">Inactive</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <form method="post" action="{{ route('admin.media.action') }}" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="action" value="toggle_active">
                                    <input type="hidden" name="id" value="{{ $item['id'] }}">
                                    <button class="btn btn-sm btn-ghost" type="submit" title="Activate / Deactivate">
                                        <i class="fa-solid fa-power-off"></i>
                                    </button>
                                </form>
                                <form method="post" action="{{ route('admin.media.action') }}" class="d-inline"
                                    onsubmit="return confirm('Delete this media item permanently?');">
                                    @csrf
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="{{ $item['id'] }}">
                                    <button class="btn btn-sm btn-ghost text-danger" type="submit" title="Delete">
                                        <i class="fa-regular fa-trash-can"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>
</div>
<script>
    function toggleMediaInputs() {
    const type = document.getElementById('media_type').value;
    const fileGroup = document.getElementById('fileInputGroup');
    const fileInput = document.getElementById('media_file');
    const help = document.getElementById('fileHelpText');
    const err = document.getElementById('videoDurationError');
    const btn = document.getElementById('mediaSubmitBtn');

    err.classList.add('d-none');
    btn.disabled = false;
    fileInput.value = '';
    document.getElementById('client_duration').value = '0';

    if (type === 'text') {
        fileGroup.classList.add('d-none');
    } else {
        fileGroup.classList.remove('d-none');
        if (type === 'image') {
            fileInput.accept = '.jpg,.jpeg,.png,.webp,.gif';
            help.textContent = 'Allowed: JPG, PNG, WEBP, GIF.';
        } else if (type === 'video') {
            fileInput.accept = '.mp4,.webm,.mov';
            help.textContent = 'Allowed: MP4, WEBM, MOV. Maximum duration: 30 seconds.';
        } else if (type === 'pdf') {
            fileInput.accept = '.pdf';
            help.textContent = 'Allowed: PDF document (.pdf).';
        }
    }
}

function validateMediaFile(input) {
    const type = document.getElementById('media_type').value;
    const err = document.getElementById('videoDurationError');
    const btn = document.getElementById('mediaSubmitBtn');
    err.classList.add('d-none');
    btn.disabled = false;

    if (type !== 'video' || !input.files || !input.files[0]) {
        return;
    }

    const file = input.files[0];
    const video = document.createElement('video');
    video.preload = 'metadata';
    video.onloadedmetadata = function() {
        window.URL.revokeObjectURL(video.src);
        const dur = Math.ceil(video.duration || 0);
        document.getElementById('client_duration').value = dur;
        if (dur > 30) {
            err.textContent = 'Video rejected: Duration is ' + dur + ' seconds. Maximum allowed is 30 seconds.';
            err.classList.remove('d-none');
            btn.disabled = true;
        }
    };
    video.src = URL.createObjectURL(file);
}
</script>

@php
\Layout::footer();
@endphp

