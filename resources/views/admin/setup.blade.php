@php
\Layout::authHeader('Setup');
@endphp

<h1 class="h4 mb-3">Setup</h1>

@foreach ($errors as $e)
<div class="alert alert-danger">{{ $e }}</div>
@endforeach

@if ($messages !== [])
<div class="alert alert-success">
    @foreach ($messages as $m)
    {{ $m }}<br>
    @endforeach
</div>
@endif

<h2 class="h6">Server check</h2>
<ul class="list-unstyled small mb-3">
    @foreach ($checks as [$label, $ok, $hint])
    <li>
        {{ $ok ? '✅' : '❌' }} {{ $label }}
        @if (!$ok)
        <span class="text-muted">- {{ $hint }}</span>
        @endif
    </li>
    @endforeach
</ul>

@if ($dbError !== null)
<div class="alert alert-danger">
    Cannot connect to the database: {{ $appDebug ? $dbError : 'check DB_HOST, DB_NAME, DB_USER and DB_PASS in .env' }}
</div>
@elseif ($pending !== [])
<h2 class="h6">Database</h2>
<p class="small text-muted">Pending: {{ implode(', ', $pending) }}. Existing data is kept; the original database is
    upgraded in place.</p>
<form method="POST" action="{{ route('admin.setup.submit') }}">
    @csrf
    <input type="hidden" name="action" value="migrate">
    @if ($token !== '')
    <div class="mb-3">
        <label class="form-label" for="setup_token">Setup token (SETUP_TOKEN in .env)</label>
        <input class="form-control" id="setup_token" name="setup_token" type="password" required>
    </div>
    @endif
    <button class="btn btn-primary w-100" type="submit">Set up / upgrade the database</button>
</form>
@elseif (!$usersExist)
<h2 class="h6">Create the platform administrator</h2>
<form method="POST" action="{{ route('admin.setup.submit') }}">
    @csrf
    <input type="hidden" name="action" value="create_admin">
    <div class="mb-3">
        <label class="form-label" for="business">Business name</label>
        <input class="form-control" id="business" name="business" value="{{ old('business') }}" required>
    </div>
    <div class="mb-3">
        <label class="form-label" for="name">Your name</label>
        <input class="form-control" id="name" name="name" value="{{ old('name') }}" required>
    </div>
    <div class="mb-3">
        <label class="form-label" for="email">E-mail</label>
        <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required>
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <input class="form-control" id="password" name="password" type="password" required autocomplete="new-password">
        <div class="form-text">8+ characters with upper and lower case, a number and a special character.</div>
    </div>
    @if ($token !== '')
    <div class="mb-3">
        <label class="form-label" for="setup_token2">Setup token</label>
        <input class="form-control" id="setup_token2" name="setup_token" type="password" required>
    </div>
    @endif
    <button class="btn btn-primary w-100" type="submit">Create administrator</button>
</form>
@endif

@php
\Layout::authFooter();
@endphp