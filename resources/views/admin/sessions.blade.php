@if ($detailId > 0)
@php
\Layout::header('Conversation #' . $detailId, 'sessions', 'Full transcript and visitor details');
@endphp

<p><a href="{{ route('admin.sessions') }}">&larr; All conversations</a></p>
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card-panel">
            <h2>Transcript</h2>
            @if ($messages === [])
            <p class="text-muted">No messages.</p>
            @endif
            @foreach ($messages as $m)
            @php
            $isVisitor = (int) $m['sender'] === \ChatEngine::SENDER_VISITOR;
            @endphp
            <div class="chat-line {{ $isVisitor ? 'visitor' : 'bot' }}">
                <small>
                    {{ $isVisitor ? 'Visitor' : 'Bot' }} · {{ \Util::formatDate((string) $m['timestamp'], 'd M H:i:s')
                    }}
                    @if (!empty($m['source']))
                    · {{ (string) $m['source'] }}
                    @endif
                </small>
                {{ (string) $m['message'] }}
            </div>
            @endforeach
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card-panel">
            <h2>Visitor</h2>
            <dl class="mb-3">
                <dt>Name</dt>
                <dd>{{ (string) ($session['full_name'] ?: '—') }}</dd>
                <dt>E-mail</dt>
                <dd>{{ (string) ($session['email'] ?: '—') }}</dd>
                <dt>Phone</dt>
                <dd>{{ (string) ($session['mobile'] ?: '—') }}</dd>
                <dt>Interested in</dt>
                <dd>{{ (string) ($session['selected_course'] ?: '—') }}</dd>
                @foreach ($extra as $k => $v)
                <dt>{{ ucfirst(str_replace('_', ' ', (string) $k)) }}</dt>
                <dd>{{ (string) $v }}</dd>
                @endforeach
                <dt>Location</dt>
                <dd>{{ trim(($session['city'] ?? '') . ', ' . ($session['country'] ?? ''), ', ') ?: '—' }}</dd>
                <dt>IP address</dt>
                <dd class="mono">{{ (string) ($session['ip_address'] ?? $session['user_ip'] ?? '—') }}</dd>
                <dt>Started</dt>
                <dd>{{ \Util::formatDate((string) $session['started_at']) }}</dd>
            </dl>

            <form method="POST" action="{{ route('admin.sessions.action') }}" class="d-grid gap-2">
                @csrf
                <input type="hidden" name="id" value="{{ $detailId }}">
                @if ((int) $session['status'] === \ChatEngine::STATUS_HANDOVER)
                <button class="btn btn-primary" name="action" value="resolve">Mark hand-over as handled</button>
                @endif
                @if ((int) $session['status'] !== \ChatEngine::STATUS_CLOSED)
                <button class="btn btn-ghost" name="action" value="close">Close conversation</button>
                @endif
                @if ($isAdmin)
                <button class="btn btn-outline-danger" name="action" value="delete"
                    onclick="return confirm('Delete this conversation and its visitor record permanently?')">Delete</button>
                @endif
            </form>
        </div>
    </div>
</div>

@php
\Layout::footer();
@endphp
@else
@php
\Layout::header('Chat Sessions', 'sessions', 'Every conversation your visitors have had');
@endphp

<div class="card-panel">
    <form class="row g-2 mb-3" method="GET" action="{{ route('admin.sessions') }}">
        <div class="col-md-5">
            <input class="form-control" name="q" value="{{ $q }}" placeholder="Search name, e-mail or message text">
        </div>
        <div class="col-md-3">
            <select class="form-select" name="status">
                <option value="">All statuses</option>
                <option value="1" {{ $status===1 ? 'selected' : '' }}>Active</option>
                <option value="2" {{ $status===2 ? 'selected' : '' }}>Hand-over requested</option>
                <option value="0" {{ $status===0 ? 'selected' : '' }}>Closed</option>
            </select>
        </div>
        <div class="col-auto">
            <button class="btn btn-primary" type="submit">Filter</button>
        </div>
    </form>

    <div class="tbl-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Started</th>
                    <th>Visitor</th>
                    <th>Location</th>
                    <th>Msgs</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                <tr>
                    <td>{{ (int) $r['id'] }}</td>
                    <td>{{ \Util::formatDate((string) $r['started_at']) }}</td>
                    <td>
                        {{ (string) ($r['full_name'] ?: 'Anonymous') }}<br>
                        <small class="text-muted">{{ (string) ($r['email'] ?? '') }}</small>
                    </td>
                    <td>{{ (string) ($r['city'] ?? '—') }}</td>
                    <td>{{ (int) $r['msgs'] }}</td>
                    <td>
                        @if ((int) $r['status'] === \ChatEngine::STATUS_HANDOVER)
                        <span class="badge-pill badge-warning">Hand-over</span>
                        @elseif ((int) $r['status'] === \ChatEngine::STATUS_ACTIVE)
                        <span class="badge-pill badge-active">Active</span>
                        @else
                        <span class="badge-pill badge-inactive">Closed</span>
                        @endif
                    </td>
                    <td>
                        <a class="btn btn-sm btn-ghost"
                            href="{{ route('admin.sessions', ['id' => (int) $r['id']]) }}">Open</a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-muted text-center">No conversations found.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($pages > 1)
    <nav class="mt-3">
        <ul class="pagination pagination-sm mb-0">
            @for ($p = 1; $p <= $pages; $p++) <li class="page-item {{ $p === $page ? 'active' : '' }}">
                <a class="page-link"
                    href="{{ route('admin.sessions', ['page' => $p, 'q' => $q, 'status' => $status]) }}">{{ $p }}</a>
                </li>
                @endfor
        </ul>
    </nav>
    @endif
</div>

@php
\Layout::footer();
@endphp
@endif
