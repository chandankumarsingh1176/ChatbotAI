<?php
declare(strict_types=1);

/**
 * The conversation pipeline for ONE business (tenant).
 *
 *   button click   -> the exact FAQ node that was clicked (by id), so identical button texts in different branches can
 *                     never be confused
 *   typed text     -> pending live-data question -> buttons on screen -> exact FAQ -> live-data intent
 *                     -> keywords -> fuzzy FAQ -> AI -> fallback message
 *   lead form      -> stored on the session and the visitor record, then the welcome node is shown
 *
 * Conversation state lives in chat_sessions.context (JSON), not in PHP sessions, so the widget works when it is
 * embedded on another domain (third-party cookies are not needed).
 */
final class ChatEngine
{
    public const SENDER_VISITOR = 1;
    public const SENDER_BOT = 2;

    public const STATUS_CLOSED = 0;
    public const STATUS_ACTIVE = 1;
    public const STATUS_HANDOVER = 2;

    private const KIND_FAQ = 1;
    private const KIND_FLOW = 2;
    private const KIND_SYSTEM = 3;

    private const MAX_ROUTE_HOPS = 3;
    private const CORE_LEAD_KEYS = ['name', 'email', 'phone', 'course'];

    private int $tid;
    /** @var array<string,string> */
    private array $s;
    /** @var array<int,array<string,mixed>>|null */
    private ?array $candidates = null;
    /** @var array<string,mixed>|null */
    private ?array $leadCfg = null;

    /** @param array<string,mixed> $tenant */
    public function __construct(private array $tenant)
    {
        $this->tid = (int) $tenant['id'];
        $this->s = Settings::all($this->tid);
    }

    // =================================================================== public API

    /**
     * Everything the widget needs when it opens.
     * @return array<string,mixed>
     */
    public function init(?string $uid): array
    {
        $session = $uid !== null ? $this->loadSession($uid) : null;
        $ctx = $session['ctx'] ?? [];
        $lead = $this->leadConfig();
        $leadRequired = $lead['enabled'] && empty($ctx['_lead_done']);

        $start = $this->welcome($ctx);
        $title = $this->s['widget_title'] !== '' ? $this->s['widget_title'] : (string) $this->tenant['name'];

        return [
            'success'       => true,
            'config'        => [
                'title'       => $title,
                'brand_color' => $this->s['brand_color'],
                'lead_form'   => $lead['enabled'] ? $lead : null,
            ],
            'session'       => $session !== null ? $session['session_uid'] : null,
            'lead_required' => $leadRequired,
            'reply'         => $start['reply'],
            'suggestions'   => $start['suggestions'],
        ];
    }

