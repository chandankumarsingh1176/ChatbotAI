@if ($mode === 'source')
@php
\Layout::header($src ? 'Edit connection' : 'New connection', 'datasources', 'Where the bot reads live data from');
@endphp

<p><a href="{{ route('admin.datasources') }}">&larr; Back</a></p>
<form method="POST" action="{{ route('admin.datasources.action') }}" class="card-panel">
    @csrf
    <input type="hidden" name="action" value="save_source">
    <input type="hidden" name="id" value="{{ $sid }}">
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="name">Name</label>
            <input class="form-control" id="name" name="name" value="{{ (string) ($src['name'] ?? '') }}" required
                maxlength="100" placeholder="Orders database">
        </div>
        <div class="col-md-6">
            <label class="form-label" for="type">Type</label>
            <select class="form-select" id="type" name="type"
                onchange="location.href='{{ route('admin.datasources') }}?source={{ $sid }}&type='+this.value" {{ $src
                ? 'disabled' : '' }}>
                <option value="mysql" {{ $type==='mysql' ? 'selected' : '' }}>MySQL / MariaDB database</option>
                <option value="rest" {{ $type==='rest' ? 'selected' : '' }}>REST API (JSON over GET)</option>
            </select>
            @if ($src)
            <input type="hidden" name="type" value="{{ (string) $type }}">
            @endif
        </div>
        @if ($type === 'mysql')
        <div class="col-md-5">
            <label class="form-label" for="host">Host</label>
            <input class="form-control" id="host" name="host" value="{{ (string) ($cfg['host'] ?? '') }}"
                placeholder="https://example.com" required>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="port">Port</label>
            <input class="form-control" id="port" name="port" type="number"
                value="{{ (string) ($cfg['port'] ?? 3306) }}">
        </div>
        <div class="col-md-5">
            <label class="form-label" for="database">Database</label>
            <input class="form-control" id="database" name="database" value="{{ (string) ($cfg['database'] ?? '') }}"
                required>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="user">User</label>
            <input class="form-control" id="user" name="user" value="{{ (string) ($cfg['user'] ?? '') }}" required
                autocomplete="off">
        </div>
        <div class="col-md-6">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" id="password" name="password" type="password" autocomplete="new-password"
                placeholder="{{ $src ? 'Leave empty to keep the saved password' : '' }}">
        </div>
        <div class="col-12 form-text">Create a database user that can only <strong>SELECT</strong> the tables you want
            to expose (cPanel &gt; MySQL Databases &gt; add user with SELECT privilege only). Remote databases must
            allow this server's IP (cPanel &gt; Remote MySQL).</div>
        @else
        <div class="col-12">
            <label class="form-label" for="base_url">API base URL</label>
            <input class="form-control" id="base_url" name="base_url" value="{{ (string) ($cfg['base_url'] ?? '') }}"
                placeholder="https://example.com" required>
        </div>
        <div class="col-12">
            <label class="form-label" for="headers">Request headers (one per line)</label>
            <textarea class="form-control mono" id="headers" name="headers" rows="3"
                placeholder="{{ !empty($cfg['headers']) ? 'Saved (hidden). Type new headers to replace them.' : 'Authorization: Bearer YOUR_TOKEN' }}"></textarea>
            @if (!empty($cfg['headers']))
            <div class="form-check mt-1">
                <input class="form-check-input" type="checkbox" id="ch" name="clear_headers" value="1">
                <label class="form-check-label" for="ch">Remove the saved headers</label>
            </div>
            @endif
        </div>
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="ap" name="allow_private" value="1" {{
                    !empty($cfg['allow_private']) ? 'checked' : '' }}>
                <label class="form-check-label" for="ap">Allow internal / private network addresses and plain http (only
                    for APIs on your own server)</label>
            </div>
        </div>
        @endif
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="ia" name="is_active" value="1" {{ $src===null ||
                    (int) $src['is_active']===1 ? 'checked' : '' }}>
                <label class="form-check-label" for="ia">Active</label>
            </div>
        </div>
    </div>
    <div class="mt-3 d-flex gap-2">
        <button class="btn btn-primary" type="submit">Save connection</button>
        <a class="btn btn-ghost" href="{{ route('admin.datasources') }}">Cancel</a>
    </div>
