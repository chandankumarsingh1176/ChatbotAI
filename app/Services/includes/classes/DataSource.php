<?php
declare(strict_types=1);

/**
 * Real-time answers from a business's own systems.
 *
 *  data_sources : a connection (read-only MySQL/MariaDB user, or a REST API). Credentials are AES-256-GCM encrypted.
 *  data_intents : an admin-written, whitelisted, parameterised query + an answer template + trigger phrases.
 *
 * Visitors and the AI never write SQL. The only visitor-controlled value is ONE parameter (for example an order
 * number) that is validated by a regular expression and always sent as a bound parameter / URL-encoded segment.
 */
final class DataSource
{
    public const TYPE_MYSQL = 'mysql';
    public const TYPE_REST = 'rest';

    /** Placeholders a query may use besides the intent's own parameter: they are filled from the visitor's lead data. */
    public const LEAD_PLACEHOLDERS = ['name', 'email', 'phone', 'course'];

    private const MAX_RESPONSE_BYTES = 262144;
    private const CELL_MAX = 300;

    // ------------------------------------------------------------------ sources

    /** @return array<string,mixed>|null */
    public static function findSource(int $tenantId, int $id): ?array
    {
        return Db::one('SELECT * FROM `data_sources` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$id, $tenantId]);
    }

    /** @param array<string,mixed> $source @return array<string,mixed> */
    public static function config(array $source): array
    {
        $json = Crypto::decrypt((string) $source['config_enc']);
        return Util::jsonDecode($json) ?? [];
    }

    /** @param array<string,mixed> $config */
    public static function encryptConfig(array $config): string
    {
        return Crypto::encrypt((string) json_encode($config, JSON_UNESCAPED_UNICODE));
    }

    /** @param array<string,mixed> $source @return array{ok:bool,message:string} */
    public static function testSource(array $source): array
    {
        $config = self::config($source);
        try {
            if ($source['type'] === self::TYPE_MYSQL) {
                $pdo = self::connect($config);
                $pdo->query('SELECT 1')->fetchColumn();
                return ['ok' => true, 'message' => 'Connected to the database successfully.'];
            }
            $response = self::httpGet(self::restBase($config), $config);
            return ['ok' => $response['status'] > 0 && $response['status'] < 500, 'message' => 'HTTP ' . $response['status'] . ' from ' . parse_url(self::restBase($config), PHP_URL_HOST)];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => Util::truncate($e->getMessage(), 200)];
        }
    }

    // ------------------------------------------------------------------ intents

    /**
     * Validates an intent before it is saved. Returns a list of problems (empty = OK).
     * @param array<string,mixed> $source
     * @return array<int,string>
     */
    public static function validateIntent(array $source, string $query, ?string $paramName, ?string $paramPattern): array
    {
        $problems = [];
        if ($paramName !== null && $paramName !== '' && !preg_match('/^[a-z][a-z0-9_]{0,38}$/', $paramName)) {
            $problems[] = 'Parameter name must be lowercase letters, digits and underscores (e.g. order_no).';
        }
        if ($paramPattern !== null && $paramPattern !== '') {
            if (@preg_match(self::regex($paramPattern), '') === false) {
                $problems[] = 'The parameter pattern is not a valid regular expression.';
            } elseif (!str_contains($paramPattern, '(')) {
                $problems[] = 'The parameter pattern needs one capture group, e.g. (ORD-?[0-9]{4,10}).';
            }
        }
        $allowed = array_merge(self::LEAD_PLACEHOLDERS, $paramName ? [$paramName] : []);
        foreach (self::placeholders($query, (string) $source['type']) as $name) {
            if (!in_array($name, $allowed, true)) {
                $problems[] = "Placeholder \"$name\" is not available. Use the parameter name or one of: " . implode(', ', self::LEAD_PLACEHOLDERS) . '.';
            }
        }
        if ($source['type'] === self::TYPE_MYSQL) {
            $problem = self::queryProblem($query);
            if ($problem !== null) {
                $problems[] = $problem;
            }
        }
        return $problems;
    }

    public static function queryProblem(string $sql): ?string
    {
        $sql = trim($sql);
        $sql = rtrim($sql, "; \t\r\n");
        if (!preg_match('/^select\s/i', $sql)) {
            return 'Only a single SELECT statement is allowed.';
        }
        if (str_contains($sql, ';')) {
            return 'Only one statement is allowed (remove the ";").';
        }
        if (preg_match('/(--|\/\*|#)/', $sql)) {
            return 'SQL comments are not allowed.';
        }
        if (preg_match('/\b(into\s+(outfile|dumpfile|@)|load_file|sleep\s*\(|benchmark\s*\(|for\s+update|lock\s+in\s+share)\b/i', $sql)) {
            return 'This query uses a keyword that is not allowed (INTO OUTFILE, LOAD_FILE, SLEEP, BENCHMARK, FOR UPDATE).';
        }
        return null;
    }

