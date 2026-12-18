<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class SettingsController extends Controller
{
    private function cleanLeadForm(string $json): array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [null, ['The lead form could not be read.']];
        }
        $errors = [];
        $fields = [];
        $seen = [];
        foreach ((array) ($data['fields'] ?? []) as $i => $f) {
            $n = $i + 1;
            $key = strtolower(trim((string) ($f['key'] ?? '')));
            $type = (string) ($f['type'] ?? 'text');
            if (!preg_match('/^[a-z][a-z0-9_]{0,29}$/', $key)) {
                $errors[] = "Field $n: the key must be lowercase letters, digits or underscores (e.g. name, phone, city).";
                continue;
            }
            if (isset($seen[$key])) {
                $errors[] = "Field $n: the key \"$key\" is used twice.";
                continue;
            }
            $seen[$key] = true;
            if (!in_array($type, ['text', 'email', 'tel', 'select'], true)) {
                $type = 'text';
            }
            $pattern = trim((string) ($f['pattern'] ?? ''));
            if ($pattern !== '' && @preg_match('~' . str_replace('~', '\~', $pattern) . '~u', '') === false) {
                $errors[] = "Field $n: the validation pattern is not a valid regular expression.";
                continue;
            }
            $options = array_values(array_filter(array_map(static fn($o): string => trim((string) $o), (array) ($f['options'] ?? [])), static fn(string $o): bool => $o !== ''));
            if ($type === 'select' && $options === []) {
                $errors[] = "Field $n: a drop-down needs at least one option.";
                continue;
            }
            $fields[] = [
                'key' => $key,
                'label' => mb_substr(trim((string) ($f['label'] ?? $key)), 0, 80),
                'type' => $type,
                'required' => !empty($f['required']),
                'placeholder' => mb_substr(trim((string) ($f['placeholder'] ?? '')), 0, 80),
                'pattern' => mb_substr($pattern, 0, 200),
                'error' => mb_substr(trim((string) ($f['error'] ?? '')), 0, 120),
                'options' => $type === 'select' ? $options : [],
            ];
        }
        if (count($fields) > 12) {
            $errors[] = 'A lead form can have at most 12 fields.';
        }
        if (!empty($data['enabled']) && $fields === []) {
            $errors[] = 'Add at least one field, or switch the lead form off.';
        }
        $clean = [
            'enabled' => !empty($data['enabled']),
            'title' => mb_substr(trim((string) ($data['title'] ?? '')), 0, 120),
            'submit_label' => mb_substr(trim((string) ($data['submit_label'] ?? 'Start Chat')), 0, 40) ?: 'Start Chat',
            'fields' => $fields,
        ];
        return [$errors === [] ? (string) json_encode($clean, JSON_UNESCAPED_UNICODE) : null, $errors];
    }

    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);
        $tenant = \Tenant::find($tid);

        $s = \Settings::all($tid);
        $lead = \Util::jsonDecode($s['lead_form']) ?? ['enabled' => false, 'title' => '', 'submit_label' => 'Start Chat', 'fields' => []];
        $domains = \Tenant::domains($tid);
        $snippet = '<script src="' . asset('assets/js/chatbot.js') . '" data-bot-key="' . $tenant['public_key'] . '" defer></script>';
        $hasOpenai = \Settings::hasSecret($tid, 'ai_openai_key');
        $hasGemini = \Settings::hasSecret($tid, 'ai_gemini_key');
        $timezones = \DateTimeZone::listIdentifiers();
        $tabs = [
            'general' => 'General',
            'behaviour' => 'Behaviour',
            'lead' => 'Lead form',
            'ai' => 'AI',
            'whatsapp' => 'WhatsApp',
            'embed' => 'Embed',
        ];
        $providers = ['auto' => 'Automatic (OpenAI, then Gemini)', 'openai' => 'OpenAI only', 'gemini' => 'Gemini only', 'none' => 'No AI'];
        $hasWhatsappToken = !empty($tenant['whatsapp_token_enc']);
        $whatsappWebhookUrl = url('/api/whatsapp/webhook');

        return view('admin.settings', compact(
            'tenant',
            's',
            'lead',
            'domains',
            'snippet',
            'hasOpenai',
            'hasGemini',
            'hasWhatsappToken',
            'whatsappWebhookUrl',
            'timezones',
            'tabs',
            'providers'
        ));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);
        $me = call_user_func(['\\Auth', 'id']);
        $tenant = \Tenant::find($tid);

        $action = (string) $request->input('action', 'save');

        if ($action === 'rotate_key') {
            \Tenant::rotateKey($tid);
            \Activity::log(\Activity::SETTINGS_UPDATE, $me, $tid, 'Embed key regenerated');
            call_user_func(['\\Auth', 'flash'], 'warning', 'New embed key created. Update the <script> tag on your website, the old key no longer works.');
            return redirect()->to(route('admin.settings') . '#embed');
        }

        $post = static fn(string $k, string $d = ''): string => trim((string) $request->input($k, $d));
        $errors = [];

        $color = $post('brand_color', '#2b63b7');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $errors[] = 'Brand colour must look like #2b63b7.';
        }
        $zone = $post('timezone', 'UTC');
        if (!in_array($zone, \DateTimeZone::listIdentifiers(), true)) {
            $errors[] = 'Unknown time zone.';
        }
        foreach (['office_hours_start', 'office_hours_end'] as $k) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $post($k))) {
                $errors[] = 'Office hours must be written as HH:MM (24 hour).';
                break;
            }
        }
        $email = $post('support_email');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Support e-mail is not valid.';
        }
        if (!in_array($post('ai_provider', 'auto'), ['auto', 'openai', 'gemini', 'none'], true)) {
            $errors[] = 'Unknown AI provider.';
        }
        [$leadJson, $leadErrors] = $this->cleanLeadForm($post('lead_form_json', '{}'));
        $errors = array_merge($errors, $leadErrors);

        if ($errors !== []) {
            foreach ($errors as $e) {
                call_user_func(['\\Auth', 'flash'], 'danger', $e);
            }
            return redirect()->route('admin.settings');
        }

        $threshold = max(30, min(100, (int) $post('faq_match_threshold', '60')));
        \Settings::setMany($tid, [
            'site_name'              => mb_substr($post('site_name', (string) $tenant['name']), 0, 120),
            'support_email'          => $email,
            'widget_title'           => mb_substr($post('widget_title'), 0, 80),
            'widget_greeting'        => mb_substr($post('widget_greeting', 'Hello! How can I help you today?'), 0, 500),
            'brand_color'            => $color,
            'timezone'               => $zone,
            'office_hours_start'     => $post('office_hours_start', '09:00'),
            'office_hours_end'       => $post('office_hours_end', '18:00'),
            'bot_safe_mode'          => $request->boolean('bot_safe_mode') ? '1' : '0',
            'enable_faq_suggestions' => $request->boolean('enable_faq_suggestions') ? '1' : '0',
            'menu_on_leaf'           => $request->boolean('menu_on_leaf') ? '1' : '0',
            'faq_match_threshold'    => (string) $threshold,
            'max_message_length'     => (string) max(50, min(2000, (int) $post('max_message_length', '500'))),
            'rate_limit_per_minute'  => (string) max(5, min(200, (int) $post('rate_limit_per_minute', '30'))),
            'geo_lookup'             => $request->boolean('geo_lookup') ? '1' : '0',
            'ai_provider'            => $post('ai_provider', 'auto'),
            'ai_openai_model'        => mb_substr($post('ai_openai_model', 'gpt-4o-mini'), 0, 80),
            'ai_gemini_model'        => mb_substr($post('ai_gemini_model', 'gemini-2.0-flash'), 0, 80),
            'ai_system_prompt'       => mb_substr($post('ai_system_prompt'), 0, 3000),
            'ai_use_platform_keys'   => $request->boolean('ai_use_platform_keys') ? '1' : '0',
            'enable_online_fallback'     => $request->boolean('enable_online_fallback') ? '1' : '0',
            'enable_online_faq_learning' => $request->boolean('enable_online_faq_learning') ? '1' : '0',
            'lead_form'                  => (string) $leadJson,
        ]);

        try {
            foreach (['ai_openai_key', 'ai_gemini_key'] as $secret) {
                if ($request->boolean('clear_' . $secret)) {
                    \Settings::setSecret($tid, $secret, '');
                } elseif ($post($secret) !== '') {
                    \Settings::setSecret($tid, $secret, $post($secret));
                }
            }
        } catch (\RuntimeException $e) {
            call_user_func(['\\Auth', 'flash'], 'danger', $e->getMessage());
        }

        $rejected = \Tenant::setDomains($tid, preg_split('/[\s,]+/', $post('domains')) ?: []);
        if ($rejected !== []) {
            call_user_func(['\\Auth', 'flash'], 'warning', 'These domains were not saved: ' . implode(', ', $rejected));
        }
        $waPhoneId = mb_substr($post('whatsapp_phone_id'), 0, 100);
        $waVerifyToken = mb_substr($post('whatsapp_verify_token'), 0, 100);
        $waToken = $post('whatsapp_access_token');

        \Db::exec(
            'UPDATE `tenants` SET `whatsapp_phone_id` = ?, `whatsapp_verify_token` = ? WHERE `id` = ?',
            [$waPhoneId !== '' ? $waPhoneId : null, $waVerifyToken !== '' ? $waVerifyToken : null, $tid]
        );

        if ($request->boolean('clear_whatsapp_token')) {
            \Db::exec('UPDATE `tenants` SET `whatsapp_token_enc` = NULL WHERE `id` = ?', [$tid]);
        } elseif ($waToken !== '') {
            $encToken = \Crypto::encrypt($waToken);
            \Db::exec('UPDATE `tenants` SET `whatsapp_token_enc` = ? WHERE `id` = ?', [$encToken, $tid]);
        }

        \Activity::log(\Activity::SETTINGS_UPDATE, $me, $tid, 'Settings saved');
        call_user_func(['\\Auth', 'flash'], 'success', 'Settings saved.');
        return redirect()->route('admin.settings');
    }
}
