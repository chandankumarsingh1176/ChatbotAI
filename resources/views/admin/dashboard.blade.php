@php
\Layout::header('Dashboard', 'dashboard', 'Activity of your chatbot at a glance', ['charts' => true]);
@endphp

<section class="row g-3 mb-3">
    @foreach ($stats as [$label, $value, $icon])
    {!! \Layout::stat($label, number_format($value), $icon) !!}
    @endforeach
</section>

<section class="row g-3">
    <div class="col-lg-8">
        <div class="card-panel h-100">
            <h2>Visitor messages, last 14 days</h2>
            <div style="height:260px"><canvas id="perDay"></canvas></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card-panel h-100">
            <h2>How questions were answered (30 days)</h2>
            @if ($sourceValues === [])
            <p class="text-muted mb-0">No conversations yet.</p>
            @else
            <div style="height:260px"><canvas id="bySource"></canvas></div>
            @endif
        </div>
    </div>
</section>

<section class="row g-3">
    <div class="col-lg-6">
        <div class="card-panel h-100">
            <h2>Questions the bot could not answer</h2>
            @if ($unanswered === [])
            <p class="text-muted mb-0">Nothing unanswered recently.</p>
            @else
            <div class="tbl-wrap">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Question</th>
                            <th>When</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($unanswered as $u)
                        <tr>
                            <td>{{ \Util::truncate((string) $u['message'], 70) }}</td>
                            <td class="text-muted">{{ \Util::formatDate((string) $u['timestamp'], 'd M H:i') }}</td>
                            <td>
                                <a class="btn btn-sm btn-ghost"
                                    href="{{ url('admin/faqs?new=' . rawurlencode((string) $u['message'])) }}">Add
                                    answer</a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card-panel h-100">
            <h2>Most clicked buttons</h2>
            @if ($topButtons === [])
            <p class="text-muted mb-0">No clicks recorded yet.</p>
            @else
            <table class="table table-sm">
                <tbody>
                    @foreach ($topButtons as $b)
                    <tr>
                        <td>{{ (string) $b['suggestion_text'] }}</td>
                        <td class="text-end"><strong>{{ (int) $b['c'] }}</strong></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @endif
        </div>
    </div>
</section>

<section class="card-panel">
    <h2>Latest conversations</h2>
    @if ($recent === [])
    <p class="text-muted mb-0">No conversations yet. Open the chat widget on your website to try it.</p>
    @else
    <div class="tbl-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Started</th>
                    <th>Visitor</th>
                    <th>Location</th>
                    <th>Messages</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($recent as $r)
                <tr>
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
                        <a class="btn btn-sm btn-ghost" href="{{ url('admin/sessions?id=' . (int) $r['id']) }}">Open</a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>

<script>
    (function () {
    if (typeof Chart === 'undefined') { return; }
    var dark = document.body.classList.contains('dark-theme');
    var grid = dark ? 'rgba(255,255,255,.08)' : 'rgba(15,23,42,.08)';
    var text = dark ? '#9aa3b2' : '#6b7280';

    new Chart(document.getElementById('perDay'), {
        type: 'line',
        data: {
            labels: @json($labels),
            datasets: [{
                label: 'Messages',
                data: @json($values),
                borderColor: '#2b63b7',
                backgroundColor: 'rgba(43,99,183,.12)',
                fill: true,
                tension: .3
            }]
        },
        options: {
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { color: text, precision: 0 }, grid: { color: grid } },
                x: { ticks: { color: text }, grid: { display: false } }
            }
        }
    });

    var bySourceEl = document.getElementById('bySource');
    if (bySourceEl) {
        new Chart(bySourceEl, {
            type: 'doughnut',
            data: {
                labels: @json($sourceLabels),
                datasets: [{
                    data: @json($sourceValues),
                    backgroundColor: ['#2b63b7', '#0ea5e9', '#10b981', '#8b5cf6', '#f59e0b', '#64748b', '#ef4444'],
                    borderWidth: 0
                }]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { color: text, boxWidth: 12 } }
                }
            }
        });
    }
})();
</script>

@php
\Layout::footer();
@endphp