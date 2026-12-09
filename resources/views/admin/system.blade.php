@php
\Layout::header('System & Updates', 'system', 'Database version, server checks and platform settings');
@endphp

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card-panel">
            <h2>Database migrations</h2>
            <table class="table table-sm">
                <tbody>
                    @foreach ($available as $v)
                    <tr>
                        <td class="mono">{{ $v }}</td>
                        <td>
                            @if (isset($applied[$v]))
                            <span class="badge-pill badge-active">applied {{ \Util::formatDate($applied[$v], 'd M Y')
                                }}</span>
                            @else
                            <span class="badge-pill badge-warning">pending</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            <form method="POST" action="{{ route('admin.system.action') }}"
                data-confirm="Back up the database first. Run all pending migrations now?">
                @csrf
                <input type="hidden" name="action" value="migrate">
                <button class="btn btn-primary" type="submit" {{ $pending===[] ? 'disabled' : '' }}>Run pending
                    migrations</button>
            </form>
            @if ($legacy > 0)
            <p class="form-text mt-3 mb-0">The old table <code>chat_history</code> ({{ $legacy }} rows) is kept as a
                read-only archive; the platform no longer writes to it. Export it if you need it, then drop it.</p>
            @endif
        </div>

        <div class="card-panel">
            <h2>Platform settings</h2>
            <form method="POST" action="{{ route('admin.system.action') }}">
                @csrf
                <input type="hidden" name="action" value="platform">
                <div class="mb-3">
                    <label class="form-label" for="pn">Platform name</label>
                    <input class="form-control" id="pn" name="platform_name" value="{{ $platformName }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="dt">Default business</label>
                    <select class="form-select" id="dt" name="default_tenant_id">
                        @foreach ($tenants as $t)
                        <option value="{{ (int) $t['id'] }}" {{ (int) $t['id']===$defaultTenantId ? 'selected' : '' }}>
                            {{ (string) $t['name'] }}
                        </option>
                        @endforeach
                    </select>
                    <div class="form-text">Used by chat widgets that were embedded without an embed key (keeps old
                        embeds working).</div>
                </div>
                <button class="btn btn-primary" type="submit">Save</button>
            </form>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card-panel">
            <h2>Server check</h2>
            <ul class="list-unstyled mb-3">
                @foreach ($checks as [$label, $ok, $hint])
                <li>
                    {{ $ok ? '✅' : '⚠️' }} {{ $label }}
                    @if ($hint !== '')
                    <small class="text-muted">{{ $hint }}</small>
                    @endif
                </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('admin.system.action') }}">
                @csrf
                <input type="hidden" name="action" value="cleanup">
                <button class="btn btn-ghost" type="submit">Clean up old log data</button>
            </form>
        </div>

        <div class="card-panel">
            <h2>Latest errors</h2>
            @if ($logTail === '')
            <p class="text-muted mb-0">No errors logged.</p>
            @else
            <pre class="mono small mb-0"
                style="white-space:pre-wrap;max-height:260px;overflow:auto">{{ $logTail }}</pre>
            @endif
        </div>
    </div>
</div>

@php
\Layout::footer();
@endphp
