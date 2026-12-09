@php
    \Layout::authHeader('Sign in');
@endphp

<h1 class="h4 mb-1">Sign in</h1>
<p class="text-muted mb-4">{{ $platformName }}</p>

@if ($logout)
    <div class="alert alert-success">You have been signed out.</div>
@endif

@foreach ($flashes as $flash)
    <div class="alert alert-{{ $flash['type'] }}">{{ $flash['text'] }}</div>
@endforeach

@if (session('login_error'))
    <div class="alert alert-danger">{{ session('login_error') }}</div>
@endif

<form method="POST" action="{{ route('admin.login.submit') }}" autocomplete="on">
    @csrf
    <div class="mb-3">
        <label class="form-label" for="email">E-mail</label>
        <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password">
    </div>
    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" id="remember" name="remember" value="1">
        <label class="form-check-label" for="remember">Keep me signed in for 30 days</label>
    </div>
    <button class="btn btn-primary w-100" type="submit">Sign in</button>
</form>

@php
    \Layout::authFooter();
@endphp