    /**
     * Handles one visitor turn.
     * @param array<string,mixed> $in keys: session, message, suggestion_id, lead
     * @return array<string,mixed>
     */
    public function handle(array $in): array
    {
        $uid = isset($in['session']) && is_string($in['session']) ? $in['session'] : null;
        $session = $uid !== null ? $this->loadSession($uid) : null;

        $message = trim((string) ($in['message'] ?? ''));
        $suggestionId = (int) ($in['suggestion_id'] ?? 0);
        $lead = is_array($in['lead'] ?? null) ? $in['lead'] : null;
        $maxLen = max(50, (int) $this->s['max_message_length']);

        // Validate before a session (and visitor row) is created, so junk requests leave no trace.
        if ($lead === null && $suggestionId <= 0) {
            if ($message === '' || preg_match('/^[\s\p{P}]+$/u', $message)) {
                return $this->fail($session, 'error_input', 'Please type a question or choose one of the options.');
            }
            if (mb_strlen($message) > $maxLen) {
                return $this->fail($session, 'error_input', "Please keep your message under $maxLen characters.");
            }
        }
        $session ??= $this->createSession();
        if ($this->rateLimited($session)) {
            return $this->fail($session, 'error_timeout', 'You are sending messages too fast. Please wait a moment.');
        }
        $ctx = $session['ctx'];
        $ctxBefore = json_encode($ctx);

        $logText = $message;
        $clicked = null;
        $result = null;

        if ($lead !== null) {
            [$values, $errors] = $this->validateLead($lead);
            if ($errors !== []) {
                return ['success' => false, 'error' => 'lead_invalid', 'errors' => $errors, 'reply' => 'Please check the highlighted fields.', 'suggestions' => [], 'session' => $session['session_uid']];
            }
            $ctx = array_merge($ctx, $values);
            $ctx['_lead_done'] = 1;
            $logText = '[lead form submitted]';
            $result = $this->welcome($ctx);
        } elseif ($suggestionId > 0) {
            $node = $this->nodeById($suggestionId);
            if ($node !== null && (int) $node['kind'] !== self::KIND_SYSTEM) {
                $clicked = $node;
                $logText = (string) $node['user_question'];
                $result = $this->renderNode($node, $ctx, true);
            } elseif ($message === '') {
                return $this->fail($session, 'error_input', 'That option is no longer available.');
            }
        }
        if ($result === null) {
            $result = $this->resolveText($message, $ctx, $session);
        }

        $ctx['_offer'] = array_map(static fn (array $s): int => (int) $s['id'], $result['suggestions']);
        $status = (int) $session['status'];
        if (!empty($result['handover'])) {
            $status = self::STATUS_HANDOVER;
        } elseif ($status === self::STATUS_CLOSED) {
            $status = self::STATUS_ACTIVE; // a visitor who writes again re-opens a closed conversation
        }
        if (!empty($result['handover'])) {
            $ctx['handover'] = $logText;
        }

        $reply = mb_substr((string) $result['reply'], 0, 2000);
        $this->persist($session, $ctx, $status, json_encode($ctx) !== $ctxBefore);
        $this->logTurn($session, $logText, $reply, (string) $result['source'], $result['faq_id'] ?? null, $clicked);

        return [
            'success'       => true,
            'reply'         => $reply,
            'suggestions'   => $result['suggestions'],
            'source'        => $result['source'],
            'session'       => $session['session_uid'],
            'lead_required' => false,
        ];
    }

    // =================================================================== resolving typed text

