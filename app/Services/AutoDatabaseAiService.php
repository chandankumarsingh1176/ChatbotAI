<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class AutoDatabaseAiService
{
    public static function answerFromConnectedDatabases(int $tid, int $sid, string $question, array $history, array $settings): ?array
    {
        $sources = \Db::all(
            'SELECT * FROM `data_sources` WHERE `tenant_id` = ? AND `type` = ? AND `is_active` = 1 AND `deleted_at` IS NULL',
            [$tid, 'mysql']
        );

        if ($sources === []) {
            return null;
        }

        $connections = [];
        $schemaMap = [];

        foreach ($sources as $src) {
            $srcId = (int) $src['id'];
            $rawCfg = !empty($src['config_enc']) ? \Crypto::decrypt((string) $src['config_enc']) : (string) ($src['config_json'] ?? '');
            $cfg = \Util::jsonDecode($rawCfg) ?? [];
            $pass = !empty($src['secret_enc']) ? \Crypto::decrypt((string) $src['secret_enc']) : (string) ($cfg['password'] ?? '');

            try {
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                    $cfg['host'] ?? '127.0.0.1',
                    (int) ($cfg['port'] ?? 3306),
                    $cfg['database'] ?? ''
                );
                $pdo = new \PDO($dsn, (string) ($cfg['user'] ?? ''), $pass, [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::ATTR_TIMEOUT => 5,
                ]);

                $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
                $dbTables = [];

                foreach (array_slice($tables, 0, 35) as $table) {
                    if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $table)) {
                        continue;
                    }
                    $cols = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(\PDO::FETCH_ASSOC);
                    $colList = [];
                    foreach ($cols as $c) {
                        $field = (string) $c['Field'];
                        if (stripos($field, 'password') !== false || stripos($field, 'token') !== false || stripos($field, 'secret') !== false) {
                            continue;
                        }
                        $colList[] = $field . ' (' . $c['Type'] . ')';
                    }
                    $dbTables[$table] = implode(', ', $colList);
                }

                if ($dbTables !== []) {
                    $connections[$srcId] = [
                        'name' => (string) $src['name'],
                        'pdo' => $pdo,
                    ];
                    $schemaMap[] = [
                        'source_id' => $srcId,
                        'database_label' => (string) $src['name'],
                        'tables' => $dbTables,
                    ];
                }
            } catch (\Throwable $e) {
                \Util::log('AutoDB schema load failed for source #' . $srcId . ': ' . $e->getMessage(), 'error.log');
            }
        }

        if ($schemaMap === []) {
            return null;
        }

        $schemaText = "";
        foreach ($schemaMap as $db) {
            $schemaText .= "Database ID: {$db['source_id']} ({$db['database_label']})\n";
            foreach ($db['tables'] as $tName => $tCols) {
                $schemaText .= "  - Table `{$tName}`: {$tCols}\n";
            }
        }

        $sqlPlan = self::askAiForSql($tid, $question, $schemaText, $history, $settings);
        if ($sqlPlan === null || empty($sqlPlan['use_db']) || empty($sqlPlan['sql']) || empty($sqlPlan['source_id'])) {
            return null;
        }

        $targetId = (int) $sqlPlan['source_id'];
        $sql = trim((string) $sqlPlan['sql']);

        if (!isset($connections[$targetId]) || !self::isSafeSelectQuery($sql)) {
            return null;
        }

        if (!preg_match('/\bLIMIT\b/i', $sql)) {
            $sql = rtrim($sql, '; ') . ' LIMIT 10';
        }

        $start = microtime(true);
        try {
            $stmt = $connections[$targetId]['pdo']->query($sql);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $duration = (int) round((microtime(true) - $start) * 1000);

            try {
                \Db::exec(
                    'INSERT INTO `data_query_log` (`tenant_id`, `data_source_id`, `session_id`, `status`, `row_count`, `duration_ms`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, NOW())',
                    [$tid, $targetId, $sid, 'ok', count($rows), $duration]
                );
            } catch (\Throwable $logErr) {
            }
        } catch (\Throwable $e) {
            \Util::log('AutoDB SQL execution error: ' . $e->getMessage() . ' | SQL: ' . $sql, 'error.log');
            return null;
        }

        if ($rows === []) {
            return [
                'reply' => 'I checked the database, and there are currently no matching records found for your request.',
                'source' => 'data',
                'suggestions' => [],
            ];
        }

        foreach ($rows as &$r) {
            foreach ($r as $k => $v) {
                if (stripos((string) $k, 'password') !== false || stripos((string) $k, 'token') !== false) {
                    unset($r[$k]);
                }
            }
        }
        unset($r);

        return self::formatDatabaseResultWithAi($tid, $question, $rows, $settings);
    }


    private static function isSafeSelectQuery(string $sql): bool
    {
        $clean = trim($sql);
        if (!preg_match('/^SELECT\s+/i', $clean)) {
            return false;
        }
        if (str_contains($clean, ';')) {
            return false;
        }
        $forbidden = '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE|GRANT|REVOKE|INTO\s+OUTFILE|LOAD_FILE|SLEEP|BENCHMARK)\b/i';
        return !preg_match($forbidden, $clean);
    }
    private static function askAiForSql(int $tid, string $question, string $schemaText, array $history, array $settings): ?array
    {
        $conv = "";
        foreach ($history as $h) {
            $role = (int) $h['sender'] === 1 ? 'User' : 'Assistant';
            $conv .= "{$role}: {$h['message']}\n";
        }

        $prompt = "You are a database query planner. Given the user's question and the available MySQL database schemas, decide if the question can be answered from these databases.\n"
            . "RULES:\n"
            . "1. If the question is a general greeting (like 'hi', 'hello') or unrelated to the database tables, return {\"use_db\": false}.\n"
            . "2. If the question asks about data stored in the tables, generate a single safe MySQL SELECT query (never SELECT * on sensitive columns, always include LIMIT 10).\n"
            . "3. Use LIKE '%term%' for text/name searches so partial matches work.\n"
            . "4. Respond ONLY with valid JSON: {\"use_db\": true, \"source_id\": 1, \"sql\": \"SELECT ...\"}\n\n"
            . "--- DATABASE SCHEMAS ---\n{$schemaText}\n--- END SCHEMAS ---\n\n"
            . "Conversation History:\n{$conv}\nUser Question: {$question}";

        $raw = self::callAiRaw($tid, $prompt, $settings);
        if ($raw === null) {
            return null;
        }

        if (preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
            return is_array($parsed) ? $parsed : null;
        }
        return null;
    }

    private static function formatDatabaseResultWithAi(int $tid, string $question, array $rows, array $settings): array
    {
        $siteName = $settings['site_name'] ?? 'our business';
        $jsonRows = json_encode($rows, JSON_UNESCAPED_UNICODE);

        $prompt = "You are a helpful assistant for {$siteName}. Answer the user's question clearly and politely using ONLY the database records provided below.\n"
            . "Respond ONLY in valid JSON with this exact format: {\"reply\": \"your clear formatted answer\", \"suggestions\": [\"short follow-up 1\", \"short follow-up 2\"]}\n\n"
            . "User Question: {$question}\n"
            . "Database Records:\n{$jsonRows}";

        $raw = self::callAiRaw($tid, $prompt, $settings);
        if ($raw !== null && preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
            if (is_array($parsed) && !empty($parsed['reply'])) {
                $chips = [];
                if (($settings['enable_faq_suggestions'] ?? '1') === '1' && !empty($parsed['suggestions']) && is_array($parsed['suggestions'])) {
                    foreach (array_slice($parsed['suggestions'], 0, 3) as $s) {
                        $s = trim((string) $s);
                        if ($s !== '') {
                            $chips[] = ['id' => 0, 'text' => mb_substr($s, 0, 60)];
                        }
                    }
                }
                return [
                    'reply' => (string) $parsed['reply'],
                    'source' => 'data',
                    'suggestions' => $chips,
                ];
            }
        }

        $lines = [];
        foreach ($rows as $row) {
            $parts = [];
            foreach ($row as $k => $v) {
                $parts[] = ucfirst(str_replace('_', ' ', (string) $k)) . ': ' . (string) $v;
            }
            $lines[] = '• ' . implode(' | ', $parts);
        }

        return [
            'reply' => implode("\n", $lines),
            'source' => 'data',
            'suggestions' => [],
        ];
    }

    private static function callAiRaw(int $tid, string $prompt, array $settings): ?string
    {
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
                        'temperature' => 0.1,
                    ]);

                if ($res->successful()) {
                    return (string) $res->json('choices.0.message.content', '');
                }
            } elseif (($provider === 'gemini' || ($provider === 'auto' && $geminiKey !== '')) && $geminiKey !== '') {
                $primaryModel = $settings['ai_gemini_model'] ?: 'gemini-3.5-flash-lite';
                $modelsToTry = array_values(array_unique([$primaryModel, 'gemini-2.5-flash-lite', 'gemini-flash-latest']));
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
                            'generationConfig' => ['temperature' => 0.1]
                        ]);

                    if ($res->successful()) {
                        return (string) $res->json('candidates.0.content.parts.0.text', '');
                    }
                    if ($res->status() !== 503 && $res->status() !== 429) {
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            \Util::log('AutoDatabaseAiService AI call failed: ' . $e->getMessage(), 'error.log');
        }

        return null;
    }
}
