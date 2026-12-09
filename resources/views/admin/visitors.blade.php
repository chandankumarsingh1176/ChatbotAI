@php
\Layout::header('Leads & Visitors', 'visitors', 'People who chatted with your bot');
@endphp

<section class="row g-3 mb-3">
    {!! \Layout::stat('Records', number_format($total), 'users') !!}
    {!! \Layout::stat('Unique visitors (all time)', number_format($uniq), 'earth-americas') !!}
</section>

<div class="card-panel">
    <form class="row g-2 mb-3" method="GET" action="{{ route('admin.visitors') }}">
        <div class="col-md-5">
            <input class="form-control" name="q" value="{{ $q }}"
                placeholder="Search name, e-mail, phone, course, city">
        </div>
        <div class="col-auto form-check pt-2 ms-2">
            <input class="form-check-input" type="checkbox" name="leads" value="1" id="onlyLeads" {{ $onlyLeads
                ? 'checked' : '' }}>
            <label class="form-check-label" for="onlyLeads">Only people who left their details</label>
        </div>
        <div class="col-auto">
            <button class="btn btn-primary" type="submit">Filter</button>
        </div>
        <div class="col-auto">
            <a class="btn btn-ghost"
                href="{{ route('admin.visitors', ['q' => $q, 'leads' => $onlyLeads ? 1 : '', 'export' => 1]) }}">
                <i class="fa-solid fa-download"></i> Export CSV
            </a>
        </div>
    </form>

    <div class="tbl-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Name</th>
                    <th>Contact</th>
                    <th>Interested in</th>
                    <th>Details</th>
                    <th>Location</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                @php
                $extra = \Util::jsonDecode((string) ($r['extra'] ?? '')) ?? [];
                @endphp
                <tr>
                    <td>{{ \Util::formatDate((string) $r['created_at']) }}</td>
                    <td>{{ (string) ($r['full_name'] ?: 'Anonymous') }}</td>
                    <td>
                        {{ (string) ($r['email'] ?? '') }}<br>
                        <small class="text-muted">{{ (string) ($r['mobile'] ?? '') }}</small>
                    </td>
                    <td>{{ (string) ($r['selected_course'] ?? '') }}</td>
                    <td>
                        @foreach ($extra as $k => $v)
                        <span class="badge-pill badge-info" title="{{ (string) $k }}">{{ (string) $v }}</span>
                        @endforeach
                    </td>
                    <td>{{ trim(($r['city'] ?? '') . ', ' . ($r['country'] ?? ''), ', ') ?: '—' }}</td>
                    <td class="text-nowrap">
                        @if (!empty($r['session_id']))
                        <a class="btn btn-sm btn-ghost"
                            href="{{ route('admin.sessions', ['id' => (int) $r['session_id']]) }}">Chat</a>
                        @endif
                        @if ($isAdmin)
                        <form method="POST" action="{{ route('admin.visitors.action') }}" class="d-inline"
                            data-confirm="Remove this record?">
                            @csrf
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="{{ (int) $r['id'] }}">
                            <button class="btn btn-sm btn-outline-danger" type="submit"><i
                                    class="fa-solid fa-trash"></i></button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-muted">No records yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-3">
        {!! \Layout::pager($page, $pages, http_build_query(['q' => $q, 'leads' => $onlyLeads ? 1 : ''])) !!}
    </div>
</div>

@php
\Layout::footer();
@endphp
