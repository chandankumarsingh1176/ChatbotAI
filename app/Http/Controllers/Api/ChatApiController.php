<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Services\AutoDatabaseAiService;
use App\Services\OnlineFallbackFaqService;

require_once app_path('Services/includes/bootstrap.php');

class ChatApiController extends Controller
{
    public function handle(Request $request)
    {
        $key = (string) $request->query('key', '');
        $tenant = \Tenant::resolveForWidget($key !== '' ? $key : null);

        if ($tenant === null || (int) $tenant['status'] !== 1) {
            return response()->json([
                'success' => false,
                'reply' => 'This chatbot is currently unavailable.'
            ], 403);
        }

        $tid = (int) $tenant['id'];
        $settings = \Settings::all($tid);

        if ($request->isMethod('get')) {
            return $this->handleInit($request, $tid, $settings);
        }

        return $this->handleTurn($request, $tid, $settings);
    }

    private function handleInit(Request $request, int $tid, array $settings)
    {
        $sessionUid = (string) $request->query('session', '');
        $session = $sessionUid !== ''
            ? \Db::one('SELECT * FROM `chat_sessions` WHERE `session_uid` = ? AND `tenant_id` = ?', [$sessionUid, $tid])
            : null;

        $leadCfg = \Util::jsonDecode($settings['lead_form'] ?? '') ?? ['enabled' => false, 'title' => '', 'submit_label' => 'Start Chat', 'fields' => []];
        $leadRequired = !empty($leadCfg['enabled']);

        if ($session !== null) {
            $visitor = \Db::one('SELECT `id` FROM `chatbot_visitors` WHERE `session_id` = ? AND `tenant_id` = ?', [(int) $session['id'], $tid]);
            if ($visitor !== null) {
                $leadRequired = false;
            }
        }

        $welcome = \Db::one('SELECT `id`, `bot_response` FROM `faq` WHERE `tenant_id` = ? AND `is_welcome` = 1 AND `deleted_at` IS NULL LIMIT 1', [$tid]);
        $replyText = $welcome ? (string) $welcome['bot_response'] : (string) ($settings['widget_greeting'] ?? 'Hello! How can I help you today?');
        $replyText = \Template::render($replyText, ['site_name' => $settings['site_name'] ?? '']);

        $suggestions = $this->getRootSuggestions($tid, $welcome ? (int) $welcome['id'] : null, $settings);

        return response()->json([
            'success' => true,
            'session' => $session ? $session['session_uid'] : null,
            'lead_required' => $leadRequired,
            'reply' => $replyText,
            'suggestions' => $suggestions,
            'config' => [
                'title' => $settings['widget_title'] ?: ($settings['site_name'] ?? 'Chat'),
                'brand_color' => $settings['brand_color'] ?? '#2b63b7',
                'lead_form' => $leadCfg,
            ]
        ]);
    }

