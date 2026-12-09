<?php
declare(strict_types=1);

/**
 * Optional AI fallback (OpenAI and/or Gemini). Used only after flow, FAQ and live-data answers found nothing.
 * Keys come from the business's own encrypted settings, or from the platform .env when ai_use_platform_keys = 1.
 */
final class Ai
{
    private const OPENAI_URL = 'https://api.openai.com/v1/chat/completions';
    private const GEMINI_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';
    private const TIMEOUT = 20;

    /**
     * @param array<string,mixed> $tenant
     * @param array<int,array{role:string,text:string}> $history oldest first, role = user|bot
     */
    public static function reply(array $tenant, string $question, array $history, string $knowledge): ?string
    {
        $id = (int) $tenant['id'];
        $s = Settings::all($id);
        if ($s['bot_safe_mode'] === '1') {
            return null;
        }
        $provider = $s['ai_provider'];
        if ($provider === 'none') {
            return null;
        }

        $system = self::systemPrompt($tenant, $s, $knowledge);
        $openaiKey = self::key($id, 'ai_openai_key', 'GPT_API_KEY', $s);
        $geminiKey = self::key($id, 'ai_gemini_key', 'GEMINI_API_KEY', $s);

        $answer = null;
        if (in_array($provider, ['auto', 'openai'], true) && $openaiKey !== null) {
            $answer = self::openai($openaiKey, $s['ai_openai_model'], $system, $history, $question);
        }
        if ($answer === null && in_array($provider, ['auto', 'gemini'], true) && $geminiKey !== null) {
            $answer = self::gemini($geminiKey, $s['ai_gemini_model'], $system, $history, $question);
        }
        return $answer === null ? null : mb_substr(trim($answer), 0, 2000);
    }

    public static function available(int $tenantId): bool
    {
        $s = Settings::all($tenantId);
        return $s['ai_provider'] !== 'none'
            && (self::key($tenantId, 'ai_openai_key', 'GPT_API_KEY', $s) !== null
                || self::key($tenantId, 'ai_gemini_key', 'GEMINI_API_KEY', $s) !== null);
    }

    /** @param array<string,string> $s */
    private static function key(int $tenantId, string $secretName, string $envName, array $s): ?string
    {
        $own = Settings::secret($tenantId, $secretName);
        if ($own !== null && $own !== '') {
            return $own;
        }
        if ($s['ai_use_platform_keys'] === '1') {
            $platform = (string) Env::get($envName, '');
            return $platform !== '' ? $platform : null;
        }
        return null;
    }

    /**
     * @param array<string,mixed> $tenant
     * @param array<string,string> $s
     */
    private static function systemPrompt(array $tenant, array $s, string $knowledge): string
    {
        $vars = Template::builtins($tenant);
        $base = trim($s['ai_system_prompt']);
        if ($base === '') {
            $base = 'You are the virtual assistant of {{site_name}}. Answer briefly and politely, only about this business. '
                . 'If you do not know the answer, say so and suggest contacting {{support_email|the team}}. Never invent prices, dates or policies.';
        }
        $prompt = Template::render($base, $vars);
        if ($knowledge !== '') {
            $prompt .= "\n\nBusiness knowledge (prefer this over anything else):\n" . $knowledge;
        }
        return $prompt;
    }

    /** @param array<int,array{role:string,text:string}> $history */
    private static function openai(string $key, string $model, string $system, array $history, string $question): ?string
    {
        $messages = [['role' => 'system', 'content' => $system]];
        foreach ($history as $turn) {
            $messages[] = ['role' => $turn['role'] === 'user' ? 'user' : 'assistant', 'content' => $turn['text']];
        }
        $messages[] = ['role' => 'user', 'content' => $question];

        $data = self::post(self::OPENAI_URL, ['Authorization: Bearer ' . $key], ['model' => $model, 'messages' => $messages, 'temperature' => 0.4, 'max_tokens' => 400], 'OpenAI');
        $text = $data['choices'][0]['message']['content'] ?? null;
        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    /** @param array<int,array{role:string,text:string}> $history */
    private static function gemini(string $key, string $model, string $system, array $history, string $question): ?string
    {
        $contents = [];
        foreach ($history as $turn) {
            $contents[] = ['role' => $turn['role'] === 'user' ? 'user' : 'model', 'parts' => [['text' => $turn['text']]]];
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => $question]]];

        $url = self::GEMINI_URL . rawurlencode($model) . ':generateContent';
        $data = self::post($url, ['x-goog-api-key: ' . $key], [
            'system_instruction' => ['parts' => [['text' => $system]]],
            'contents'           => $contents,
            'generationConfig'   => ['temperature' => 0.4, 'maxOutputTokens' => 400],
        ], 'Gemini');
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
        return is_string($text) && trim($text) !== '' ? $text : null;
    }

    /**
     * @param array<int,string> $headers
     * @param array<string,mixed> $payload
     * @return array<string,mixed>|null
     */
    private static function post(string $url, array $headers, array $payload, string $label): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $headers),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
        ]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $status >= 400) {
            // Never log the key or the request; the status and a short slice of the provider's error are enough.
            Util::log("$label request failed (HTTP $status) " . ($error !== '' ? $error : Util::truncate((string) $body, 200)), 'ai.log');
            return null;
        }
        $data = json_decode((string) $body, true);
        return is_array($data) ? $data : null;
    }
}
