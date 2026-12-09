@php
\Layout::header('My Account', 'account', 'Your profile and password');
@endphp

<div class="row g-3">
    <div class="col-lg-6">
        <form method="POST" action="{{ route('admin.account.action') }}" class="card-panel">
            <h2>Profile</h2>
            @csrf
            <input type="hidden" name="action" value="profile">
            <div class="mb-3">
                <label class="form-label" for="name">Name</label>
                <input class="form-control" id="name" name="name" value="{{ (string) $user['name'] }}" required>
            </div>
            <div class="mb-3">
                <label class="form-label">E-mail</label>
                <input class="form-control" value="{{ (string) $user['email'] }}" disabled>
            </div>
            <button class="btn btn-primary" type="submit">Save profile</button>
        </form>
    </div>

    <div class="col-lg-6">
        <form method="POST" action="{{ route('admin.account.action') }}" class="card-panel">
            <h2>Change password</h2>
            @csrf
            <input type="hidden" name="action" value="password">
            <div class="mb-3">
                <label class="form-label" for="cur">Current password</label>
                <input class="form-control" id="cur" name="current_password" type="password" required
                    autocomplete="current-password">
            </div>
            <div class="mb-3">
                <label class="form-label" for="new">New password</label>
                <input class="form-control" id="new" name="new_password" type="password" required
                    autocomplete="new-password">
                <div class="form-text">8+ characters with upper and lower case, a number and a special character.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="conf">Repeat new password</label>
                <input class="form-control" id="conf" name="confirm_password" type="password" required
                    autocomplete="new-password">
            </div>
            <button class="btn btn-primary" type="submit">Change password</button>
        </form>
    </div>
</div>

@php
\Layout::footer();
@endphp