    /**
     * @param array<string,mixed> $ctx
     * @param array<string,mixed> $session
     * @return array<string,mixed>
     */
    private function resolveText(string $text, array &$ctx, array $session): array
    {
        $norm = Util::normalize($text);

        // 0. The visitor was just asked for a value (e.g. an order number) by a live-data question.
        if (!empty($ctx['_pending_intent'])) {
            $pending = $this->intentById((int) $ctx['_pending_intent']);
            unset($ctx['_pending_intent']);
            if ($pending !== null) {
                $param = DataSource::extractParam($pending, $text);
                if ($param !== null) {
                    return $this->runIntent($pending, $param, $ctx, (int) $session['id']);
                }
            }
        }

        $candidates = $this->candidates();

        // 1. The visitor typed the label of a button that is currently on screen -> same as clicking it.
        foreach ((array) ($ctx['_offer'] ?? []) as $offeredId) {
            foreach ($candidates as $c) {
                if ((int) $c['id'] === (int) $offeredId && $c['_n'] === $norm) {
                    $node = $this->nodeById((int) $c['id']);
                    if ($node !== null) {
                        return $this->renderNode($node, $ctx, true);
                    }
                }
            }
        }

        // 2. Exact FAQ match (FAQ rows before flow buttons; lowest order first).
        $exact = array_values(array_filter($candidates, static fn (array $c): bool => $c['_n'] === $norm));
        if ($exact !== []) {
            usort($exact, static fn (array $a, array $b): int => [(int) $a['kind'], (int) $a['sort_order'], (int) $a['id']] <=> [(int) $b['kind'], (int) $b['sort_order'], (int) $b['id']]);
            $node = $this->nodeById((int) $exact[0]['id']);
            if ($node !== null) {
                return $this->renderNode($node, $ctx, false);
            }
        }

        // 3. Live data from the business's own systems.
        $intent = DataSource::match($this->tid, $text);
        if ($intent !== null) {
            $param = null;
            if ((string) ($intent['param_name'] ?? '') !== '') {
                $param = (string) ($intent['param_pattern'] ?? '') !== '' ? DataSource::extractParam($intent, $text) : null;
                if ($param === null) {
                    $ctx['_pending_intent'] = (int) $intent['id'];
                    $prompt = trim((string) ($intent['param_prompt'] ?? ''));
                    $prompt = $prompt !== '' ? $prompt : 'Please send your ' . str_replace('_', ' ', (string) $intent['param_name']) . '.';
                    return $this->plain($prompt, 'data', null);
                }
            }
            return $this->runIntent($intent, $param, $ctx, (int) $session['id']);
        }

        // 4. Keywords configured on a node (e.g. "confused, not sure, help").
        $padded = ' ' . $norm . ' ';
        foreach ($candidates as $c) {
            foreach ($this->keywordList((string) ($c['keywords'] ?? '')) as $keyword) {
                if (str_contains($padded, ' ' . $keyword . ' ')) {
                    $node = $this->nodeById((int) $c['id']);
                    if ($node !== null) {
                        return $this->renderNode($node, $ctx, false);
                    }
                }
            }
        }

        // 5. Fuzzy FAQ match.
        $scored = $this->score($norm, $candidates);
        $threshold = (float) $this->s['faq_match_threshold'];
        if ($scored !== [] && $scored[0]['score'] >= $threshold) {
            $node = $this->nodeById((int) $scored[0]['id']);
            if ($node !== null) {
                return $this->renderNode($node, $ctx, false);
            }
        }

        // 6. AI, grounded in the best FAQ entries and the recent conversation.
        if (Ai::available($this->tid)) {
            $answer = Ai::reply($this->tenant, $text, $this->history((int) $session['id']), $this->knowledge($scored));
            if ($answer !== null) {
                return $this->plain($answer, 'ai', null, true);
            }
        }

        // 7. Fallback message written by the business.
        return $this->systemReply('fallback', "Sorry, I don't have that information yet.", 'fallback');
    }

    /**
     * @param array<string,mixed> $intent
     * @param array<string,mixed> $ctx
     * @return array<string,mixed>
     */
    private function runIntent(array $intent, ?string $param, array $ctx, int $sessionId): array
    {
        $out = DataSource::answer($intent, $param, $ctx, $sessionId);
        return match ($out['status']) {
            'ok', 'empty' => $this->plain($out['reply'], 'data', null),
            'need_lead'   => $this->plain('I need your contact details before I can look that up. Please share them or contact our team directly.', 'data', null),
            default       => $this->systemReply('error_external', 'I could not reach our system right now. Please try again in a moment.', 'error'),
        };
    }

    // =================================================================== nodes

    /** @return array<string,mixed>|null */
    private function nodeById(int $id): ?array
    {
        return Db::one(
            'SELECT `id`, `user_question`, `bot_response`, `system_key`, `kind`, `parent_id`, `capture_var`, `route_rules`, `is_handover`
             FROM `faq` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL',
            [$id, $this->tid]
        );
    }

    /** @return array<string,mixed>|null */
    private function nodeByKey(string $key): ?array
    {
        return Db::one(
            'SELECT `id`, `user_question`, `bot_response`, `system_key`, `kind`, `parent_id`, `capture_var`, `route_rules`, `is_handover`
             FROM `faq` WHERE `tenant_id` = ? AND `system_key` = ? AND `deleted_at` IS NULL ORDER BY `id` LIMIT 1',
            [$this->tid, $key]
        );
    }