</form>

@php
\Layout::footer();
@endphp
@elseif ($mode === 'intent')
@php
\Layout::header($in ? 'Edit live-data question' : 'New live-data question', 'datasources', 'A whitelisted lookup the bot
may run');
$v = static fn (string $k, string $d = ''): string => (string) ($in[$k] ?? $d);
@endphp

<p><a href="{{ route('admin.datasources') }}">&larr; Back</a></p>
<form method="POST" action="{{ route('admin.datasources.action') }}" class="card-panel">
    @csrf
    <input type="hidden" name="action" value="save_intent">
    <input type="hidden" name="id" value="{{ $iid }}">
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="name">Name</label>
            <input class="form-control" id="name" name="name" value="{{ $v('name') }}" required maxlength="100"
                placeholder="Order status">
        </div>
        <div class="col-md-6">
            <label class="form-label" for="ds">Connection</label>
            <select class="form-select" id="ds" name="data_source_id">
                @foreach ($sources as $s)
                <option value="{{ (int) $s['id'] }}" {{ (int) ($in['data_source_id'] ?? 0)===(int) $s['id'] ? 'selected'
                    : '' }}>
                    {{ (string) $s['name'] }} ({{ (string) $s['type'] }})
                </option>
                @endforeach
            </select>
        </div>
        <div class="col-12">
            <label class="form-label" for="tp">Trigger phrases (one per line)</label>
            <textarea class="form-control" id="tp" name="trigger_phrases" rows="3" required
                placeholder="order status&#10;track my order&#10;where is my order">{{ $v('trigger_phrases') }}</textarea>
            <div class="form-text">The question runs when the visitor's message contains one of these phrases (whole
                words). The longest matching phrase wins.</div>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="pn">Value the visitor gives</label>
            <input class="form-control mono" id="pn" name="param_name" value="{{ $v('param_name') }}"
                placeholder="order_no">
            <div class="form-text">Leave empty if none.</div>
        </div>
        <div class="col-md-5">
            <label class="form-label" for="pp">Pattern that recognises it</label>
            <input class="form-control mono" id="pp" name="param_pattern" value="{{ $v('param_pattern') }}"
                placeholder="(ORD-?[0-9]{4,10})">
            <div class="form-text">Regular expression with ONE capture group.</div>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="pr">Ask for it with</label>
            <input class="form-control" id="pr" name="param_prompt" value="{{ $v('param_prompt') }}" maxlength="255"
                placeholder="Please send your order number.">
        </div>
        <div class="col-12">
            <label class="form-label" for="qt">Query</label>
            <textarea class="form-control mono" id="qt" name="query_template" rows="4" required
                placeholder="SELECT status, eta FROM orders WHERE order_no = :order_no AND email = :email LIMIT 1">{{ $v('query_template') }}</textarea>
            <div class="form-text">Database: a single <code>SELECT</code> using <code>:placeholders</code>. REST: a path
                such as <code>orders/{order_no}</code>. Available placeholders: the value above and the visitor's
                <code>name</code>, <code>email</code>, <code>phone</code>, <code>course</code> (from the lead form).
                Values are always sent safely; never put them inside quotes yourself.</div>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="rp">REST only: path to the rows in the JSON</label>
            <input class="form-control mono" id="rp" name="result_path" value="{{ $v('result_path') }}"
                placeholder="data.orders">
        </div>
        <div class="col-md-8">
            <label class="form-label" for="rh">Heading line (optional)</label>
            <input class="form-control" id="rh" name="response_header" value="{{ $v('response_header') }}"
                placeholder="I found @{{count}} order(s):">
        </div>
        <div class="col-12">
            <label class="form-label" for="rt">Answer for each row</label>
            <textarea class="form-control" id="rt" name="response_template" rows="3" required
                placeholder="Order @{{order_no}} is **@{{status}}**. Expected delivery: @{{eta}}.">{{ $v('response_template') }}</textarea>
            <div class="form-text">Use <code>@{{column_name}}</code>; <code>@{{customer.name}}</code> reaches into
                nested API data. <code>@{{x|fallback}}</code> prints a fallback when empty.</div>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="er">When nothing is found</label>
            <input class="form-control" id="er" name="empty_response" value="{{ $v('empty_response') }}" maxlength="500"
                placeholder="I could not find an order with that number.">
        </div>
        <div class="col-md-6">
            <label class="form-label" for="mc">Mask these columns (comma separated)</label>
            <input class="form-control" id="mc" name="mask_columns" value="{{ $v('mask_columns') }}"
                placeholder="phone, address">
            <div class="form-text">Shown as ******12 (only the last 2 characters).</div>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="mr">Max. rows</label>
            <input class="form-control" id="mr" name="max_rows" type="number" min="1" max="20"
                value="{{ $v('max_rows', '5') }}">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="ct">Cache (seconds, 0 = always live)</label>
            <input class="form-control" id="ct" name="cache_ttl" type="number" min="0" max="86400"
                value="{{ $v('cache_ttl', '0') }}">
        </div>
        <div class="col-md-6 d-flex flex-column justify-content-end gap-1">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="rl" name="require_lead" value="1" {{ (int)
                    ($in['require_lead'] ?? 0) ? 'checked' : '' }}>
                <label class="form-check-label" for="rl">Only answer visitors who filled in the lead form</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="ia" name="is_active" value="1" {{ $in===null ||
                    (int) $in['is_active']===1 ? 'checked' : '' }}>
                <label class="form-check-label" for="ia">Active</label>
            </div>
        </div>
    </div>
    <div class="mt-3 d-flex gap-2">
        <button class="btn btn-primary" type="submit">Save question</button>
        <a class="btn btn-ghost" href="{{ route('admin.datasources') }}">Cancel</a>
    </div>
