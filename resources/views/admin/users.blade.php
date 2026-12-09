@php
\Layout::header('Team', 'users', 'People who can sign in to this business\'s admin panel');
@endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card-panel">
            <h2>Team members</h2>
            <div class="tbl-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Active</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($members as $m)
                        <tr>
                            <td>
                                <form method="POST" action="{{ route('admin.users.action') }}"
                                    id="u{{ (int) $m['id'] }}">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ (int) $m['id'] }}">
                                </form>
                                {{ (string) $m['name'] }}
                                @if ((int) $m['is_platform_admin'])
                                <span class="badge-pill badge-info">platform</span>
                                @endif
                                <br>
                                <small class="text-muted">{{ (string) $m['email'] }}</small>
                            </td>
                            <td>
                                <select class="form-select form-select-sm" name="role" form="u{{ (int) $m['id'] }}"
                                    aria-label="Role">
                                    @foreach ($roleLabels as $rv => $rl)
                                    <option value="{{ $rv }}" {{ (int) $m['role']===$rv ? 'selected' : '' }}>{{ $rl }}
                                    </option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <input class="form-check-input" type="checkbox" name="status" value="1"
                                    form="u{{ (int) $m['id'] }}" {{ (int) $m['status']===1 ? 'checked' : '' }}
                                    aria-label="Active">
                            </td>
                            <td class="text-nowrap">
                                <button class="btn btn-sm btn-primary" type="submit" name="action" value="update"
                                    form="u{{ (int) $m['id'] }}">Save</button>
                                <button class="btn btn-sm btn-ghost" type="submit" name="action" value="reset"
                                    form="u{{ (int) $m['id'] }}"
                                    onclick="return confirm('Generate a new temporary password for this person?')">Reset
                                    password</button>
                                @if ((int) $m['id'] !== $me)
                                <button class="btn btn-sm btn-outline-danger" type="submit" name="action" value="delete"
                                    form="u{{ (int) $m['id'] }}" onclick="return confirm('Remove this person?')"><i
                                        class="fa-solid fa-trash"></i></button>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <form method="POST" action="{{ route('admin.users.action') }}" class="card-panel">
            <h2>Add a team member</h2>
            @csrf
            <input type="hidden" name="action" value="add">
            <div class="mb-3">
                <label class="form-label" for="n">Name</label>
                <input class="form-control" id="n" name="name" required maxlength="100">
            </div>
            <div class="mb-3">
                <label class="form-label" for="e">E-mail</label>
                <input class="form-control" id="e" name="email" type="email" required>
            </div>
            <div class="mb-3">
                <label class="form-label" for="r">Role</label>
                <select class="form-select" id="r" name="role">
                    <option value="1">Agent: conversations, leads and FAQs</option>
                    <option value="2">Admin: everything, including settings and team</option>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Create account</button>
            <p class="form-text mt-2 mb-0">A temporary password is shown once after creation. Share it securely; the
                person should change it under My Account.</p>
        </form>
    </div>
</div>

@php
\Layout::footer();
@endphp