    /**
     * Turns a node into a reply: captures the clicked choice, follows routing rules, fills placeholders and attaches
     * the node's buttons.
     * @param array<string,mixed> $node
     * @param array<string,mixed> $ctx
     * @return array<string,mixed>
     */
    private function renderNode(array $node, array &$ctx, bool $captureChoice): array
    {
        if ($captureChoice && (string) ($node['capture_var'] ?? '') !== '') {
            $ctx[Template::key((string) $node['capture_var'])] = (string) $node['user_question'];
        }

        $target = $node;
        for ($hop = 0; $hop < self::MAX_ROUTE_HOPS; $hop++) {
            $next = $this->route($target, $ctx);
            if ($next === null || (int) $next['id'] === (int) $target['id']) {
                break;
            }
            $target = $next;
        }

        $suggestions = $this->children((int) $target['id']);
        if ($suggestions === [] && $this->s['menu_on_leaf'] === '1') {
            $suggestions = $this->menu();
        }
        return [
            'reply'       => Template::render((string) $target['bot_response'], $this->vars($ctx)),
            'faq_id'      => (int) $target['id'],
            'source'      => (int) $target['kind'] === self::KIND_FAQ ? 'faq' : 'flow',
            'suggestions' => $suggestions,
            'handover'    => (int) ($target['is_handover'] ?? 0) === 1 || (int) ($node['is_handover'] ?? 0) === 1,
        ];
    }

    /**
     * First matching routing rule of a node, e.g. [{"if":{"course":"Full Stack Development"},"goto_key":"tech_fullstack"}].
     * @param array<string,mixed> $node
     * @param array<string,mixed> $ctx
     * @return array<string,mixed>|null
     */
    private function route(array $node, array $ctx): ?array
    {
        $rules = Util::jsonDecode((string) ($node['route_rules'] ?? ''));
        if ($rules === null) {
            return null;
        }
        foreach ($rules as $rule) {
            if (!is_array($rule) || !isset($rule['if']) || !is_array($rule['if'])) {
                continue;
            }
            $match = $rule['if'] !== [];
            foreach ($rule['if'] as $var => $expected) {
                $actual = trim((string) ($ctx[Template::key((string) $var)] ?? ''));
                if (strcasecmp($actual, trim((string) $expected)) !== 0) {
                    $match = false;
                    break;
                }
            }
            if (!$match) {
                continue;
            }
            if (!empty($rule['goto_key'])) {
                return $this->nodeByKey((string) $rule['goto_key']);
            }
            if (!empty($rule['goto_id'])) {
                return $this->nodeById((int) $rule['goto_id']);
            }
        }
        return null;
    }

    /** @return array<int,array{id:int,text:string}> */
    private function children(int $parentId): array
    {
        if ($this->s['enable_faq_suggestions'] !== '1') {
            return [];
        }
        return $this->suggestionRows(
            'SELECT `id`, `user_question` AS `text` FROM `faq`
             WHERE `tenant_id` = ? AND `parent_id` = ? AND `is_suggestion` = 1 AND `deleted_at` IS NULL ORDER BY `sort_order`, `id`',
            [$this->tid, $parentId]
        );
    }

    /** Main menu: the welcome node's buttons, or the top-level buttons when no welcome node exists. @return array<int,array{id:int,text:string}> */
    private function menu(): array
    {
        if ($this->s['enable_faq_suggestions'] !== '1') {
            return [];
        }
        $welcome = Db::val('SELECT `id` FROM `faq` WHERE `tenant_id` = ? AND `is_welcome` = 1 AND `deleted_at` IS NULL ORDER BY `id` LIMIT 1', [$this->tid]);
        if ($welcome !== null) {
            return $this->children((int) $welcome);
        }
        return $this->suggestionRows(
            'SELECT `id`, `user_question` AS `text` FROM `faq`
             WHERE `tenant_id` = ? AND `parent_id` IS NULL AND `is_suggestion` = 1 AND `deleted_at` IS NULL ORDER BY `sort_order`, `id` LIMIT 8',
            [$this->tid]
        );
    }

    /** @param array<int,mixed> $params @return array<int,array{id:int,text:string}> */
    private function suggestionRows(string $sql, array $params): array
    {
        return array_map(
            static fn (array $r): array => ['id' => (int) $r['id'], 'text' => (string) $r['text']],
            Db::all($sql, $params)
        );
    }

