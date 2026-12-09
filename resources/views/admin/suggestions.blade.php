@php
\Layout::header('Button Analytics', 'suggestions', 'Which buttons visitors click most');
@endphp

<section class="row g-3 mb-3">
    {!! \Layout::stat('Button clicks', number_format($totalClicks), 'hand-pointer') !!}
    {!! \Layout::stat('Different buttons used', count($top), 'list') !!}
</section>

<div class="card-panel">
    <form class="mb-3" method="GET" action="{{ route('admin.suggestions') }}">
        <select class="form-select w-auto d-inline-block" name="days" onchange="this.form.submit()" aria-label="Period">
            @foreach ($periods as $d => $label)
            <option value="{{ $d }}" {{ $d===$days ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
    </form>

    <div class="tbl-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Button</th>
                    <th style="width:40%">Clicks</th>
                    <th>Last click</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($top as $t)
                <tr>
                    <td>{{ (string) $t['suggestion_text'] }}</td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div
                                style="height:8px;border-radius:4px;background:var(--accent);width:{{ max(3, (int) round(100 * (int) $t['clicks'] / $max)) }}%">
                            </div>
                            <strong>{{ (int) $t['clicks'] }}</strong>
                        </div>
                    </td>
                    <td class="text-muted">{{ \Util::formatDate((string) $t['last_click'], 'd M H:i') }}</td>
                    <td>
                        @if (!empty($t['faq_id']))
                        <a class="btn btn-sm btn-ghost"
                            href="{{ route('admin.faqs', ['edit' => (int) $t['faq_id']]) }}">Edit</a>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="text-muted">No button clicks in this period.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@php
\Layout::footer();
@endphp