</form>

@php
\Layout::footer();
@endphp
@else
@php
\Layout::header('Live Data', 'datasources', 'Let the chatbot answer from your own database or API in real time');
@endphp

<div class="card-panel">
    <h2>Connections</h2>
    <div class="tbl-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Last test</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sources as $s)
                <tr>
                    <td>{{ (string) $s['name'] }}</td>
                    <td>{{ $s['type'] === 'mysql' ? 'Database' : 'REST API' }}</td>
                    <td>
                        <span class="badge-pill {{ (int) $s['is_active'] ? 'badge-active' : 'badge-inactive' }}">
                            {{ (int) $s['is_active'] ? 'Active' : 'Off' }}
                        </span>
                    </td>
                    <td class="text-muted small">
                        @if ($s['last_test_at'])
                        {{ (int) $s['last_test_ok'] ? '✅ ' : '❌ ' }}{{ (string) $s['last_test_msg'] }}<br>
                        {{ \Util::formatDate((string) $s['last_test_at']) }}
                        @else
                        Never
                        @endif
                    </td>
                    <td class="text-nowrap">
                        <form method="POST" action="{{ route('admin.datasources.action') }}" class="d-inline">
                            @csrf
                            <input type="hidden" name="id" value="{{ (int) $s['id'] }}">
                            <button class="btn btn-sm btn-ghost" name="action" value="test_source">Test</button>
                        </form>
                        <a class="btn btn-sm btn-ghost"
                            href="{{ route('admin.datasources', ['source' => (int) $s['id']]) }}">Edit</a>
                        <form method="POST" action="{{ route('admin.datasources.action') }}" class="d-inline"
                            data-confirm="Delete this connection and all questions that use it?">
                            @csrf
                            <input type="hidden" name="id" value="{{ (int) $s['id'] }}">
                            <button class="btn btn-sm btn-outline-danger" name="action" value="delete_source"><i
                                    class="fa-solid fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="text-muted">No connections yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <a class="btn btn-primary mt-2" href="{{ route('admin.datasources', ['source' => 0]) }}">Add database</a>
    <a class="btn btn-ghost mt-2" href="{{ route('admin.datasources', ['source' => 0, 'type' => 'rest']) }}">Add REST
        API</a>
