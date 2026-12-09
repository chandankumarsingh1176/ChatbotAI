@php
\Layout::header('Businesses', 'tenants', 'Every business that shares this platform');
@endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card-panel">
            <h2>Businesses</h2>
            <div class="tbl-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Team</th>
                            <th>Chats</th>
                            <th>FAQs</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tenants as $t)
                        <tr>
                            <td>
                                <strong>{{ (string) $t['name'] }}</strong><br>
                                <small class="text-muted mono">{{ (string) $t['slug'] }}</small>
                            </td>
                            <td>{{ (int) $t['users'] }}</td>
                            <td>{{ (int) $t['chats'] }}</td>
                            <td>{{ (int) $t['faqs'] }}</td>
                            <td>
                                <span
                                    class="badge-pill {{ (int) $t['status'] === 1 ? 'badge-active' : 'badge-inactive' }}">
                                    {{ (int) $t['status'] === 1 ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="text-nowrap">
                                <form method="POST" action="{{ route('admin.tenants.action') }}" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="tenant_id" value="{{ (int) $t['id'] }}">
                                    <button class="btn btn-sm btn-primary" name="action" value="switch">Manage</button>
                                </form>
                                <form method="POST" action="{{ route('admin.tenants.action') }}" class="d-inline"
                                    data-confirm="Change the status of this business? Disabled businesses cannot sign in and their chat widget stops answering.">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ (int) $t['id'] }}">
                                    <button class="btn btn-sm btn-ghost" name="action" value="toggle">
                                        {{ (int) $t['status'] === 1 ? 'Disable' : 'Enable' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <form method="POST" action="{{ route('admin.tenants.action') }}" class="card-panel">
            <h2>Add a business</h2>
            @csrf
            <input type="hidden" name="action" value="create">
            <div class="mb-3">
                <label class="form-label" for="bn">Business name</label>
                <input class="form-control" id="bn" name="name" required maxlength="120">
            </div>
            <div class="mb-3">
                <label class="form-label" for="an">First admin's name</label>
                <input class="form-control" id="an" name="admin_name" required maxlength="100">
            </div>
            <div class="mb-3">
                <label class="form-label" for="ae">First admin's e-mail</label>
                <input class="form-control" id="ae" name="admin_email" type="email" required>
            </div>
            <button class="btn btn-primary" type="submit">Create business</button>
            <p class="form-text mt-2 mb-0">The new business starts with a welcome message, three example buttons and
                fallback texts. A temporary password is shown once.</p>
        </form>
    </div>
</div>

@php
\Layout::footer();
@endphp