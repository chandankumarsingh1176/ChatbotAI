@php
\Layout::header('Activity Log', 'activity', 'Who did what in the admin panel');
@endphp

<div class="card-panel">
    <form class="row g-2 mb-3" method="GET" action="{{ route('admin.activity') }}">
        <div class="col-md-4">
            <select class="form-select" name="action" aria-label="Action">
                <option value="">All actions</option>
                @foreach ($labels as $id => $label)
                <option value="{{ $id }}" {{ $action===$id ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <select class="form-select" name="user" aria-label="User">
                <option value="0">All team members</option>
                @foreach ($users as $u)
                <option value="{{ (int) $u['id'] }}" {{ $userId===(int) $u['id'] ? 'selected' : '' }}>{{ (string)
                    $u['name'] }}</option>
                @endforeach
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
                    <th>When</th>
                    <th>Who</th>
                    <th>Action</th>
                    <th>Details</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                @php
                $sev = \Activity::severity((int) $r['action']);
                @endphp
                <tr>
                    <td class="text-nowrap">{{ \Util::formatDate((string) $r['created_at'], 'd M Y H:i:s') }}</td>
                    <td>
                        {{ (string) $r['name'] }}<br>
                        <small class="text-muted">{{ (string) $r['email'] }}</small>
                    </td>
                    <td>
                        <span class="badge-pill {{ $sev === 'Warning' ? 'badge-warning' : 'badge-info' }}">
                            {{ $labels[(int) $r['action']] ?? 'Action ' . (int) $r['action'] }}
                        </span>
                    </td>
                    <td>{{ (string) ($r['details'] ?? '') }}</td>
                    <td class="mono">{{ (string) ($r['ip_address'] ?? '') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-muted">No activity recorded.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-3">
        {!! \Layout::pager($page, $pages, http_build_query(['action' => $action ?? '', 'user' => $userId ?: ''])) !!}
    </div>
</div>

@php
\Layout::footer();
@endphp