</div>

<div class="card-panel">
    <h2>Live-data questions</h2>
    <p class="text-muted">Each question links trigger phrases to one safe lookup. The bot tries these after exact FAQ
        matches and before fuzzy matching and AI.</p>
    <div class="tbl-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Connection</th>
                    <th>Triggers</th>
                    <th>Status</th>
                    <th>Test</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($intents as $i)
                <tr>
                    <td>{{ (string) $i['name'] }}</td>
                    <td>{{ (string) $i['source_name'] }}</td>
                    <td class="text-muted small">{{ \Util::truncate(str_replace(["\r", "\n"], ' · ', (string)
                        $i['trigger_phrases']), 60) }}</td>
                    <td>
                        <span class="badge-pill {{ (int) $i['is_active'] ? 'badge-active' : 'badge-inactive' }}">
                            {{ (int) $i['is_active'] ? 'Active' : 'Off' }}
                        </span>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.datasources.action') }}"
                            class="d-flex gap-1 flex-wrap">
                            @csrf
                            <input type="hidden" name="id" value="{{ (int) $i['id'] }}">
                            @if ((string) ($i['param_name'] ?? '') !== '')
                            <input class="form-control form-control-sm w-auto" name="test_value"
                                placeholder="{{ (string) $i['param_name'] }}" aria-label="Test value">
                            @endif
                            <input class="form-control form-control-sm w-auto" name="test_email"
                                placeholder="test e-mail" aria-label="Test e-mail">
                            <button class="btn btn-sm btn-ghost" name="action" value="test_intent">Run</button>
                        </form>
                    </td>
                    <td class="text-nowrap">
                        <a class="btn btn-sm btn-ghost"
                            href="{{ route('admin.datasources', ['intent' => (int) $i['id']]) }}">Edit</a>
                        <form method="POST" action="{{ route('admin.datasources.action') }}" class="d-inline"
                            data-confirm="Delete this question?">
                            @csrf
                            <input type="hidden" name="id" value="{{ (int) $i['id'] }}">
                            <button class="btn btn-sm btn-outline-danger" name="action" value="delete_intent"><i
                                    class="fa-solid fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-muted">No questions yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <a class="btn btn-primary mt-2 {{ $sources === [] ? 'disabled' : '' }}"
        href="{{ route('admin.datasources', ['intent' => 0]) }}">Add a live-data question</a>
</div>

<div class="card-panel">
    <h2>Recent queries</h2>
    <div class="tbl-wrap">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Question</th>
                    <th>Result</th>
                    <th>Rows</th>
                    <th>Time</th>
                    <th>Error</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($log as $l)
                <tr>
                    <td class="text-nowrap">{{ \Util::formatDate((string) $l['created_at'], 'd M H:i:s') }}</td>
                    <td>{{ (string) ($l['name'] ?? '—') }}</td>
                    <td>
                        <span class="badge-pill {{ $l['status'] === 'error' ? 'badge-inactive' : 'badge-active' }}">
                            {{ (string) $l['status'] }}
                        </span>
                    </td>
                    <td>{{ (int) $l['row_count'] }}</td>
                    <td>{{ (int) $l['duration_ms'] }} ms</td>
                    <td class="text-muted small">{{ (string) ($l['error'] ?? '') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-muted">Nothing has been queried yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@php
\Layout::footer();
@endphp
@endif