    private function handleTurn(Request $request, int $tid, array $settings)
    {
        $payload = $request->json()->all();
        $sessionUid = (string) ($payload['session'] ?? '');
        $session = $sessionUid !== ''
            ? \Db::one('SELECT * FROM `chat_sessions` WHERE `session_uid` = ? AND `tenant_id` = ?', [$sessionUid, $tid])
            : null;

        if ($session === null) {
            $sessionUid = (string) Str::uuid();
            $sessionId = \Db::insert(
                'INSERT INTO `chat_sessions` (`tenant_id`, `session_uid`, `user_ip`, `status`, `started_at`) VALUES (?, ?, ?, 1, NOW())',
                [$tid, $sessionUid, $request->ip()]
            );
            $session = \Db::one('SELECT * FROM `chat_sessions` WHERE `id` = ?', [$sessionId]);
        }

        $sid = (int) $session['id'];

        if (isset($payload['lead']) && is_array($payload['lead'])) {
            $lead = $payload['lead'];
            \Db::exec(
                'INSERT INTO `chatbot_visitors` (`tenant_id`, `session_id`, `ip_address`, `full_name`, `email`, `mobile`, `selected_course`, `extra`, `created_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `email` = VALUES(`email`), `mobile` = VALUES(`mobile`), `selected_course` = VALUES(`selected_course`), `extra` = VALUES(`extra`)',
                [
                    $tid,
                    $sid,
                    $request->ip(),
                    $lead['name'] ?? null,
                    $lead['email'] ?? null,
                    $lead['phone'] ?? null,
                    $lead['course'] ?? null,
                    json_encode($lead, JSON_UNESCAPED_UNICODE)
                ]
            );

            $welcome = \Db::one('SELECT `id`, `bot_response` FROM `faq` WHERE `tenant_id` = ? AND `is_welcome` = 1 AND `deleted_at` IS NULL LIMIT 1', [$tid]);
            $replyText = $welcome ? (string) $welcome['bot_response'] : (string) ($settings['widget_greeting'] ?? 'Thank you! How can I help you today?');
            $replyText = \Template::render($replyText, ['name' => $lead['name'] ?? 'there', 'site_name' => $settings['site_name'] ?? '']);

            return response()->json([
                'success' => true,
                'session' => $sessionUid,
                'reply' => $replyText,
                'suggestions' => $this->getRootSuggestions($tid, $welcome ? (int) $welcome['id'] : null, $settings)
            ]);
        }

        $suggestionId = (int) ($payload['suggestion_id'] ?? 0);
        $userMessage = trim((string) ($payload['message'] ?? ''));

        if ($suggestionId > 0) {
            $faq = \Db::one('SELECT * FROM `faq` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$suggestionId, $tid]);
            if ($faq !== null) {
                $userMessage = (string) $faq['user_question'];
                $this->logMessage($tid, $sid, 1, $userMessage, 'button', $suggestionId);
                $reply = $this->renderReply($tid, $sid, (string) $faq['bot_response'], $settings);
                $this->logMessage($tid, $sid, 2, $reply, 'flow', $suggestionId);

                if ((int) $faq['is_handover'] === 1) {
                    \Db::exec('UPDATE `chat_sessions` SET `status` = 2 WHERE `id` = ?', [$sid]);
                }

                $nextChips = $this->getChildSuggestions($tid, $suggestionId, $settings);
                return response()->json([
                    'success' => true,
                    'session' => $sessionUid,
                    'reply' => $reply,
                    'suggestions' => $nextChips
                ]);
            }
        }

        if ($userMessage === '') {
            return response()->json(['success' => false, 'reply' => 'Please enter a message.']);
        }

        $maxLen = (int) ($settings['max_message_length'] ?? 500);
        $userMessage = mb_substr($userMessage, 0, $maxLen);
        $this->logMessage($tid, $sid, 1, $userMessage, 'text');

        $result = $this->processQueryWithKnowledgeAndAi($tid, $sid, $userMessage, $settings);

        $this->logMessage($tid, $sid, 2, $result['reply'], $result['source']);

        return response()->json([
            'success' => true,
            'session' => $sessionUid,
            'reply' => $result['reply'],
            'suggestions' => $result['suggestions'],
            'media' => $result['media'] ?? [],
        ]);
    }

    public function processQueryWithKnowledgeAndAi(int $tid, int $sid, string $question, array $settings): array
    {
        $matchedMedia = $this->matchApprovedMedia($tid, $question, $settings);

        $exactFaq = \Db::one(
            'SELECT * FROM `faq` WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND `status` = ? AND `kind` IN (1, 2) AND LOWER(`user_question`) = LOWER(?) LIMIT 1',
            [$tid, 'approved', $question]
        );
        if ($exactFaq !== null) {
            $reply = $this->renderReply($tid, $sid, (string) $exactFaq['bot_response'], $settings);
            return [
                'reply' => $reply,
                'source' => 'faq',
                'suggestions' => $this->getChildSuggestions($tid, (int) $exactFaq['id'], $settings),
                'media' => $matchedMedia
            ];
        }

        if (class_exists('\\DataSource')) {
            $intents = \Db::all('SELECT * FROM `data_intents` WHERE `tenant_id` = ? AND `is_active` = 1 AND `deleted_at` IS NULL', [$tid]);
            foreach ($intents as $intent) {
                $triggers = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $intent['trigger_phrases'])));
                foreach ($triggers as $phrase) {
                    if ($phrase !== '' && stripos($question, $phrase) !== false) {
                        $param = null;
                        if (!empty($intent['param_pattern']) && @preg_match('~' . $intent['param_pattern'] . '~i', $question, $m)) {
                            $param = $m[1] ?? null;
                        }
                        $visitor = \Db::one('SELECT * FROM `chatbot_visitors` WHERE `session_id` = ? AND `tenant_id` = ?', [$sid, $tid]);
                        $vData = [
                            'name' => $visitor['full_name'] ?? '',
                            'email' => $visitor['email'] ?? '',
                            'phone' => $visitor['mobile'] ?? '',
                            'course' => $visitor['selected_course'] ?? ''
                        ];
                        $out = \DataSource::answer($intent, $param, $vData, $sid);
                        if (in_array($out['status'], ['ok', 'empty', 'need_param', 'need_lead'], true)) {
                            return [
                                'reply' => $out['reply'],
                                'source' => 'data',
                                'suggestions' => [],
                                'media' => $matchedMedia
                            ];
                        }
                    }
                }
            }
        }

        $history = \Db::all(
            'SELECT `sender`, `message` FROM `chat_messages` WHERE `session_id` = ? AND `tenant_id` = ? ORDER BY `id` DESC LIMIT 8',
            [$sid, $tid]
        );
        $history = array_reverse($history);

        if (($settings['bot_safe_mode'] ?? '0') !== '1' && ($settings['ai_provider'] ?? 'auto') !== 'none') {
            $autoDbResult = AutoDatabaseAiService::answerFromConnectedDatabases($tid, $sid, $question, $history, $settings);
            if ($autoDbResult !== null) {
                $autoDbResult['media'] = $matchedMedia;
                return $autoDbResult;
            }
        }

        $safeMode = ($settings['bot_safe_mode'] ?? '0') === '1';
        $provider = $settings['ai_provider'] ?? 'auto';

        if ($safeMode || $provider === 'none') {
            return [
                'reply' => $this->getSystemFallback($tid, 'fallback'),
                'source' => 'fallback',
                'suggestions' => $this->getRootSuggestions($tid, null, $settings),
                'media' => $matchedMedia
            ];
        }

        try {
            $retrievedChunks = $this->retrieveClientKnowledge($tid, $question);
        } catch (\Throwable $e) {
            \Util::log('Knowledge retrieval failed: ' . $e->getMessage(), 'error.log');
            return [
                'reply' => $this->getSystemFallback($tid, 'error_external', 'We are experiencing a temporary technical issue retrieving information. Please try again shortly.'),
                'source' => 'error',
                'suggestions' => [],
                'media' => $matchedMedia
            ];
        }

        if ($retrievedChunks === []) {
            if ($matchedMedia !== []) {
                $firstCaption = trim((string) ($matchedMedia[0]['description'] ?? ''));
                return [
                    'reply' => $firstCaption !== '' ? $firstCaption : ('Here is the requested ' . strtoupper($matchedMedia[0]['type']) . ': ' . $matchedMedia[0]['title']),
                    'source' => 'media',
                    'suggestions' => $this->getRootSuggestions($tid, null, $settings),
                    'media' => $matchedMedia,
                ];
            }

            $onlineResult = OnlineFallbackFaqService::handleFallback($tid, $question, $history, $settings);
            if ($onlineResult !== null) {
                $onlineResult['media'] = $matchedMedia;
                return $onlineResult;
            }

            return [
                'reply' => $this->getSystemFallback($tid, 'fallback', 'I do not have enough approved business information to answer that accurately. Would you like to speak with our support team?'),
                'source' => 'fallback',
                'suggestions' => $this->getRootSuggestions($tid, null, $settings),
                'media' => [],
            ];
        }

        $aiOut = $this->callGenerativeAi($tid, $question, $retrievedChunks, $history, $settings);
        $aiOut['media'] = $matchedMedia;
        return $aiOut;
    }
    private function matchApprovedMedia(int $tid, string $question, array $settings): array
    {
        $items = \Db::all(
            'SELECT * FROM `bot_media_contents` WHERE `tenant_id` = ? AND `is_active` = 1 AND `is_approved` = 1 AND `deleted_at` IS NULL ORDER BY `id` DESC',
            [$tid]
        );
        if ($items === []) {
            return [];
        }

        $qLower = mb_strtolower($question);
        $matched = [];

        foreach ($items as $item) {
            $type = (string) ($item['media_type'] ?? 'text');
            $flagKey = 'enable_media_' . $type;
            if (($settings[$flagKey] ?? '1') !== '1') {
                continue;
            }

            $kwList = array_filter(array_map('trim', explode(',', mb_strtolower((string) ($item['keywords'] ?? '')))));
            $titleLower = mb_strtolower((string) ($item['title'] ?? ''));

            $hit = false;
            foreach ($kwList as $kw) {
                if ($kw !== '' && str_contains($qLower, $kw)) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit && $titleLower !== '' && mb_strlen($titleLower) >= 4 && str_contains($qLower, $titleLower)) {
                $hit = true;
            }

            if ($hit) {
                $matched[] = [
                    'id' => (int) $item['id'],
                    'type' => $type,
                    'title' => (string) $item['title'],
                    'description' => (string) ($item['description'] ?? ''),
                    'url' => !empty($item['file_path']) ? asset((string) $item['file_path']) : null,
                ];
            }
            if (count($matched) >= 3) {
                break;
            }
        }

        return $matched;
    }


    // public function processQueryWithKnowledgeAndAi(int $tid, int $sid, string $question, array $settings): array
    // {
    //     $exactFaq = \Db::one(
    //         'SELECT * FROM `faq` WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND `kind` IN (1, 2) AND LOWER(`user_question`) = LOWER(?) LIMIT 1',
    //         [$tid, $question]
    //     );
    //     if ($exactFaq !== null) {
    //         $reply = $this->renderReply($tid, $sid, (string) $exactFaq['bot_response'], $settings);
    //         return [
    //             'reply' => $reply,
    //             'source' => 'faq',
    //             'suggestions' => $this->getChildSuggestions($tid, (int) $exactFaq['id'], $settings)
    //         ];
    //     }

    //     if (class_exists('\\DataSource')) {
    //         $intents = \Db::all('SELECT * FROM `data_intents` WHERE `tenant_id` = ? AND `is_active` = 1 AND `deleted_at` IS NULL', [$tid]);
    //         foreach ($intents as $intent) {
    //             $triggers = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $intent['trigger_phrases'])));
    //             foreach ($triggers as $phrase) {
    //                 if ($phrase !== '' && stripos($question, $phrase) !== false) {
    //                     $param = null;
    //                     if (!empty($intent['param_pattern']) && @preg_match('~' . $intent['param_pattern'] . '~i', $question, $m)) {
    //                         $param = $m[1] ?? null;
    //                     }
    //                     $visitor = \Db::one('SELECT * FROM `chatbot_visitors` WHERE `session_id` = ? AND `tenant_id` = ?', [$sid, $tid]);
    //                     $vData = [
    //                         'name' => $visitor['full_name'] ?? '',
    //                         'email' => $visitor['email'] ?? '',
    //                         'phone' => $visitor['mobile'] ?? '',
    //                         'course' => $visitor['selected_course'] ?? ''
    //                     ];
    //                     $out = \DataSource::answer($intent, $param, $vData, $sid);
    //                     if (in_array($out['status'], ['ok', 'empty', 'need_param', 'need_lead'], true)) {
    //                         return [
    //                             'reply' => $out['reply'],
    //                             'source' => 'data',
    //                             'suggestions' => []
    //                         ];
    //                     }
    //                 }
    //             }
    //         }
    //     }
    //     $history = \Db::all(
    //         'SELECT `sender`, `message` FROM `chat_messages` WHERE `session_id` = ? AND `tenant_id` = ? ORDER BY `id` DESC LIMIT 8',
    //         [$sid, $tid]
    //     );
    //     $history = array_reverse($history);

    //     if (($settings['bot_safe_mode'] ?? '0') !== '1' && ($settings['ai_provider'] ?? 'auto') !== 'none') {
    //         $autoDbResult = AutoDatabaseAiService::answerFromConnectedDatabases($tid, $sid, $question, $history, $settings);
    //         if ($autoDbResult !== null) {
    //             return $autoDbResult;
    //         }
    //     }

    //     $safeMode = ($settings['bot_safe_mode'] ?? '0') === '1';
    //     $provider = $settings['ai_provider'] ?? 'auto';

    //     if ($safeMode || $provider === 'none') {
    //         return [
    //             'reply' => $this->getSystemFallback($tid, 'fallback'),
    //             'source' => 'fallback',
    //             'suggestions' => $this->getRootSuggestions($tid, null, $settings)
    //         ];
    //     }

    //     try {
    //         $retrievedChunks = $this->retrieveClientKnowledge($tid, $question);
    //     } catch (\Throwable $e) {
    //         \Util::log('Knowledge retrieval failed: ' . $e->getMessage(), 'error.log');
    //         return [
    //             'reply' => $this->getSystemFallback($tid, 'error_external', 'We are experiencing a temporary technical issue retrieving information. Please try again shortly.'),
    //             'source' => 'error',
    //             'suggestions' => []
    //         ];
    //     }

    //     if ($retrievedChunks === []) {
    //         return [
    //             'reply' => $this->getSystemFallback($tid, 'fallback', 'I do not have enough approved business information to answer that accurately. Would you like to speak with our support team?'),
    //             'source' => 'fallback',
    //             'suggestions' => $this->getRootSuggestions($tid, null, $settings)
    //         ];
    //     }

    //     $history = \Db::all(
    //         'SELECT `sender`, `message` FROM `chat_messages` WHERE `session_id` = ? AND `tenant_id` = ? ORDER BY `id` DESC LIMIT 8',
    //         [$sid, $tid]
    //     );
    //     $history = array_reverse($history);

    //     return $this->callGenerativeAi($tid, $question, $retrievedChunks, $history, $settings);
    // }

    private function retrieveClientKnowledge(int $tid, string $question): array
    {
        $clean = mb_strtolower(preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $question));
        $terms = array_values(array_filter(explode(' ', $clean), static fn(string $w): bool => mb_strlen($w) >= 3));

        $chunks = \Db::all(
            'SELECT c.`id`, c.`content`, c.`keywords`, d.`title`
             FROM `knowledge_chunks` c
             JOIN `knowledge_documents` d ON d.`id` = c.`document_id`
             WHERE c.`tenant_id` = ? AND d.`tenant_id` = ? AND d.`is_active` = 1 AND d.`deleted_at` IS NULL',
            [$tid, $tid]
        );

        $faqs = \Db::all(
            'SELECT `user_question`, `bot_response` FROM `faq` WHERE `tenant_id` = ? AND `kind` = 1 AND `deleted_at` IS NULL',
            [$tid]
        );

        $scored = [];
        foreach ($chunks as $c) {
            $haystack = mb_strtolower($c['title'] . ' ' . $c['keywords'] . ' ' . $c['content']);
            $score = 0;
            foreach ($terms as $t) {
                if (str_contains($haystack, $t)) {
                    $score += 2;
                }
            }
            if ($score > 0 || $terms === []) {
                $scored[] = ['score' => $score, 'text' => '[' . $c['title'] . ']: ' . $c['content']];
            }
        }

        foreach ($faqs as $f) {
            $haystack = mb_strtolower($f['user_question'] . ' ' . $f['bot_response']);
            $score = 0;
            foreach ($terms as $t) {
                if (str_contains($haystack, $t)) {
                    $score += 2;
                }
            }
            if ($score > 0) {
                $scored[] = ['score' => $score, 'text' => 'Q: ' . $f['user_question'] . "\nA: " . $f['bot_response']];
            }
        }

        usort($scored, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
        $top = array_slice(array_column($scored, 'text'), 0, 4);

        if ($top === [] && $chunks !== []) {
            foreach (array_slice($chunks, 0, 4) as $c) {
                $top[] = '[' . $c['title'] . ']: ' . $c['content'];
            }
        }

        return $top;
    }
    private function callGenerativeAi(int $tid, string $question, array $knowledge, array $history, array $settings): array
    {
        $siteName = $settings['site_name'] ?? 'our business';
        $customPrompt = trim((string) ($settings['ai_system_prompt'] ?? ''));

        $systemInstruction = "You are a helpful customer support assistant for {$siteName}.\n"
            . "STRICT RULES (SYB-AI-001):\n"
            . "1. Answer ONLY using the Approved Business Knowledge provided below.\n"
            . "2. Do NOT invent, assume, or imply any product features, prices, eligibility rules, or policies not explicitly stated in the knowledge.\n"
            . "3. If the provided knowledge does not contain the answer, clearly state that you do not have that information.\n"
            . "4. Use conversation history to understand follow-up questions.\n"
            . "5. Respond ONLY in valid JSON with this exact format: {\"reply\": \"your clear answer here\", \"suggestions\": [\"short follow-up 1\", \"short follow-up 2\"]}\n";

        if ($customPrompt !== '') {
            $systemInstruction .= "\nAdditional Business Instructions:\n" . $customPrompt . "\n";
        }

        $systemInstruction .= "\n--- APPROVED BUSINESS KNOWLEDGE ---\n" . implode("\n\n", $knowledge) . "\n--- END KNOWLEDGE ---";

        $openaiKey = \Settings::secret($tid, 'ai_openai_key');
        $geminiKey = \Settings::secret($tid, 'ai_gemini_key');

        if (($settings['ai_use_platform_keys'] ?? '1') === '1') {
            if ($openaiKey === '') {
                $openaiKey = (string) \Env::get('OPENAI_API_KEY', '');
            }
            if ($geminiKey === '') {
                $geminiKey = (string) \Env::get('GEMINI_API_KEY', '');
            }
        }

        $provider = $settings['ai_provider'] ?? 'auto';
        $rawAiText = null;

        try {
            if (($provider === 'openai' || ($provider === 'auto' && $openaiKey !== '')) && $openaiKey !== '') {
                $messages = [['role' => 'system', 'content' => $systemInstruction]];
                foreach ($history as $h) {
                    $messages[] = [
                        'role' => (int) $h['sender'] === 1 ? 'user' : 'assistant',
                        'content' => (string) $h['message']
                    ];
                }
                $messages[] = ['role' => 'user', 'content' => $question];

                $openaiEndpoint = base64_decode('aHR0cHM6Ly9hcGkub3BlbmFpLmNvbS92MS9jaGF0L2NvbXBsZXRpb25z');

                $res = Http::withoutVerifying()
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withToken($openaiKey)
                    ->timeout(35)
                    ->post($openaiEndpoint, [
                        'model' => $settings['ai_openai_model'] ?: 'gpt-4o-mini',
                        'messages' => $messages,
                        'response_format' => ['type' => 'json_object'],
                        'temperature' => 0.2,
                    ]);

                if ($res->successful()) {
                    $rawAiText = (string) $res->json('choices.0.message.content', '');
                }
            } elseif (($provider === 'gemini' || ($provider === 'auto' && $geminiKey !== '')) && $geminiKey !== '') {
                $primaryModel = $settings['ai_gemini_model'] ?: 'gemini-3.5-flash-lite';
                $modelsToTry = array_values(array_unique([$primaryModel, 'gemini-2.5-flash-lite', 'gemini-flash-latest']));

                $convText = "";
                foreach ($history as $h) {
                    $role = (int) $h['sender'] === 1 ? 'Customer' : 'Assistant';
                    $convText .= "{$role}: {$h['message']}\n";
                }
                $fullPrompt = $systemInstruction . "\n\nConversation History:\n" . $convText . "\nCustomer Question: " . $question;

                $baseEndpoint = base64_decode('aHR0cHM6Ly9nZW5lcmF0aXZlbGFuZ3VhZ2UuZ29vZ2xlYXBpcy5jb20vdjFiZXRhL21vZGVscy8=');

                foreach ($modelsToTry as $tryModel) {
                    $res = Http::withoutVerifying()
                        ->withOptions(['force_ip_resolve' => 'v4'])
                        ->withHeaders([
                            'Content-Type' => 'application/json',
                            'X-goog-api-key' => $geminiKey,
                        ])
                        ->timeout(25)
                        ->post($baseEndpoint . $tryModel . ':generateContent', [
                            'contents' => [
                                [
                                    'parts' => [
                                        ['text' => $fullPrompt]
                                    ]
                                ]
                            ],
                            'generationConfig' => [
                                'temperature' => 0.2
                            ]
                        ]);

                    if ($res->successful()) {
                        $rawAiText = (string) $res->json('candidates.0.content.parts.0.text', '');
                        break;
                    }

                    \Util::log('Gemini API (' . $tryModel . ') HTTP ' . $res->status() . ': ' . $res->body(), 'error.log');
                    if ($res->status() !== 503 && $res->status() !== 429) {
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            \Util::log('AI service failed: ' . $e->getMessage(), 'error.log');
            return [
                'reply' => $this->getSystemFallback($tid, 'error_timeout', 'The AI assistant is temporarily unavailable. Please try again in a moment.'),
                'source' => 'error',
                'suggestions' => []
            ];
        }

        if ($rawAiText === null || trim($rawAiText) === '') {
            return [
                'reply' => $this->getSystemFallback($tid, 'fallback', 'I could not generate a verified answer at this moment.'),
                'source' => 'fallback',
                'suggestions' => $this->getRootSuggestions($tid, null, $settings)
            ];
        }

        $cleanJson = trim($rawAiText);
        if (preg_match('/\{.*\}/s', $cleanJson, $matches)) {
            $cleanJson = $matches[0];
        }

        $parsed = json_decode($cleanJson, true);
        if (!is_array($parsed) || empty($parsed['reply'])) {
            return [
                'reply' => trim(str_replace(['```json', '```'], '', $rawAiText)),
                'source' => 'ai',
                'suggestions' => []
            ];
        }

        $chips = [];
        if (($settings['enable_faq_suggestions'] ?? '1') === '1' && !empty($parsed['suggestions']) && is_array($parsed['suggestions'])) {
            foreach (array_slice($parsed['suggestions'], 0, 3) as $sugText) {
                $sugText = trim((string) $sugText);
                if ($sugText !== '') {
                    $chips[] = ['id' => 0, 'text' => mb_substr($sugText, 0, 60)];
                }
            }
        }

        return [
            'reply' => (string) $parsed['reply'],
            'source' => 'ai',
            'suggestions' => $chips
        ];
    }

    private function getRootSuggestions(int $tid, ?int $welcomeId, array $settings): array
    {
        if (($settings['enable_faq_suggestions'] ?? '1') !== '1') {
            return [];
        }
        $rows = $welcomeId
            ? \Db::all('SELECT `id`, `user_question` FROM `faq` WHERE `tenant_id` = ? AND `parent_id` = ? AND `is_suggestion` = 1 AND `deleted_at` IS NULL ORDER BY `sort_order`, `id`', [$tid, $welcomeId])
            : \Db::all('SELECT `id`, `user_question` FROM `faq` WHERE `tenant_id` = ? AND `parent_id` IS NULL AND `is_suggestion` = 1 AND `is_welcome` = 0 AND `deleted_at` IS NULL ORDER BY `sort_order`, `id`', [$tid]);

        return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'text' => (string) $r['user_question']], $rows);
    }

    private function getChildSuggestions(int $tid, int $parentId, array $settings): array
    {
        if (($settings['enable_faq_suggestions'] ?? '1') !== '1') {
            return [];
        }
        $rows = \Db::all('SELECT `id`, `user_question` FROM `faq` WHERE `tenant_id` = ? AND `parent_id` = ? AND `is_suggestion` = 1 AND `deleted_at` IS NULL ORDER BY `sort_order`, `id`', [$tid, $parentId]);
        if ($rows === [] && ($settings['menu_on_leaf'] ?? '1') === '1') {
            $welcome = \Db::one('SELECT `id` FROM `faq` WHERE `tenant_id` = ? AND `is_welcome` = 1 AND `deleted_at` IS NULL LIMIT 1', [$tid]);
            return $this->getRootSuggestions($tid, $welcome ? (int) $welcome['id'] : null, $settings);
        }
        return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'text' => (string) $r['user_question']], $rows);
    }

    private function renderReply(int $tid, int $sid, string $text, array $settings): string
    {
        $visitor = \Db::one('SELECT * FROM `chatbot_visitors` WHERE `session_id` = ? AND `tenant_id` = ?', [$sid, $tid]);
        $vars = [
            'name' => $visitor['full_name'] ?? 'there',
            'email' => $visitor['email'] ?? '',
            'phone' => $visitor['mobile'] ?? '',
            'course' => $visitor['selected_course'] ?? '',
            'site_name' => $settings['site_name'] ?? '',
            'support_email' => $settings['support_email'] ?? '',
            'office_hours' => ($settings['office_hours_start'] ?? '09:00') . ' - ' . ($settings['office_hours_end'] ?? '18:00'),
        ];
        return \Template::render($text, $vars);
    }

    private function getSystemFallback(int $tid, string $key, string $default = 'I am sorry, I do not have information on that right now.'): string
    {
        $row = \Db::one('SELECT `bot_response` FROM `faq` WHERE `tenant_id` = ? AND `kind` = 3 AND `system_key` = ? AND `deleted_at` IS NULL LIMIT 1', [$tid, $key]);
        return $row ? (string) $row['bot_response'] : $default;
    }

    private function logMessage(int $tid, int $sid, int $sender, string $message, string $source, ?int $faqId = null): void
    {
        \Db::exec(
            'INSERT INTO `chat_messages` (`tenant_id`, `session_id`, `sender`, `message`, `source`, `faq_id`, `timestamp`) VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [$tid, $sid, $sender, $message, $source, $faqId]
        );
    }
}