    /**
     * Welcome message (after the lead form, or at the start when there is no form).
     * @param array<string,mixed> $ctx
     * @return array<string,mixed>
     */
    private function welcome(array $ctx): array
    {
        $row = Db::val('SELECT `id` FROM `faq` WHERE `tenant_id` = ? AND `is_welcome` = 1 AND `deleted_at` IS NULL ORDER BY `id` LIMIT 1', [$this->tid]);
        $node = $row !== null ? $this->nodeById((int) $row) : null;
        if ($node !== null) {
            return $this->renderNode($node, $ctx, false);
        }
        return [
            'reply'       => Template::render($this->s['widget_greeting'], $this->vars($ctx)),
            'faq_id'      => null,
            'source'      => 'system',
            'suggestions' => $this->menu(),
            'handover'    => false,
        ];
    }

    /** @return array<string,mixed> */
    private function plain(string $reply, string $source, ?int $faqId, bool $withMenu = true): array
    {
        return ['reply' => $reply, 'faq_id' => $faqId, 'source' => $source, 'suggestions' => $withMenu ? $this->menu() : [], 'handover' => false];
    }

    /** @return array<string,mixed> */
    private function systemReply(string $key, string $default, string $source): array
    {
        $node = $this->nodeByKey($key);
        $text = $node !== null ? Template::render((string) $node['bot_response'], Template::builtins($this->tenant)) : $default;
        // Buttons defined under the system message win; otherwise the main menu is offered.
        $suggestions = $node !== null ? $this->children((int) $node['id']) : [];
        if ($suggestions === []) {
            $suggestions = $this->menu();
        }
        return ['reply' => $text, 'faq_id' => $node !== null ? (int) $node['id'] : null, 'source' => $source, 'suggestions' => $suggestions, 'handover' => false];
    }

    /**
     * Error payload that is shown as a normal bot bubble (HTTP 200) and is not written to the conversation log.
     * @param array<string,mixed>|null $session
     * @return array<string,mixed>
     */
    private function fail(?array $session, string $key, string $default): array
    {
        $r = $this->systemReply($key, $default, 'error');
        return ['success' => false, 'reply' => $r['reply'], 'suggestions' => $r['suggestions'], 'session' => $session['session_uid'] ?? null];
    }

    // =================================================================== matching helpers

    /** @return array<int,array<string,mixed>> matchable rows with their normalised question in "_n" */
    private function candidates(): array
    {
        if ($this->candidates === null) {
            $rows = Db::all(
                'SELECT `id`, `user_question`, `keywords`, `kind`, `parent_id`, `sort_order`, `is_suggestion`
                 FROM `faq` WHERE `tenant_id` = ? AND `kind` IN (?, ?) AND `deleted_at` IS NULL',
                [$this->tid, self::KIND_FAQ, self::KIND_FLOW]
            );
            foreach ($rows as &$row) {
                $row['_n'] = Util::normalize((string) $row['user_question']);
            }
            unset($row);
            $this->candidates = array_values(array_filter($rows, static fn (array $r): bool => $r['_n'] !== ''));
        }
        return $this->candidates;
    }