    /** @return array<int,string> placeholder names used by a query / path template */
    public static function placeholders(string $template, string $type): array
    {
        $pattern = $type === self::TYPE_MYSQL ? '/(?<![:\w]):([a-z_][a-z0-9_]*)/i' : '/\{([a-z_][a-z0-9_]*)\}/i';
        preg_match_all($pattern, $template, $m);
        return array_values(array_unique(array_map('strtolower', $m[1])));
    }

    /**
     * Finds the best intent for a visitor message by trigger phrase (whole-word match, longest phrase wins).
     * @return array<string,mixed>|null
     */
    public static function match(int $tenantId, string $text): ?array
    {
        $norm = ' ' . Util::normalize($text) . ' ';
        $best = null;
        $bestScore = 0;
        foreach (self::activeIntents($tenantId) as $intent) {
            foreach (self::triggers((string) $intent['trigger_phrases']) as $trigger) {
                if ($trigger !== '' && str_contains($norm, ' ' . $trigger . ' ')) {
                    $score = substr_count($trigger, ' ') * 100 + strlen($trigger);
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $best = $intent;
                    }
                }
            }
        }
        return $best;
    }

    /** @return array<int,array<string,mixed>> */
    public static function activeIntents(int $tenantId): array
    {
        return Db::all(
            'SELECT i.*, s.`type` AS `source_type`
             FROM `data_intents` i JOIN `data_sources` s ON s.`id` = i.`data_source_id`
             WHERE i.`tenant_id` = ? AND i.`is_active` = 1 AND i.`deleted_at` IS NULL
               AND s.`tenant_id` = i.`tenant_id` AND s.`is_active` = 1 AND s.`deleted_at` IS NULL
             ORDER BY i.`sort_order`, i.`id`',
            [$tenantId]
        );
    }

    /** @return array<int,string> */
    private static function triggers(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,]+/', $raw) ?: [] as $phrase) {
            $norm = Util::normalize($phrase);
            if ($norm !== '') {
                $out[] = $norm;
            }
        }
        return $out;
    }

    /** Pulls the parameter value out of a visitor message, or null when the message does not contain one. */
    public static function extractParam(array $intent, string $text): ?string
    {
        $pattern = (string) ($intent['param_pattern'] ?? '');
        if ($pattern === '') {
            $value = trim($text);
            return $value === '' ? null : mb_substr($value, 0, 100);
        }
        if (@preg_match(self::regex($pattern), $text, $m) === 1 && isset($m[1]) && $m[1] !== '') {
            return mb_substr($m[1], 0, 100);
        }
        return null;
    }

    private static function regex(string $pattern): string
    {
        return '~' . str_replace('~', '\~', $pattern) . '~iu';
    }

    // ------------------------------------------------------------------ execution

    /**
     * Runs an intent and returns the finished answer text.
     * @param array<string,mixed> $intent row from activeIntents()/data_intents (needs source_type or a lookup)
     * @param array<string,mixed> $ctx    visitor context (name, email, phone, course, ...)
     * @return array{status:string,reply:string,rows:int}  status: ok | empty | need_lead | error
     */
    public static function answer(array $intent, ?string $param, array $ctx, ?int $sessionId): array
    {
        $tenantId = (int) $intent['tenant_id'];
        $started = microtime(true);
        $source = self::findSource($tenantId, (int) $intent['data_source_id']);
        if ($source === null || (int) $source['is_active'] !== 1) {
            return ['status' => 'error', 'reply' => '', 'rows' => 0];
        }
        $type = (string) $source['type'];

        $values = [];
        foreach (self::LEAD_PLACEHOLDERS as $name) {
            $values[$name] = trim((string) ($ctx[$name] ?? ''));
        }
        $paramName = (string) ($intent['param_name'] ?? '');
        if ($paramName !== '') {
            $values[$paramName] = (string) $param;
        }

        $needed = self::placeholders((string) $intent['query_template'], $type);
        $missingLead = (int) $intent['require_lead'] === 1 && $values['email'] === '' && $values['phone'] === '';
        foreach ($needed as $name) {
            if (($values[$name] ?? '') === '' && $name !== $paramName) {
                $missingLead = true;
            }
        }
        if ($missingLead) {
            return ['status' => 'need_lead', 'reply' => '', 'rows' => 0];
        }

        $rows = null;
        $cacheKey = null;
        $ttl = (int) $intent['cache_ttl'];
        if ($ttl > 0) {
            $cacheKey = sha1($tenantId . '|' . $intent['id'] . '|' . json_encode(array_intersect_key($values, array_flip($needed))));
            $rows = self::cacheGet($cacheKey, $ttl);
        }

        $error = null;
        if ($rows === null) {
            try {
                $max = max(1, min(20, (int) $intent['max_rows']));
                $rows = $type === self::TYPE_MYSQL
                    ? self::queryMysql(self::config($source), (string) $intent['query_template'], $values, $max)
                    : self::queryRest(self::config($source), (string) $intent['query_template'], $values, (string) ($intent['result_path'] ?? ''), $max);
                if ($cacheKey !== null) {
                    self::cachePut($cacheKey, $rows);
                }
            } catch (Throwable $e) {
                $error = Util::truncate($e->getMessage(), 250);
            }
        }

        $ms = (int) round((microtime(true) - $started) * 1000);
        if ($error !== null || $rows === null) {
            self::logQuery($tenantId, (int) $intent['id'], $sessionId, 'error', 0, $ms, $error);
            return ['status' => 'error', 'reply' => '', 'rows' => 0];
        }

        self::logQuery($tenantId, (int) $intent['id'], $sessionId, $rows === [] ? 'empty' : 'ok', count($rows), $ms, null);
        if ($rows === []) {
            $empty = trim((string) ($intent['empty_response'] ?? ''));
            return ['status' => 'empty', 'reply' => $empty !== '' ? $empty : "I couldn't find any matching record.", 'rows' => 0];
        }
        return ['status' => 'ok', 'reply' => self::render($intent, $rows, $ctx), 'rows' => count($rows)];
    }

    /**
     * @param array<string,mixed> $config
     * @param array<string,string> $values
     * @return array<int,array<string,mixed>>
     */
    private static function queryMysql(array $config, string $query, array $values, int $maxRows): array
    {
        $problem = self::queryProblem($query);
        if ($problem !== null) {
            throw new RuntimeException($problem);
        }
        $query = rtrim(trim($query), "; \t\r\n");

        // Named placeholders -> positional (a name may appear more than once).
        $binds = [];
        $sql = (string) preg_replace_callback('/(?<![:\w]):([a-z_][a-z0-9_]*)/i', static function (array $m) use ($values, &$binds): string {
            $binds[] = $values[strtolower($m[1])] ?? '';
            return '?';
        }, $query);

        $pdo = self::connect($config);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($binds);
        $rows = [];
        while (count($rows) < $maxRows && ($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $rows[] = $row;
        }
        $stmt->closeCursor();
        return $rows;
    }

    /** @param array<string,mixed> $config */
    private static function connect(array $config): PDO
    {
        $host = (string) ($config['host'] ?? '');
        $db = (string) ($config['database'] ?? '');
        if ($host === '' || $db === '') {
            throw new RuntimeException('Data source is missing host or database name.');
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, (int) ($config['port'] ?? 3306), $db);
        $pdo = new PDO($dsn, (string) ($config['user'] ?? ''), (string) ($config['password'] ?? ''), [
            PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT                  => 3,
            PDO::ATTR_EMULATE_PREPARES         => false,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
        ]);
        // Defence in depth: the account you connect with should be SELECT-only anyway.
        foreach (['SET SESSION TRANSACTION READ ONLY', 'SET SESSION max_statement_time = 3'] as $statement) {
            try {
                $pdo->exec($statement);
            } catch (Throwable) {
                // not supported on this server version - ignore
            }
        }
        return $pdo;
    }

    /**
     * @param array<string,mixed> $config
     * @param array<string,string> $values
     * @return array<int,array<string,mixed>>
     */
    private static function queryRest(array $config, string $pathTemplate, array $values, string $resultPath, int $maxRows): array
    {
        $path = (string) preg_replace_callback('/\{([a-z_][a-z0-9_]*)\}/i', static fn (array $m): string => rawurlencode($values[strtolower($m[1])] ?? ''), $pathTemplate);
        $url = rtrim(self::restBase($config), '/') . '/' . ltrim($path, '/');
        $response = self::httpGet($url, $config);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new RuntimeException('API answered HTTP ' . $response['status']);
        }
        $data = json_decode($response['body'], true);
        if (!is_array($data)) {
            throw new RuntimeException('API did not return JSON.');
        }
        if ($resultPath !== '') {
            foreach (explode('.', $resultPath) as $part) {
                if (!is_array($data) || !array_key_exists($part, $data)) {
                    return [];
                }
                $data = $data[$part];
            }
        }
        if ($data === [] || $data === null) {
            return [];
        }
        $list = array_is_list($data) ? $data : [$data];
        $rows = [];
        foreach (array_slice($list, 0, $maxRows) as $item) {
            $rows[] = is_array($item) ? self::flatten($item) : ['value' => $item];
        }
        return $rows;
    }

    /** @param array<string,mixed> $config */
    private static function restBase(array $config): string
    {
        $base = trim((string) ($config['base_url'] ?? ''));
        if (!preg_match('~^https?://~i', $base)) {
            throw new RuntimeException('API base URL must start with https://');
        }
        return $base;
    }

    /**
     * GET with SSRF protection: https only (http only when explicitly allowed), the hostname is resolved once and the
     * request is pinned to that address, private/reserved ranges are refused unless allow_private is set for the source.
     * @param array<string,mixed> $config
     * @return array{status:int,body:string}
     */
    private static function httpGet(string $url, array $config): array
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        $allowPrivate = !empty($config['allow_private']);
        if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Invalid API URL.');
        }
        if ($scheme === 'http' && !$allowPrivate) {
            throw new RuntimeException('Plain http:// APIs are only allowed when "allow internal addresses" is enabled for this source.');
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if ($ips === []) {
            throw new RuntimeException('Could not resolve ' . $host);
        }
        $ip = $ips[0];
        if (!$allowPrivate && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('Requests to private or reserved addresses are blocked.');
        }

        $headers = ['Accept: application/json'];
        foreach (preg_split('/\R/', (string) ($config['headers'] ?? '')) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && preg_match('/^[A-Za-z0-9-]+:\s*[^\r\n]*$/', $line)) {
                $headers[] = $line;
            }
        }

        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER      => $headers,
            CURLOPT_RESOLVE         => [$host . ':' . $port . ':' . $ip],
            CURLOPT_FOLLOWLOCATION  => false,
            CURLOPT_CONNECTTIMEOUT  => 3,
            CURLOPT_TIMEOUT         => 6,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION   => static function ($handle, string $chunk) use (&$body): int {
                $body .= $chunk;
                return strlen($body) > self::MAX_RESPONSE_BYTES ? 0 : strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($status === 0) {
            throw new RuntimeException('API request failed: ' . ($error !== '' ? $error : 'no response'));
        }
        return ['status' => $status, 'body' => $body];
    }

    // ------------------------------------------------------------------ rendering

    /**
     * @param array<string,mixed> $intent
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,mixed> $ctx
     */
    public static function render(array $intent, array $rows, array $ctx): string
    {
        $mask = array_filter(array_map([Template::class, 'key'], explode(',', (string) ($intent['mask_columns'] ?? ''))));
        $lines = [];
        foreach ($rows as $row) {
            $vars = $ctx;
            foreach (self::flatten($row) as $key => $value) {
                $normKey = Template::key((string) $key);
                $text = self::cell($value);
                $vars[$normKey] = in_array($normKey, $mask, true) ? self::maskValue($text) : $text;
            }
            $lines[] = Template::render((string) $intent['response_template'], $vars);
        }
        $header = trim((string) ($intent['response_header'] ?? ''));
        $out = implode("\n", $lines);
        if ($header !== '') {
            $out = Template::render($header, $ctx + ['count' => (string) count($rows)]) . "\n" . $out;
        }
        return mb_substr(trim($out), 0, 1500);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function flatten(array $row, string $prefix = ''): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($value) && $value !== [] && !array_is_list($value)) {
                $out += self::flatten($value, $name);
            } else {
                $out[$name] = $value;
            }
        }
        return $out;
    }

    private static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        $text = is_array($value) ? (string) json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value;
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
        return mb_substr($text, 0, self::CELL_MAX);
    }

    private static function maskValue(string $text): string
    {
        $len = mb_strlen($text);
        return $len <= 2 ? str_repeat('*', $len) : str_repeat('*', $len - 2) . mb_substr($text, -2);
    }

    // ------------------------------------------------------------------ cache + audit log

    /** @return array<int,array<string,mixed>>|null */
    private static function cacheGet(string $key, int $ttl): ?array
    {
        $file = CACHE_DIR . 'di_' . $key . '.json';
        if (is_file($file) && time() - (int) filemtime($file) < $ttl) {
            return Util::jsonDecode((string) file_get_contents($file));
        }
        return null;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private static function cachePut(string $key, array $rows): void
    {
        @file_put_contents(CACHE_DIR . 'di_' . $key . '.json', json_encode($rows, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private static function logQuery(int $tenantId, int $intentId, ?int $sessionId, string $status, int $rows, int $ms, ?string $error): void
    {
        try {
            Db::exec(
                'INSERT INTO `data_query_log` (`tenant_id`, `intent_id`, `session_id`, `status`, `row_count`, `duration_ms`, `error`) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$tenantId, $intentId, $sessionId, $status, $rows, $ms, $error]
            );
        } catch (Throwable $e) {
            Util::log('data_query_log failed: ' . $e->getMessage());
        }
    }
}
