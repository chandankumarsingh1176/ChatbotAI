<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OnlineFallbackFaqService
{
    public static function handleFallback(int $tid, string $question, array $history, array $settings): ?array
    {
        $enabled = (string) ($settings['enable_online_fallback'] ?? '');
        if ($enabled === '') {
            $row = \Db::one('SELECT * FROM `settings` WHERE `tenant_id` = ? AND (`key` = ? OR `setting_key` = ? OR `name` = ?) LIMIT 1', [$tid, 'enable_online_fallback', 'enable_online_fallback', 'enable_online_fallback']);
            $enabled = (string) ($row['value'] ?? $row['setting_value'] ?? '1');
        }

        if ($enabled === '0') {
            return null;
        }

        if (($settings['bot_safe_mode'] ?? '0') === '1' || ($settings['ai_provider'] ?? 'auto') === 'none') {
            return null;
        }

        $cleanQ = trim($question);
        if (mb_strlen($cleanQ) < 5 || self::isGreetingOrNoise($cleanQ)) {
            return null;
        }

        $onlineFact = self::searchAndExtractOnlineFact($tid, $cleanQ, $history, $settings);
        if ($onlineFact === null || empty($onlineFact['found']) || empty($onlineFact['reply'])) {
            return null;
        }

        $reply = trim((string) $onlineFact['reply']);
        $candidateQuestion = trim((string) ($onlineFact['canonical_question'] ?? $cleanQ));
        $candidateFact = trim((string) ($onlineFact['reusable_fact'] ?? $reply));
        $sourceUrl = trim((string) ($onlineFact['source_url'] ?? ''));
        $isReusable = !empty($onlineFact['is_reusable']);

        if (($settings['enable_online_faq_learning'] ?? '1') !== '0' && $isReusable && mb_strlen($candidateFact) >= 15) {
            self::savePendingFaqCandidate($tid, $candidateQuestion, $candidateFact, $sourceUrl);
        }

        $chips = [];
        if (($settings['enable_faq_suggestions'] ?? '1') === '1' && !empty($onlineFact['suggestions']) && is_array($onlineFact['suggestions'])) {
            foreach (array_slice($onlineFact['suggestions'], 0, 3) as $s) {
                $s = trim((string) $s);
                if ($s !== '') {
                    $chips[] = ['id' => 0, 'text' => mb_substr($s, 0, 60)];
                }
            }
        }

        return [
            'reply' => $reply,
            'source' => 'online',
            'suggestions' => $chips,
        ];
    }

    private static function isGreetingOrNoise(string $text): bool
    {
        $clean = mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}\s]/u', '', $text)));
        $greetings = ['hi', 'hello', 'hey', 'hii', 'namaste', 'good morning', 'good evening', 'good afternoon', 'thanks', 'thank you', 'ok', 'okay', 'bye', 'yes', 'no'];
        return in_array($clean, $greetings, true);
    }

    private static function searchAndExtractOnlineFact(int $tid, string $question, array $history, array $settings): ?array
    {
        $siteName = $settings['site_name'] ?? 'our business';
        $conv = "";
        foreach ($history as $h) {
            $role = (int) ($h['sender'] ?? 1) === 1 ? 'User' : 'Assistant';
            $conv .= "{$role}: {$h['message']}\n";
        }

        $prompt = "You are a helpful factual assistant for {$siteName}. The user asked a question not found in our internal database.\n"
            . "Answer clearly if it is a general, verifiable factual or educational question. If it requires private internal company data you do not have, return {\"found\": false}.\n"
            . "Respond ONLY with valid JSON in this exact format:\n"
            . "{\"found\": true, \"reply\": \"clear, helpful answer\", \"canonical_question\": \"clean FAQ question\", \"reusable_fact\": \"concise factual answer\", \"source_url\": \"\", \"is_reusable\": true, \"suggestions\": [\"follow-up 1\", \"follow-up 2\"]}\n\n"
            . "Conversation History:\n{$conv}\nUser Question: {$question}";

        $raw = self::callAiRaw($tid, $prompt, $settings);
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        if (preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
            if (is_array($parsed)) {
                return $parsed;
            }
        }

        $plain = trim(str_replace(['```json', '```'], '', $raw));
        return [
            'found' => true,
            'reply' => $plain,
            'canonical_question' => $question,
            'reusable_fact' => $plain,
            'source_url' => '',
            'is_reusable' => true,
            'suggestions' => [],
        ];
    }
    private static function callAiRaw(int $tid, string $prompt, array $settings): ?string
    {
        $openaiKey = \Settings::secret($tid, 'ai_openai_key');
        $geminiKey = \Settings::secret($tid, 'ai_gemini_key');

        if (($settings['ai_use_platform_keys'] ?? '1') === '1') {
            if ($openaiKey === '') {
                $openaiKey = (string) (env('OPENAI_API_KEY') ?: \Env::get('OPENAI_API_KEY', ''));
            }
            if ($geminiKey === '') {
                $geminiKey = (string) (env('GEMINI_API_KEY') ?: \Env::get('GEMINI_API_KEY', ''));
            }
        }

        if ($openaiKey === '' && $geminiKey === '') {
            Log::warning('OnlineFallbackFaqService: Both OpenAI and Gemini keys are empty for tenant ' . $tid);
            return null;
        }

        $provider = $settings['ai_provider'] ?? 'auto';

        try {
            if (($provider === 'openai' || ($provider === 'auto' && $openaiKey !== '')) && $openaiKey !== '') {
                $openaiEndpoint = base64_decode('aHR0cHM6Ly9hcGkub3BlbmFpLmNvbS92MS9jaGF0L2NvbXBsZXRpb25z');
                $res = Http::withoutVerifying()
                    ->withOptions(['force_ip_resolve' => 'v4'])
                    ->withToken($openaiKey)
                    ->timeout(25)
                    ->post($openaiEndpoint, [
                        'model' => $settings['ai_openai_model'] ?: 'gpt-4o-mini',
                        'messages' => [['role' => 'user', 'content' => $prompt]],
                        'response_format' => ['type' => 'json_object'],
                        'temperature' => 0.2,
                    ]);

                if ($res->successful()) {
                    return (string) $res->json('choices.0.message.content', '');
                }
                Log::error('OnlineFallback OpenAI HTTP ' . $res->status() . ': ' . $res->body());
            } elseif (($provider === 'gemini' || ($provider === 'auto' && $geminiKey !== '')) && $geminiKey !== '') {
                $primaryModel = trim((string) ($settings['ai_gemini_model'] ?? ''));
                if ($primaryModel === '' || $primaryModel === 'gemini-1.5-flash') {
                    $primaryModel = 'gemini-2.5-flash';
                }
                $modelsToTry = array_values(array_unique([$primaryModel, 'gemini-2.5-flash', 'gemini-2.0-flash', 'gemini-flash-latest']));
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
                            'contents' => [['parts' => [['text' => $prompt]]]],
                            'generationConfig' => ['temperature' => 0.2]
                        ]);

                    if ($res->successful()) {
                        return (string) $res->json('candidates.0.content.parts.0.text', '');
                    }
                    Log::error('OnlineFallback Gemini (' . $tryModel . ') HTTP ' . $res->status() . ': ' . $res->body());
                    if ($res->status() !== 503 && $res->status() !== 429 && $res->status() !== 404) {
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('OnlineFallbackFaqService exception: ' . $e->getMessage());
        }

        return null;
    }

    private static function savePendingFaqCandidate(int $tid, string $question, string $answer, string $sourceUrl): void
    {
        $normalized = mb_strtolower(preg_replace('/\s+/', ' ', trim($answer)));
        $hash = hash('sha256', $normalized);

        $dupHash = \Db::one(
            'SELECT `id` FROM `faq` WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND `content_hash` = ? LIMIT 1',
            [$tid, $hash]
        );
        if ($dupHash !== null) {
            return;
        }

        $qNorm = mb_strtolower(preg_replace('/\s+/', ' ', trim($question)));
        $existingFaqs = \Db::all(
            'SELECT `user_question`, `bot_response` FROM `faq` WHERE `tenant_id` = ? AND `deleted_at` IS NULL ORDER BY `id` DESC LIMIT 200',
            [$tid]
        );

        foreach ($existingFaqs as $row) {
            $rowQ = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) ($row['user_question'] ?? ''))));
            $rowA = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) ($row['bot_response'] ?? ''))));

            if ($rowQ !== '' && $rowQ === $qNorm) {
                return;
            }
            if ($rowA !== '' && ($rowA === $normalized || str_contains($rowA, $normalized))) {
                return;
            }
            if ($rowQ !== '') {
                similar_text($qNorm, $rowQ, $pct);
                if ($pct >= 88.0) {
                    return;
                }
            }
        }

        $existingChunks = \Db::all(
            'SELECT c.`content` FROM `knowledge_chunks` c
             INNER JOIN `knowledge_documents` d ON d.`id` = c.`document_id`
             WHERE c.`tenant_id` = ? AND d.`deleted_at` IS NULL LIMIT 200',
            [$tid]
        );
        foreach ($existingChunks as $ch) {
            $chText = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) ($ch['content'] ?? ''))));
            if ($chText !== '' && str_contains($chText, $normalized)) {
                return;
            }
        }

        try {
            \Db::exec(
                'INSERT INTO `faq` (`tenant_id`, `kind`, `user_question`, `bot_response`, `status`, `source_type`, `source_url`, `content_hash`, `created_at`) VALUES (?, 1, ?, ?, ?, ?, ?, ?, NOW())',
                [
                    $tid,
                    mb_substr($question, 0, 255),
                    $answer,
                    'pending',
                    'online_fallback',
                    $sourceUrl !== '' ? mb_substr($sourceUrl, 0, 500) : null,
                    $hash,
                ]
            );
        } catch (\Throwable $e) {
            Log::error('Pending FAQ candidate save failed: ' . $e->getMessage());
        }
    }
}
