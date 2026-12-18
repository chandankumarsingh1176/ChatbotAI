@php
\Layout::header('Settings', 'settings', 'Branding, behaviour, lead form, AI and embed code for ' . (string)
$tenant['name']);
@endphp

<form method="POST" action="{{ route('admin.settings.action') }}" id="settingsForm">
    @csrf
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="lead_form_json" id="lead_form_json">

    <ul class="nav nav-tabs mb-3" role="tablist">
        @foreach ($tabs as $id => $label)
        <li class="nav-item">
            <button class="nav-link {{ $id === 'general' ? 'active' : '' }}" type="button" data-bs-toggle="tab"
                data-bs-target="#tab-{{ $id }}">{{ $label }}</button>
        </li>
        @endforeach
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade show active" id="tab-general">
            <div class="card-panel">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="site_name">Business name</label>
                        <input class="form-control" id="site_name" name="site_name" value="{{ $s['site_name'] }}"
                            maxlength="120">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="support_email">Support e-mail</label>
                        <input class="form-control" id="support_email" name="support_email" type="email"
                            value="{{ $s['support_email'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="widget_title">Chat window title</label>
                        <input class="form-control" id="widget_title" name="widget_title"
                            value="{{ $s['widget_title'] }}" maxlength="80"
                            placeholder="{{ (string) $tenant['name'] }} Assistant">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="brand_color">Brand colour</label>
                        <input class="form-control form-control-color" id="brand_color" name="brand_color" type="color"
                            value="{{ $s['brand_color'] }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="widget_greeting">Greeting (used when no welcome message exists in
                            FAQs &amp; Flow)</label>
                        <input class="form-control" id="widget_greeting" name="widget_greeting"
                            value="{{ $s['widget_greeting'] }}" maxlength="500">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="timezone">Time zone</label>
                        <select class="form-select" id="timezone" name="timezone">
                            @foreach ($timezones as $z)
                            <option {{ $z===$s['timezone'] ? 'selected' : '' }}>{{ $z }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="oh1">Office opens</label>
                        <input class="form-control" id="oh1" name="office_hours_start"
                            value="{{ $s['office_hours_start'] }}" placeholder="09:00">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="oh2">Office closes</label>
                        <input class="form-control" id="oh2" name="office_hours_end"
                            value="{{ $s['office_hours_end'] }}" placeholder="18:00">
                    </div>
                    <div class="col-12 form-text">Office hours feed the <code>@{{office_hours}}</code> and
                        <code>@{{office_status}}</code> placeholders in answers.
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-behaviour">
            <div class="card-panel">
                <div class="row g-3">
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="enable_faq_suggestions"
                                name="enable_faq_suggestions" value="1" {{ $s['enable_faq_suggestions']==='1'
                                ? 'checked' : '' }}>
                            <label class="form-check-label" for="enable_faq_suggestions">Show suggestion buttons</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="menu_on_leaf" name="menu_on_leaf"
                                value="1" {{ $s['menu_on_leaf']==='1' ? 'checked' : '' }}>
                            <label class="form-check-label" for="menu_on_leaf">Show the main menu again after an answer
                                that has no buttons of its own</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="bot_safe_mode" name="bot_safe_mode"
                                value="1" {{ $s['bot_safe_mode']==='1' ? 'checked' : '' }}>
                            <label class="form-check-label" for="bot_safe_mode">Safe mode: never use AI, answer only
                                from FAQs and live data</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="geo_lookup" name="geo_lookup" value="1"
                                {{ $s['geo_lookup']==='1' ? 'checked' : '' }}>
                            <label class="form-check-label" for="geo_lookup">Look up the visitor's city from their IP
                                address (sends the IP to a third-party service; mention it in your privacy
                                policy)</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="faq_match_threshold">Typed-question match strictness
                            (30-100)</label>
                        <input class="form-control" id="faq_match_threshold" name="faq_match_threshold" type="number"
                            min="30" max="100" value="{{ $s['faq_match_threshold'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="max_message_length">Max. message length</label>
                        <input class="form-control" id="max_message_length" name="max_message_length" type="number"
                            min="50" max="2000" value="{{ $s['max_message_length'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="rate_limit_per_minute">Max. messages per minute per IP</label>
                        <input class="form-control" id="rate_limit_per_minute" name="rate_limit_per_minute"
                            type="number" min="5" max="200" value="{{ $s['rate_limit_per_minute'] }}">
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-lead">
            <div class="card-panel">
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="lf_enabled">
                    <label class="form-check-label" for="lf_enabled">Ask visitors for their details before the chat
                        starts</label>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label" for="lf_title">Form title</label>
                        <input class="form-control" id="lf_title" maxlength="120">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="lf_submit">Button text</label>
                        <input class="form-control" id="lf_submit" maxlength="40">
                    </div>
                </div>
                <p class="form-text">Keys <code>name</code>, <code>email</code>, <code>phone</code> and
                    <code>course</code> fill the matching columns of the lead list; any other key is saved under
                    "Details". Every field value can be used in answers as <code>@{{key}}</code>.
                </p>
                <div id="lf_fields"></div>
                <button class="btn btn-ghost mt-2" type="button" id="lf_add"><i class="fa-solid fa-plus"></i> Add
                    field</button>
            </div>
        </div>
        <div class="tab-pane fade" id="tab-ai">
            <div class="card-panel">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="ai_provider">Provider</label>
                        <select class="form-select" id="ai_provider" name="ai_provider">
                            @foreach ($providers as $v => $l)
                            <option value="{{ $v }}" {{ $s['ai_provider']===$v ? 'selected' : '' }}>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="ai_openai_model">OpenAI model</label>
                        <input class="form-control" id="ai_openai_model" name="ai_openai_model"
                            value="{{ $s['ai_openai_model'] }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="ai_gemini_model">Gemini model</label>
                        <input class="form-control" id="ai_gemini_model" name="ai_gemini_model"
                            value="{{ $s['ai_gemini_model'] }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="ai_openai_key">OpenAI API key @if ($hasOpenai)<span
                                class="badge-pill badge-active">saved</span>@endif</label>
                        <input class="form-control" id="ai_openai_key" name="ai_openai_key" type="password"
                            autocomplete="new-password"
                            placeholder="{{ $hasOpenai ? 'Leave empty to keep the saved key' : 'sk-…' }}">
                        @if ($hasOpenai)
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" id="c1" name="clear_ai_openai_key"
                                value="1">
                            <label class="form-check-label" for="c1">Remove the saved key</label>
                        </div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="ai_gemini_key">Gemini API key @if ($hasGemini)<span
                                class="badge-pill badge-active">saved</span>@endif</label>
                        <input class="form-control" id="ai_gemini_key" name="ai_gemini_key" type="password"
                            autocomplete="new-password"
                            placeholder="{{ $hasGemini ? 'Leave empty to keep the saved key' : 'AIza…' }}">
                        @if ($hasGemini)
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" id="c2" name="clear_ai_gemini_key"
                                value="1">
                            <label class="form-check-label" for="c2">Remove the saved key</label>
                        </div>
                        @endif
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="ai_use_platform_keys"
                                name="ai_use_platform_keys" value="1" {{ $s['ai_use_platform_keys']==='1' ? 'checked'
                                : '' }}>
                            <label class="form-check-label" for="ai_use_platform_keys">If this business has no key of
                                its own, use the platform's shared key</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="ai_system_prompt">Instructions for the AI (optional)</label>
                        <textarea class="form-control" id="ai_system_prompt" name="ai_system_prompt" rows="4"
                            maxlength="3000"
                            placeholder="You are the assistant of @{{site_name}}. Answer briefly and only about this business…">{{ $s['ai_system_prompt'] }}</textarea>
                        <div class="mt-3 mb-2 form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="enable_online_fallback"
                                name="enable_online_fallback" value="1" {{ ($s['enable_online_fallback'] ?? '0' )==='1'
                                ? 'checked' : '' }}>
                            <label class="form-check-label" for="enable_online_fallback">
                                <strong>Enable Online Fallback</strong> (Search verified public knowledge when local DB
                                &amp; FAQs have no answer)
                            </label>
                        </div>

                        <div class="mb-3 form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="enable_online_faq_learning"
                                name="enable_online_faq_learning" value="1" {{ ($s['enable_online_faq_learning'] ?? '1'
                                )==='1' ? 'checked' : '' }}>
                            <label class="form-check-label" for="enable_online_faq_learning">
                                <strong>Auto-Save Pending FAQ Candidates</strong> (Requires Admin approval before going
                                live)
                            </label>
                        </div>

                        <div class="form-text">The AI is only asked when no FAQ, button or live-data answer matched. It
                            receives the closest FAQ entries as reference. Keys are stored encrypted.</div>
                    </div>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="tab-whatsapp">
            <div class="card-panel">
                <h2>WhatsApp Cloud API Integration</h2>
                <p class="text-muted">Connect your Meta WhatsApp Business number so customers on WhatsApp receive
                    answers from this business's approved knowledge and AI.</p>

                <div class="mb-3">
                    <label class="form-label">Callback Webhook URL (paste this in Meta Developer Portal)</label>
                    <div class="input-group">
                        <input class="form-control mono" value="{{ $whatsappWebhookUrl }}" readonly>
                        <button class="btn btn-ghost" type="button" data-copy="{{ $whatsappWebhookUrl }}"><i
                                class="fa-regular fa-copy"></i> Copy</button>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="whatsapp_phone_id">Phone Number ID</label>
                        <input class="form-control mono" id="whatsapp_phone_id" name="whatsapp_phone_id"
                            value="{{ (string) ($tenant['whatsapp_phone_id'] ?? '') }}" maxlength="100"
                            placeholder="104589234123456">
                        <div class="form-text">Found in Meta App Dashboard &gt; WhatsApp &gt; API Setup.</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="whatsapp_verify_token">Webhook Verify Token</label>
                        <input class="form-control mono" id="whatsapp_verify_token" name="whatsapp_verify_token"
                            value="{{ (string) ($tenant['whatsapp_verify_token'] ?? '') }}" maxlength="100"
                            placeholder="my_secret_verify_token_123">
                        <div class="form-text">Create any secret text and enter the exact same value in Meta Webhook
                            Configuration.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label" for="whatsapp_access_token">
                            Permanent Access Token
                            @if ($hasWhatsappToken)
                            <span class="badge-pill badge-active">saved</span>
                            @endif
                        </label>
                        <input class="form-control mono" id="whatsapp_access_token" name="whatsapp_access_token"
                            type="password" autocomplete="new-password"
                            placeholder="{{ $hasWhatsappToken ? 'Leave empty to keep the saved token' : 'EAAG...' }}">
                        @if ($hasWhatsappToken)
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" id="clear_wa" name="clear_whatsapp_token"
                                value="1">
                            <label class="form-check-label" for="clear_wa">Remove the saved access token</label>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="tab-embed">
            <div class="card-panel" id="embed">
                <h2>Put the chatbot on your website</h2>
                <p>Paste this line before <code>&lt;/body&gt;</code> on every page where the chat should appear:</p>
                <pre class="mono p-3 border rounded" style="white-space:pre-wrap">{{ $snippet }}</pre>
                <button class="btn btn-ghost btn-sm mb-3" type="button" data-copy="{{ $snippet }}"><i
                        class="fa-regular fa-copy"></i> Copy</button>
                <label class="form-label" for="domains">Allowed websites (optional)</label>
                <textarea class="form-control" id="domains" name="domains" rows="3"
                    placeholder="https://example.com&#10;example.com">{{ implode("\n", $domains) }}</textarea>
                <div class="form-text mb-3">When filled in, only these domains can use the chatbot. Leave empty to allow
                    any website that has your embed key.</div>
                <button class="btn btn-outline-danger btn-sm" type="submit" form="rotateForm"
                    onclick="return confirm('The old embed key stops working immediately. Continue?')">Generate a new
                    embed key</button>
            </div>
        </div>
    </div>

    <div class="mt-3">
        <button class="btn btn-primary" type="submit">Save settings</button>
    </div>
</form>

<form method="POST" action="{{ route('admin.settings.action') }}" id="rotateForm">
    @csrf
    <input type="hidden" name="action" value="rotate_key">
</form>

<script>
    (function () {
    var lead = @json($lead);
    var box = document.getElementById('lf_fields');
    var enabled = document.getElementById('lf_enabled');
    var title = document.getElementById('lf_title');
    var submit = document.getElementById('lf_submit');
    enabled.checked = !!lead.enabled;
    title.value = lead.title || '';
    submit.value = lead.submit_label || 'Start Chat';

    function row(f) {
        f = f || { key: '', label: '', type: 'text', required: true, options: [], placeholder: '', pattern: '', error: '' };
        var d = document.createElement('div');
        d.className = 'border rounded p-3 mb-2 lf-row';
        d.innerHTML =
            '<div class="row g-2">' +
            '<div class="col-md-2"><label class="form-label">Key</label><input class="form-control f-key" maxlength="30"></div>' +
            '<div class="col-md-4"><label class="form-label">Label</label><input class="form-control f-label" maxlength="80"></div>' +
            '<div class="col-md-2"><label class="form-label">Type</label><select class="form-select f-type"><option value="text">Text</option><option value="email">E-mail</option><option value="tel">Phone</option><option value="select">Drop-down</option></select></div>' +
            '<div class="col-md-2"><label class="form-label">Placeholder</label><input class="form-control f-ph" maxlength="80"></div>' +
            '<div class="col-md-2 d-flex align-items-end justify-content-between"><div class="form-check"><input class="form-check-input f-req" type="checkbox"><label class="form-check-label">Required</label></div><button type="button" class="btn btn-sm btn-outline-danger f-del" aria-label="Remove field"><i class="fa-solid fa-trash"></i></button></div>' +
            '<div class="col-md-6 f-opt-wrap"><label class="form-label">Options (one per line)</label><textarea class="form-control f-opt" rows="3"></textarea></div>' +
            '<div class="col-md-3"><label class="form-label">Validation pattern (regex)</label><input class="form-control f-pat mono" maxlength="200"></div>' +
            '<div class="col-md-3"><label class="form-label">Error message</label><input class="form-control f-err" maxlength="120"></div>' +
            '</div>';
        d.querySelector('.f-key').value = f.key || '';
        d.querySelector('.f-label').value = f.label || '';
        d.querySelector('.f-type').value = f.type || 'text';
        d.querySelector('.f-ph').value = f.placeholder || '';
        d.querySelector('.f-req').checked = !!f.required;
        d.querySelector('.f-opt').value = (f.options || []).join('\n');
        d.querySelector('.f-pat').value = f.pattern || '';
        d.querySelector('.f-err').value = f.error || '';
        var sync = function () { d.querySelector('.f-opt-wrap').style.display = d.querySelector('.f-type').value === 'select' ? '' : 'none'; };
        d.querySelector('.f-type').addEventListener('change', sync);
        d.querySelector('.f-del').addEventListener('click', function () { d.remove(); });
        sync();
        return d;
    }
    (lead.fields || []).forEach(function (f) { box.appendChild(row(f)); });
    document.getElementById('lf_add').addEventListener('click', function () { box.appendChild(row()); });

    document.getElementById('settingsForm').addEventListener('submit', function () {
        var fields = [];
        box.querySelectorAll('.lf-row').forEach(function (d) {
            fields.push({
                key: d.querySelector('.f-key').value.trim(),
                label: d.querySelector('.f-label').value.trim(),
                type: d.querySelector('.f-type').value,
                placeholder: d.querySelector('.f-ph').value.trim(),
                required: d.querySelector('.f-req').checked,
                options: d.querySelector('.f-opt').value.split('\n').map(function (o) { return o.trim(); }).filter(Boolean),
                pattern: d.querySelector('.f-pat').value.trim(),
                error: d.querySelector('.f-err').value.trim()
            });
        });
        document.getElementById('lead_form_json').value = JSON.stringify({
            enabled: enabled.checked,
            title: title.value.trim(),
            submit_label: submit.value.trim(),
            fields: fields
        });
    });
})();
</script>

@php
\Layout::footer();
@endphp
