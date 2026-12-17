@if ($isEditor)
@php
\Layout::header($editId > 0 ? 'Edit item #' . $editId : 'New item', 'faqs', 'Questions, answers and guided-flow
buttons');
@endphp

<p><a href="{{ route('admin.faqs') }}">&larr; Back to the list</a></p>

<form method="POST" action="{{ route('admin.faqs.action') }}" class="card-panel">
    @csrf
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="{{ (int) $f['id'] }}">
    <div class="row g-3">
        <div class="col-md-4">
            <label class="form-label" for="kind">Type</label>
            <select class="form-select" id="kind" name="kind">
                @foreach ($kindLabels as $k => $label)
                <option value="{{ $k }}" {{ (int) $f['kind']===$k ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <div class="form-text">FAQ: answers typed questions. Flow button: reached by clicking. System message:
                fallback / error texts (keys <code>fallback</code>, <code>error_input</code>,
                <code>error_timeout</code>, <code>error_external</code>).
            </div>
        </div>
        <div class="col-md-8">
            <label class="form-label" for="user_question">Question or button text</label>
            <input class="form-control" id="user_question" name="user_question"
                value="{{ (string) $f['user_question'] }}" maxlength="2000">
        </div>
        <div class="col-12">
            <label class="form-label" for="bot_response">Answer</label>
            <textarea class="form-control" id="bot_response" name="bot_response" rows="6"
                maxlength="8000">{{ (string) $f['bot_response'] }}</textarea>
            <div class="form-text">Use <code>@{{name|there}}</code>, <code>@{{course}}</code>, <code>@{{email}}</code>,
                <code>@{{site_name}}</code>, <code>@{{support_email}}</code>, <code>@{{office_hours}}</code>,
                <code>@{{office_status}}</code> or any captured variable. Formatting: <code>**bold**</code>,
                <code>[text](https://link)</code>.
            </div>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="parent_id">Shown as a button under</label>
            <select class="form-select" id="parent_id" name="parent_id">
                <option value="0">— top level —</option>
                @foreach ($rows as $r)
                @if (!in_array((int) $r['id'], $blocked, true) && (int) $r['kind'] !== 3)
                <option value="{{ (int) $r['id'] }}" {{ (int) ($f['parent_id'] ?? 0)===(int) $r['id'] ? 'selected' : ''
                    }}>
                    #{{ (int) $r['id'] }} · {{ \Util::truncate((string) $r['user_question'], 60) }}
                </option>
                @endif
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="sort_order">Order</label>
            <input class="form-control" id="sort_order" name="sort_order" type="number"
                value="{{ (int) $f['sort_order'] }}">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="system_key">Key (optional)</label>
            <input class="form-control" id="system_key" name="system_key"
                value="{{ (string) ($f['system_key'] ?? '') }}" maxlength="50">
        </div>
        <div class="col-12 d-flex flex-wrap gap-4">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="is_suggestion" name="is_suggestion" value="1" {{
                    (int) $f['is_suggestion'] ? 'checked' : '' }}>
                <label class="form-check-label" for="is_suggestion">Show as a button under its parent</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="is_welcome" name="is_welcome" value="1" {{ (int)
                    $f['is_welcome'] ? 'checked' : '' }}>
                <label class="form-check-label" for="is_welcome">This is the welcome message</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="is_handover" name="is_handover" value="1" {{ (int)
                    $f['is_handover'] ? 'checked' : '' }}>
                <label class="form-check-label" for="is_handover">Marks the chat as "hand-over requested"</label>
            </div>
        </div>
        <div class="col-12">
            <hr class="my-1">
            <strong>Advanced</strong>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="keywords">Extra trigger words (comma separated)</label>
            <input class="form-control" id="keywords" name="keywords" value="{{ (string) ($f['keywords'] ?? '') }}"
                maxlength="500" placeholder="help, not sure, confused">
            <div class="form-text">If a visitor's message contains one of these words, this item is shown.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="capture_var">Remember the visitor's choice as</label>
            <input class="form-control" id="capture_var" name="capture_var"
                value="{{ (string) ($f['capture_var'] ?? '') }}" maxlength="40" placeholder="background">
            <div class="form-text">When this button is clicked, its text is stored under this name and can be used as
                <code>@{{background}}</code> or in routing rules.
            </div>
        </div>
        <div class="col-12">
            <label class="form-label" for="route_rules">Routing rules (JSON, optional)</label>
            <textarea class="form-control mono" id="route_rules" name="route_rules"
                rows="3">{{ (string) ($f['route_rules'] ?? '') }}</textarea>
            <div class="form-text">Show another item instead when a remembered value matches:
                <code>[{"if":{"course":"Full Stack Development"},"goto_key":"tech_fullstack"}]</code>
            </div>
        </div>
    </div>
    <div class="mt-3 d-flex gap-2">
        <button class="btn btn-primary" type="submit">Save</button>
        <a class="btn btn-ghost" href="{{ route('admin.faqs') }}">Cancel</a>
    </div>
</form>

@php
\Layout::footer();
@endphp
@else
@php
\Layout::header('FAQs & Flow', 'faqs', 'The answers and guided conversation of your chatbot');
@endphp

@if (!empty($pendingFaqs))
<div class="card-panel mb-4 border-warning">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0 text-warning"><i class="fa-solid fa-sparkles"></i> Pending AI-Learned FAQ Candidates ({{
            count($pendingFaqs) }})</h2>
        <small class="text-muted">Review and approve new facts discovered via Online Fallback</small>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Question</th>
                    <th>Extracted Answer</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($pendingFaqs as $pf)
                <tr>
                    <td class="fw-semibold">{{ $pf['user_question'] }}</td>
                    <td>{{ $pf['bot_response'] }}</td>
                    <td class="text-end text-nowrap">
                        <form method="post" action="{{ route('admin.faqs.action') }}" class="d-inline">
                            @csrf
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="id" value="{{ $pf['id'] }}">
                            <button class="btn btn-sm btn-success" type="submit">
                                <i class="fa-solid fa-check"></i> Approve
                            </button>
                        </form>
                        <form method="post" action="{{ route('admin.faqs.action') }}" class="d-inline"
                            onsubmit="return confirm('Reject and remove this candidate?');">
                            @csrf
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="{{ $pf['id'] }}">
                            <button class="btn btn-sm btn-ghost text-danger" type="submit">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="card-panel">
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <a class="btn btn-primary" href="{{ route('admin.faqs', ['new' => 1]) }}"><i class="fa-solid fa-plus"></i> New
            item</a>
        <a class="btn btn-ghost" href="{{ route('admin.faqs', ['export' => 1]) }}"><i class="fa-solid fa-download"></i>
            Export flow</a>
        @if ($isAdmin)
        <form method="POST" action="{{ route('admin.faqs.action') }}" enctype="multipart/form-data"
            class="d-flex gap-2 align-items-center"
            data-confirm="Import adds the items from the file to this business. Continue?">
            @csrf
            <input type="hidden" name="action" value="import">
            <input class="form-control form-control-sm" type="file" name="file" accept=".json,application/json"
                required>
            <button class="btn btn-ghost btn-sm" type="submit">Import</button>
        </form>
        @endif
        <span class="ms-auto text-muted small">{{ count($rows) }} items</span>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-tree"
            type="button">Guided flow</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-all" type="button">All
            items</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-system" type="button">System
            messages ({{ count($system) }})</button></li>
</ul>

<div class="tab-content">
    <div class <div class="tab-pane fade show active" id="tab-tree">
        <div class="card-panel tree">
            @if ($roots === [])
            <p class="text-muted mb-0">Nothing here yet. Create a welcome message and some buttons to guide visitors.
            </p>
            @else
            {!! $treeHtml !!}
            @endif
        </div>
    </div>

    <div class="tab-pane fade" id="tab-all">
        <div class="card-panel">
            <input class="form-control mb-3" data-filter="#allTable" placeholder="Filter…" aria-label="Filter items">
            <div class="tbl-wrap">
                <table class="table" id="allTable">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Question / button</th>
                            <th>Answer</th>
                            <th>Type</th>
                            <th>Under</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                        <tr>
                            <td>{{ (int) $r['id'] }}</td>
                            <td>{{ \Util::truncate((string) $r['user_question'], 60) }}</td>
                            <td class="text-muted">{{ \Util::truncate((string) $r['bot_response'], 70) }}</td>
                            <td><span class="badge-pill badge-info">{{ $kindLabels[(int) $r['kind']] ?? '?' }}</span>
                            </td>
                            <td>{{ $r['parent_id'] !== null ? '#' . (int) $r['parent_id'] : '—' }}</td>
                            <td class="text-nowrap">
                                <a class="btn btn-sm btn-ghost"
                                    href="{{ route('admin.faqs', ['edit' => (int) $r['id']]) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.faqs.action') }}" class="d-inline"
                                    data-confirm="Delete this item and everything under it?">
                                    @csrf
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="{{ (int) $r['id'] }}">
                                    <button class="btn btn-sm btn-outline-danger" type="submit"><i
                                            class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-system">
        <div class="card-panel">
            <p class="text-muted">Texts the bot uses when it cannot answer or something goes wrong.</p>
            <table class="table">
                <tbody>
                    @forelse ($system as $r)
                    <tr>
                        <td class="mono">{{ (string) ($r['system_key'] ?? '—') }}</td>
                        <td>{{ \Util::truncate((string) $r['bot_response'], 100) }}</td>
                        <td class="text-end"><a class="btn btn-sm btn-ghost"
                                href="{{ route('admin.faqs', ['edit' => (int) $r['id']]) }}">Edit</a></td>
                    </tr>
                    @empty
                    <tr>
                        <td class="text-muted">No system messages yet. Add one of type "System message" with key
                            <code>fallback</code>.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@php
\Layout::footer();
@endphp
@endif