    /** @return array<int,string> */
    private function keywordList(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $word) {
            $word = Util::normalize($word);
            if ($word !== '') {
                $out[] = $word;
            }
        }
        return $out;
    }

    /**
     * @param array<int,array<string,mixed>> $candidates
     * @return array<int,array{id:int,score:float}> best first
     */
    private function score(string $norm, array $candidates): array
    {
        $padded = ' ' . $norm . ' ';
        $scored = [];
        foreach ($candidates as $c) {
            $q = (string) $c['_n'];
            similar_text($norm, $q, $pct);
            if (mb_strlen($norm) >= 4 && mb_strlen($q) >= 4) {
                if (str_contains(' ' . $q . ' ', $padded)) {
                    $pct = max($pct, 85.0);
                } elseif (str_contains($padded, ' ' . $q . ' ')) {
                    $pct = max($pct, 80.0);
                }
            }
            $scored[] = ['id' => (int) $c['id'], 'score' => (float) $pct, 'kind' => (int) $c['kind'], 'order' => (int) $c['sort_order']];
        }
        usort($scored, static fn (array $a, array $b): int => [$b['score'], $a['kind'], $a['order'], $a['id']] <=> [$a['score'], $b['kind'], $b['order'], $b['id']]);
        return array_map(static fn (array $r): array => ['id' => $r['id'], 'score' => $r['score']], $scored);
    }

    /** @param array<int,array{id:int,score:float}> $scored */
    private function knowledge(array $scored): string
    {
        $parts = [];
        foreach (array_slice($scored, 0, 5) as $hit) {
            if ($hit['score'] < 30) {
                continue;
            }
            $node = $this->nodeById($hit['id']);
            if ($node !== null) {
                $parts[] = 'Q: ' . $node['user_question'] . "\nA: " . Util::truncate(Template::render((string) $node['bot_response'], Template::builtins($this->tenant)), 400);
            }
        }
        return implode("\n\n", $parts);
    }

    /** @return array<int,array{role:string,text:string}> */
    private function history(int $sessionId): array
    {
        $rows = Db::all('SELECT `sender`, `message` FROM `chat_messages` WHERE `session_id` = ? AND `tenant_id` = ? ORDER BY `id` DESC LIMIT 8', [$sessionId, $this->tid]);
        $turns = [];
        foreach (array_reverse($rows) as $row) {
            $turns[] = ['role' => (int) $row['sender'] === self::SENDER_VISITOR ? 'user' : 'bot', 'text' => (string) $row['message']];
        }
        return $turns;
    }

    /** @param array<string,mixed> $intentRow @return array<string,mixed>|null */
    private function intentById(int $id): ?array
    {
        $row = Db::one(
            'SELECT i.* FROM `data_intents` i JOIN `data_sources` s ON s.`id` = i.`data_source_id`
             WHERE i.`id` = ? AND i.`tenant_id` = ? AND i.`is_active` = 1 AND i.`deleted_at` IS NULL AND s.`is_active` = 1 AND s.`deleted_at` IS NULL',
            [$id, $this->tid]
        );
        return $row;
    }

    /**
     * Variables available to {{placeholders}}: business built-ins + everything known about the visitor.
     * @param array<string,mixed> $ctx
     * @return array<string,mixed>
     */
    private function vars(array $ctx): array
    {
        $vars = Template::builtins($this->tenant);
        foreach ($ctx as $key => $value) {
            if (is_scalar($value) && !str_starts_with((string) $key, '_')) {
                $vars[(string) $key] = (string) $value;
            }
        }
        return $vars;
    }

    // =================================================================== lead form

    /** @return array<string,mixed> sanitised lead-form configuration; enabled=false when unset or invalid */
    private function leadConfig(): array
    {
        if ($this->leadCfg !== null) {
            return $this->leadCfg;
        }
        $off = ['enabled' => false, 'title' => '', 'submit_label' => 'Start Chat', 'fields' => []];
        $raw = Util::jsonDecode($this->s['lead_form']);
        if ($raw === null || empty($raw['enabled']) || !is_array($raw['fields'] ?? null)) {
            return $this->leadCfg = $off;
        }
        $fields = [];
        foreach ($raw['fields'] as $f) {
            if (!is_array($f) || !preg_match('/^[a-z][a-z0-9_]{0,29}$/', (string) ($f['key'] ?? ''))) {
                continue;
            }
            $type = in_array($f['type'] ?? 'text', ['text', 'email', 'tel', 'select'], true) ? (string) $f['type'] : 'text';
            $fields[] = [
                'key'         => (string) $f['key'],
                'label'       => mb_substr((string) ($f['label'] ?? $f['key']), 0, 80),
                'type'        => $type,
                'required'    => !empty($f['required']),
                'placeholder' => mb_substr((string) ($f['placeholder'] ?? ''), 0, 80),
                'pattern'     => mb_substr((string) ($f['pattern'] ?? ''), 0, 200),
                'error'       => mb_substr((string) ($f['error'] ?? ''), 0, 120),
                'options'     => $type === 'select' ? array_values(array_filter(array_map('strval', (array) ($f['options'] ?? [])), static fn (string $o): bool => $o !== '')) : [],
            ];
        }
        if ($fields === []) {
            return $this->leadCfg = $off;
        }
        return $this->leadCfg = [
            'enabled'      => true,
            'title'        => mb_substr((string) ($raw['title'] ?? ''), 0, 120),
            'submit_label' => mb_substr((string) ($raw['submit_label'] ?? 'Start Chat'), 0, 40),
            'fields'       => $fields,
        ];
    }

    /**
     * @param array<string,mixed> $input
     * @return array{0:array<string,string>,1:array<string,string>} [values, errors]
     */
    private function validateLead(array $input): array
    {
        $values = [];
        $errors = [];
        foreach ($this->leadConfig()['fields'] as $f) {
            $key = $f['key'];
            $raw = mb_substr(trim((string) ($input[$key] ?? '')), 0, 255);
            $message = $f['error'] !== '' ? $f['error'] : 'Please check this field.';
            if ($raw === '') {
                if ($f['required']) {
                    $errors[$key] = $message;
                }
                continue;
            }
            $ok = match ($f['type']) {
                'email'  => filter_var($raw, FILTER_VALIDATE_EMAIL) !== false,
                'tel'    => preg_match('/^[0-9+()\-\s]{6,20}$/', $raw) === 1,
                'select' => in_array($raw, $f['options'], true),
                default  => true,
            };
            if ($ok && $f['pattern'] !== '') {
                $ok = @preg_match('~' . str_replace('~', '\~', $f['pattern']) . '~u', $raw) === 1;
            }
            if ($ok) {
                $values[$key] = $raw;
            } else {
                $errors[$key] = $message;
            }
        }
        return [$values, $errors];
    }

    // =================================================================== sessions, visitors, logging

    /** @return array<string,mixed>|null */
    private function loadSession(string $uid): ?array
    {
        if (!preg_match('/^[A-Za-z0-9-]{8,36}$/', $uid)) {
            return null;
        }
        $row = Db::one('SELECT `id`, `session_uid`, `status`, `context` FROM `chat_sessions` WHERE `session_uid` = ? AND `tenant_id` = ?', [$uid, $this->tid]);
        if ($row === null) {
            return null;
        }
        $row['ctx'] = Util::jsonDecode((string) $row['context']) ?? [];
        return $row;
    }

    /** @return array<string,mixed> */
    private function createSession(): array
    {
        $uid = Util::uuid();
        $ip = Util::clientIp();
        $id = Db::insert(
            'INSERT INTO `chat_sessions` (`tenant_id`, `session_uid`, `user_ip`, `status`, `started_at`, `context`) VALUES (?, ?, ?, ?, NOW(), ?)',
            [$this->tid, $uid, $ip, self::STATUS_ACTIVE, '{}']
        );
        $geo = $this->s['geo_lookup'] === '1' ? $this->geoLookup($ip) : [];
        Db::insert(
            'INSERT INTO `chatbot_visitors` (`tenant_id`, `session_id`, `ip_address`, `ip_hash`, `user_agent`, `city`, `region`, `country`, `latitude`, `longitude`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$this->tid, $id, $ip, Crypto::hashIp($ip), Util::userAgent(), $geo['city'] ?? null, $geo['region'] ?? null, $geo['country'] ?? null, $geo['lat'] ?? null, $geo['lon'] ?? null]
        );
        return ['id' => $id, 'session_uid' => $uid, 'status' => self::STATUS_ACTIVE, 'context' => '{}', 'ctx' => []];
    }

    /** @param array<string,mixed> $session */
    private function rateLimited(array $session): bool
    {
        $last = Db::val('SELECT MAX(`timestamp`) FROM `chat_messages` WHERE `session_id` = ? AND `sender` = ?', [(int) $session['id'], self::SENDER_VISITOR]);
        if ($last !== null && time() - (int) strtotime((string) $last) < 1) {
            return true;
        }
        $perMinute = (int) Db::val(
            'SELECT COUNT(*) FROM `chat_messages` m JOIN `chat_sessions` s ON s.`id` = m.`session_id`
             WHERE m.`tenant_id` = ? AND s.`user_ip` = ? AND m.`sender` = ? AND m.`timestamp` > (NOW() - INTERVAL 1 MINUTE)',
            [$this->tid, Util::clientIp(), self::SENDER_VISITOR]
        );
        return $perMinute >= max(5, (int) $this->s['rate_limit_per_minute']);
    }

    /**
     * @param array<string,mixed> $session
     * @param array<string,mixed> $ctx
     */
    private function persist(array $session, array $ctx, int $status, bool $ctxChanged): void
    {
        Db::exec(
            'UPDATE `chat_sessions` SET `context` = ?, `status` = ? WHERE `id` = ? AND `tenant_id` = ?',
            [json_encode($ctx, JSON_UNESCAPED_UNICODE), $status, (int) $session['id'], $this->tid]
        );
        if ($ctxChanged) {
            $extra = [];
            foreach ($ctx as $key => $value) {
                if (is_scalar($value) && !str_starts_with((string) $key, '_') && !in_array($key, self::CORE_LEAD_KEYS, true)) {
                    $extra[(string) $key] = (string) $value;
                }
            }
            Db::exec(
                'UPDATE `chatbot_visitors` SET `full_name` = ?, `email` = ?, `mobile` = ?, `selected_course` = ?, `extra` = ? WHERE `session_id` = ? AND `tenant_id` = ?',
                [
                    $ctx['name'] ?? null, $ctx['email'] ?? null, $ctx['phone'] ?? null, $ctx['course'] ?? null,
                    $extra === [] ? null : json_encode($extra, JSON_UNESCAPED_UNICODE),
                    (int) $session['id'], $this->tid,
                ]
            );
        }
    }

    /**
     * @param array<string,mixed> $session
     * @param array<string,mixed>|null $clicked
     */
    private function logTurn(array $session, string $userText, string $reply, string $source, ?int $faqId, ?array $clicked): void
    {
        $sid = (int) $session['id'];
        $userMessageId = Db::insert(
            'INSERT INTO `chat_messages` (`tenant_id`, `session_id`, `sender`, `message`, `source`, `faq_id`) VALUES (?, ?, ?, ?, ?, ?)',
            [$this->tid, $sid, self::SENDER_VISITOR, $userText, null, $clicked !== null ? (int) $clicked['id'] : null]
        );
        Db::insert(
            'INSERT INTO `chat_messages` (`tenant_id`, `session_id`, `sender`, `message`, `source`, `faq_id`) VALUES (?, ?, ?, ?, ?, ?)',
            [$this->tid, $sid, self::SENDER_BOT, $reply, $source, $faqId]
        );
        if ($clicked !== null) {
            Db::exec(
                'INSERT INTO `chatbot_suggestion_logs` (`tenant_id`, `message_id`, `suggestion_text`, `selected`, `source_type`, `faq_id`) VALUES (?, ?, ?, 1, ?, ?)',
                [$this->tid, $userMessageId, mb_substr((string) $clicked['user_question'], 0, 255), 'click', (int) $clicked['id']]
            );
        }
    }

    /** @return array<string,mixed> */
    private function geoLookup(string $ip): array
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return [];
        }
        $url = str_replace('{ip}', rawurlencode($ip), (string) Env::get('GEO_ENDPOINT', 'http://ip-api.com/json/{ip}?fields=status,city,regionName,country,lat,lon'));
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_TIMEOUT => 2]);
        $body = curl_exec($ch);
        curl_close($ch);
        $data = is_string($body) ? Util::jsonDecode($body) : null;
        if ($data === null || ($data['status'] ?? 'success') !== 'success') {
            return [];
        }
        return ['city' => $data['city'] ?? null, 'region' => $data['regionName'] ?? ($data['region'] ?? null), 'country' => $data['country'] ?? null, 'lat' => $data['lat'] ?? null, 'lon' => $data['lon'] ?? null];
    }
}
