@php
\Layout::header('Business Knowledge', 'knowledge', 'Upload approved business policies, product catalogs, pricing, and
FAQs.');
@endphp

@if ($previewDoc)
<div class="card-panel mb-4 border-primary">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="mb-0">Indexed Chunks: {{ $previewDoc['title'] }}</h2>
            @if ((int) ($d['is_active'] ?? 1) === 1)
            <span class="badge-pill badge-active">Active</span>
            @else
            <span class="badge-pill bg-secondary text-white">Disabled</span>
            @endif

        </div>
        <a href="{{ route('admin.knowledge') }}" class="btn btn-sm btn-ghost">Close Preview</a>
    </div>
    <div class="row g-2">
        @foreach ($previewChunks as $chunk)
        <div class="col-md-6">
            <div class="p-3 border rounded bg-light h-100">
                <div class="fw-bold small text-primary mb-1">Chunk #{{ (int) $chunk['chunk_index'] + 1 }}</div>
                <div class="small" style="white-space: pre-wrap;">{{ $chunk['content'] }}</div>
            </div>
        </div>
        @endforeach
    </div>
</div>
@endif

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card-panel">
            <h2>Add Knowledge Document</h2>
            <form method="post" action="{{ route('admin.knowledge.action') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="action" value="create">
                <div class="mb-3">
                    <label class="form-label" for="title">Document Title</label>
                    <input class="form-control" id="title" name="title" placeholder="e.g., Refund Policy & Pricing 2026"
                        required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="doc_file">Upload File (optional: .txt, .md, .csv, .json)</label>
                    <input class="form-control" id="doc_file" name="doc_file" type="file" accept=".txt,.md,.csv,.json">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="content">Or Paste Business Content</label>
                    <textarea class="form-control" id="content" name="content" rows="7"
                        placeholder="Paste approved product details, hours, policies, or service rules here..."></textarea>
                </div>
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-plus"></i> Save &amp; Index
                    Knowledge</button>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card-panel">
            <h2>Indexed Knowledge Documents</h2>
            @if (count($docs) === 0)
            <p class="text-muted">No knowledge documents added yet.</p>
            @else
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Status</th>
                            <th>Chunks</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($docs as $d)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $d['title'] }}</div>
                                <small class="text-muted">Updated: {{ $d['updated_at'] ?? $d['created_at'] }}</small>
                            </td>
                            <td>
                                @if (($d['is_active'] ?? 1) ===1)
                                <span class="badge-pill badge-active">Active</span>
                                @else
                                <span class="badge-pill bg-secondary text-white">Disabled</span>
                                @endif
                            </td>
                            <td><span class="mono">{{ (int) $d['chunk_count'] }}</span></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.knowledge', ['view' => $d['id']]) }}"
                                    class="btn btn-sm btn-ghost" title="Inspect Chunks">
                                    <i class="fa-regular fa-eye"></i>
                                </a>
                                <form method="post" action="{{ route('admin.knowledge.action') }}" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="{{ $d['id'] }}">
                                    <button class="btn btn-sm btn-ghost" type="submit" title="Enable / Disable">
                                        <i class="fa-solid fa-power-off"></i>
                                    </button>
                                </form>
                                <form method="post" action="{{ route('admin.knowledge.action') }}" class="d-inline"
                                    onsubmit="return confirm('Delete this document and its indexed chunks?');">
                                    @csrf
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="{{ $d['id'] }}">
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

@php
\Layout::footer();
@endphp
