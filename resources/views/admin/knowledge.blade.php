@php
\Layout::header('Business Knowledge', 'knowledge', 'Approved product, service and policy knowledge for AI answers');
@endphp

<div class="row g-3">
    <div class="col-lg-5">
        <form method="POST" action="{{ route('admin.knowledge.action') }}" enctype="multipart/form-data"
            class="card-panel">
            <h2>{{ $editDoc ? 'Edit Knowledge #' . $editDoc['id'] : 'Add Business Knowledge' }}</h2>
            @csrf
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="{{ (int) ($editDoc['id'] ?? 0) }}">

            <div class="mb-3">
                <label class="form-label" for="title">Document Title</label>
                <input class="form-control" id="title" name="title" value="{{ (string) ($editDoc['title'] ?? '') }}"
                    maxlength="200" placeholder="Refund & Return Policy" required>
            </div>

            <div class="mb-3">
                <label class="form-label" for="category">Category (optional)</label>
                <input class="form-control" id="category" name="category"
                    value="{{ (string) ($editDoc['category'] ?? '') }}" maxlength="100"
                    placeholder="Policies, Products, Pricing">
            </div>

            @if (!$editDoc)
            <div class="mb-3">
                <label class="form-label" for="doc_file">Upload File (optional: .txt, .md, .csv, .json)</label>
                <input class="form-control" id="doc_file" name="doc_file" type="file" accept=".txt,.md,.csv,.json">
                <div class="form-text">Upload a file or paste the content directly below.</div>
            </div>
            @endif

            <div class="mb-3">
                <label class="form-label" for="raw_content">Approved Business Content</label>
                <textarea class="form-control" id="raw_content" name="raw_content" rows="8"
                    placeholder="Write clear facts about your products, eligibility, pricing, or policies...">{{ (string) ($editDoc['raw_content'] ?? '') }}</textarea>
                <div class="form-text">Automatically split into searchable chunks. Only this client's AI can access this
                    data.</div>
            </div>

            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" {{
                    $editDoc===null || (int) $editDoc['is_active']===1 ? 'checked' : '' }}>
                <label class="form-check-label" for="is_active">Active for AI Retrieval</label>
            </div>

            <div class="d-flex gap-2">
                <button class="btn btn-primary" type="submit">Save &amp; Index</button>
                @if ($editDoc)
                <a class="btn btn-ghost" href="{{ route('admin.knowledge') }}">Cancel</a>
                @endif
            </div>
        </form>
    </div>

    <div class="col-lg-7">
        <div class="card-panel">
            <h2>Client Knowledge Base</h2>
            <div class="tbl-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Chunks</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($documents as $doc)
                        <tr>
                            <td>
                                <strong>{{ (string) $doc['title'] }}</strong><br>
                                <small class="text-muted">{{ strtoupper((string) $doc['source_type']) }} · {{
                                    \Util::formatDate((string) $doc['created_at']) }}</small>
                            </td>
                            <td>{{ (string) ($doc['category'] ?: '—') }}</td>
                            <td><span class="badge-pill badge-info">{{ (int) $doc['chunk_count'] }}</span></td>
                            <td>
                                <span
                                    class="badge-pill {{ (int) $doc['is_active'] ? 'badge-active' : 'badge-inactive' }}">
                                    {{ (int) $doc['is_active'] ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-nowrap">
                                <a class="btn btn-sm btn-ghost"
                                    href="{{ route('admin.knowledge', ['edit' => (int) $doc['id']]) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.knowledge.action') }}" class="d-inline"
                                    data-confirm="Delete this knowledge document and its indexed chunks?">
                                    @csrf
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="{{ (int) $doc['id'] }}">
                                    <button class="btn btn-sm btn-outline-danger" type="submit"><i
                                            class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="text-muted text-center">No business knowledge documents uploaded yet.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@php
\Layout::footer();
@endphp
