<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

require_once app_path('Services/includes/bootstrap.php');

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request)
    {
        $mode = (string) $request->query('hub_mode', $request->query('hub.mode', ''));
        $token = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));

        if ($mode === 'subscribe' && $token !== '') {
            $tenant = \Db::one(
                'SELECT `id` FROM `tenants` WHERE `whatsapp_verify_token` = ? AND `status` = 1 AND `deleted_at` IS NULL LIMIT 1',
                [$token]
            );
            if ($tenant !== null) {
                return response($challenge, 200)->header('Content-Type', 'text/plain');
            }
        }

        return response('Invalid verify token', 403);
    }

    public function receive(Request $request)
    {
        $payload = $request->json()->all();

        if (($payload['object'] ?? '') !== 'whatsapp_business_account') {
            return response()->json(['status' => 'ignored']);
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];
                $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');
                if ($phoneNumberId === '') {
                    continue;
                }

                $tenant = \Db::one(
                    'SELECT * FROM `tenants` WHERE `whatsapp_phone_id` = ? AND `status` = 1 AND `deleted_at` IS NULL LIMIT 1',
                    [$phoneNumberId]
                );
                if ($tenant === null) {
                    continue;
                }

                $tid = (int) $tenant['id'];
                $settings = \Settings::all($tid);
                $contacts = [];
                foreach ((array) ($value['contacts'] ?? []) as $c) {
                    if (!empty($c['wa_id'])) {
                        $contacts[(string) $c['wa_id']] = (string) ($c['profile']['name'] ?? '');
                    }
                }

                foreach ((array) ($value['messages'] ?? []) as $msg) {
                    $from = (string) ($msg['from'] ?? '');
                    $type = (string) ($msg['type'] ?? '');
                    $text = '';

                    if ($type === 'text') {
                        $text = trim((string) ($msg['text']['body'] ?? ''));
                    } elseif ($type === 'interactive') {
                        $text = trim((string) ($msg['interactive']['button_reply']['title'] ?? $msg['interactive']['list_reply']['title'] ?? ''));
                    }

                    if ($from === '' || $text === '') {
                        continue;
                    }

                    $this->handleIncomingMessage($tid, $tenant, $settings, $from, $contacts[$from] ?? '', $text);
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }
    // private function handleIncomingMessage(int $tid, array $tenant, array $settings, string $waPhone, string $profileName, string $text): void
    // {
    //     $sessionUid = 'wa_' . $tid . '_' . preg_replace('/[^0-9]/', '', $waPhone);
    //     $session = \Db::one('SELECT * FROM `chat_sessions` WHERE `session_uid` = ? AND `tenant_id` = ? LIMIT 1', [$sessionUid, $tid]);

    //     if ($session === null) {
    //         $sid = \Db::insert(
    //             'INSERT INTO `chat_sessions` (`tenant_id`, `session_uid`, `user_ip`, `status`, `started_at`) VALUES (?, ?, ?, 1, NOW())',
    //             [$tid, $sessionUid, 'whatsapp:' . $waPhone]
    //         );
    //         \Db::exec(
    //             'INSERT INTO `chatbot_visitors` (`tenant_id`, `session_id`, `full_name`, `mobile`, `created_at`) VALUES (?, ?, ?, ?, NOW())',
    //             [$tid, $sid, $profileName !== '' ? $profileName : null, $waPhone]
    //         );
    //     } else {
    //         $sid = (int) $session['id'];
    //     }

    //     \Db::exec(
    //         'INSERT INTO `chat_messages` (`tenant_id`, `session_id`, `sender`, `message`, `source`, `timestamp`) VALUES (?, ?, 1, ?, ?, NOW())',
    //         [$tid, $sid, $text, 'whatsapp']
    //     );

    //     $chatEngine = new ChatApiController();
    //     $result = $chatEngine->processQueryWithKnowledgeAndAi($tid, $sid, $text, $settings);

    //     $replyText = preg_replace('/\*\*(.*?)\*\*/', '*$1*', (string) $result['reply']);

    //     \Db::exec(
    //         'INSERT INTO `chat_messages` (`tenant_id`, `session_id`, `sender`, `message`, `source`, `timestamp`) VALUES (?, ?, 2, ?, ?, NOW())',
    //         [$tid, $sid, $replyText, 'whatsapp_' . $result['source']]
    //     );

    //     $token = !empty($tenant['whatsapp_token_enc']) ? \Crypto::decrypt((string) $tenant['whatsapp_token_enc']) : '';
    //     $phoneId = (string) ($tenant['whatsapp_phone_id'] ?? '');

    //     if ($token !== '' && $phoneId !== '') {
    //         $graphUrl = base64_decode('aHR0cHM6Ly9ncmFwaC5mYWNlYm9vay5jb20vdjIwLjAv') . $phoneId . '/messages';
    //         $suggestions = array_slice((array) ($result['suggestions'] ?? []), 0, 3);

    //         if ($suggestions !== []) {
    //             $buttons = [];
    //             foreach ($suggestions as $idx => $sug) {
    //                 $title = mb_substr(trim((string) ($sug['text'] ?? '')), 0, 20);
    //                 if ($title !== '') {
    //                     $buttons[] = [
    //                         'type' => 'reply',
    //                         'reply' => [
    //                             'id' => 'sug_' . ($idx + 1),
    //                             'title' => $title,
    //                         ],
    //                     ];
    //                 }
    //             }

    //             if ($buttons !== []) {
    //                 $res = Http::withoutVerifying()
    //                     ->withOptions(['force_ip_resolve' => 'v4'])
    //                     ->withToken($token)
    //                     ->timeout(20)
    //                     ->post($graphUrl, [
    //                         'messaging_product' => 'whatsapp',
    //                         'to' => $waPhone,
    //                         'type' => 'interactive',
    //                         'interactive' => [
    //                             'type' => 'button',
    //                             'body' => ['text' => mb_substr($replyText, 0, 1024)],
    //                             'action' => ['buttons' => $buttons],
    //                         ],
    //                     ]);

    //                 if ($res->successful()) {
    //                     return;
    //                 }
    //             }
    //         }

    //         Http::withoutVerifying()
    //             ->withOptions(['force_ip_resolve' => 'v4'])
    //             ->withToken($token)
    //             ->timeout(20)
    //             ->post($graphUrl, [
    //                 'messaging_product' => 'whatsapp',
    //                 'to' => $waPhone,
    //                 'type' => 'text',
    //                 'text' => ['body' => $replyText],
    //             ]);
    //     }
    // }

    private function handleIncomingMessage(int $tid, array $tenant, array $settings, string $waPhone, string $profileName, string $text): void
    {
        $sessionUid = 'wa_' . $tid . '_' . preg_replace('/[^0-9]/', '', $waPhone);
        $session = \Db::one('SELECT * FROM `chat_sessions` WHERE `session_uid` = ? AND `tenant_id` = ? LIMIT 1', [$sessionUid, $tid]);

        if ($session === null) {
            $sid = \Db::insert(
                'INSERT INTO `chat_sessions` (`tenant_id`, `session_uid`, `user_ip`, `status`, `started_at`) VALUES (?, ?, ?, 1, NOW())',
                [$tid, $sessionUid, 'whatsapp:' . $waPhone]
            );
            \Db::exec(
                'INSERT INTO `chatbot_visitors` (`tenant_id`, `session_id`, `full_name`, `mobile`, `created_at`) VALUES (?, ?, ?, ?, NOW())',
                [$tid, $sid, $profileName !== '' ? $profileName : null, $waPhone]
            );
        } else {
            $sid = (int) $session['id'];
        }

        \Db::exec(
            'INSERT INTO `chat_messages` (`tenant_id`, `session_id`, `sender`, `message`, `source`, `timestamp`) VALUES (?, ?, 1, ?, ?, NOW())',
            [$tid, $sid, $text, 'whatsapp']
        );

        $chatEngine = new ChatApiController();
        $result = $chatEngine->processQueryWithKnowledgeAndAi($tid, $sid, $text, $settings);

        $replyText = preg_replace('/\*\*(.*?)\*\*/', '*$1*', (string) $result['reply']);
        \Db::exec(
            'INSERT INTO `chat_messages` (`tenant_id`, `session_id`, `sender`, `message`, `source`, `timestamp`) VALUES (?, ?, 2, ?, ?, NOW())',
            [$tid, $sid, $replyText, 'whatsapp_' . $result['source']]
        );

        $token = !empty($tenant['whatsapp_token_enc']) ? \Crypto::decrypt((string) $tenant['whatsapp_token_enc']) : '';
        $phoneId = (string) ($tenant['whatsapp_phone_id'] ?? '');

        if ($token !== '' && $phoneId !== '') {
            $graphUrl = base64_decode('aHR0cHM6Ly9ncmFwaC5mYWNlYm9vay5jb20vdjIwLjAv') . $phoneId . '/messages';
            $suggestions = array_slice((array) ($result['suggestions'] ?? []), 0, 3);
            $textDelivered = false;

            if ($suggestions !== []) {
                $buttons = [];
                foreach ($suggestions as $idx => $sug) {
                    $title = mb_substr(trim((string) ($sug['text'] ?? '')), 0, 20);
                    if ($title !== '') {
                        $buttons[] = [
                            'type' => 'reply',
                            'reply' => [
                                'id' => 'sug_' . ($idx + 1),
                                'title' => $title,
                            ],
                        ];
                    }
                }

                if ($buttons !== []) {
                    $res = Http::withoutVerifying()
                        ->withOptions(['force_ip_resolve' => 'v4'])
                        ->withToken($token)
                        ->timeout(20)
                        ->post($graphUrl, [
                            'messaging_product' => 'whatsapp',
                            'to' => $waPhone,
                            'type' => 'interactive',
                            'interactive' => [
                                'type' => 'button',
                                'body' => ['text' => mb_substr($replyText, 0, 1024)],
                                'action' => ['buttons' => $buttons],
                            ],
                        ]);
                    $textDelivered = $res->successful();
                }
            }

            if (!$textDelivered) {
                Http::withoutVerifying()
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withToken($token)
                    ->timeout(20)
                    ->post($graphUrl, [
                        'messaging_product' => 'whatsapp',
                        'to' => $waPhone,
                        'type' => 'text',
                        'text' => ['body' => $replyText],
                    ]);
            }

            foreach ((array) ($result['media'] ?? []) as $m) {
                $mType = (string) ($m['type'] ?? '');
                $mUrl = (string) ($m['url'] ?? '');
                $mTitle = (string) ($m['title'] ?? '');
                $mCaption = (string) (($m['description'] ?? '') !== '' ? $m['description'] : $mTitle);

                if ($mUrl === '' || !in_array($mType, ['image', 'video', 'pdf'], true)) {
                    continue;
                }

                $waType = $mType === 'pdf' ? 'document' : $mType;
                $mediaPayload = [
                    'link' => $mUrl,
                    'caption' => mb_substr($mCaption, 0, 1024),
                ];
                if ($waType === 'document') {
                    $mediaPayload['filename'] = preg_replace('/[^a-zA-Z0-9._-]/', '_', $mTitle) . '.pdf';
                }

                Http::withoutVerifying()
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withToken($token)
                    ->timeout(25)
                    ->post($graphUrl, [
                        'messaging_product' => 'whatsapp',
                        'to' => $waPhone,
                        'type' => $waType,
                        $waType => $mediaPayload,
                    ]);
            }
        }
    }
}
