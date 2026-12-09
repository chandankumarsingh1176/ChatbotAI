<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class DataSourceController extends Controller
{
    private function findIntent(int $tid, int $id): ?array
    {
        return \Db::one('SELECT * FROM `data_intents` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$id, $tid]);
    }

    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 'admin';
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);

        $sources = \Db::all('SELECT * FROM `data_sources` WHERE `tenant_id` = ? AND `deleted_at` IS NULL ORDER BY `name`', [$tid]);
        $intents = \Db::all(
            'SELECT i.*, s.`name` AS `source_name`, s.`type` AS `source_type` FROM `data_intents` i JOIN `data_sources` s ON s.`id` = i.`data_source_id`
             WHERE i.`tenant_id` = ? AND i.`deleted_at` IS NULL ORDER BY i.`name`',
            [$tid]
        );

        if ($request->has('source')) {
            $sid = (int) $request->query('source', 0);
            $src = $sid > 0 ? \DataSource::findSource($tid, $sid) : null;
            $cfg = $src !== null ? \DataSource::config($src) : [];
            $type = $src['type'] ?? ((string) $request->query('type', '') === 'rest' ? 'rest' : 'mysql');

            return view('admin.datasources', [
                'mode' => 'source',
                'sid' => $sid,
                'src' => $src,
                'cfg' => $cfg,
                'type' => $type,
            ]);
        }

        if ($request->has('intent')) {
            $iid = (int) $request->query('intent', 0);
            $in = $iid > 0 ? $this->findIntent($tid, $iid) : null;
            if ($sources === []) {
                call_user_func(['\\Auth', 'flash'], 'warning', 'Add a connection first.');
                return redirect()->route('admin.datasources', ['source' => 0]);
            }

            return view('admin.datasources', [
                'mode' => 'intent',
                'iid' => $iid,
                'in' => $in,
                'sources' => $sources,
            ]);
        }

        $log = \Db::all(
            'SELECT l.`created_at`, l.`status`, l.`row_count`, l.`duration_ms`, l.`error`, i.`name` FROM `data_query_log` l
             LEFT JOIN `data_intents` i ON i.`id` = l.`intent_id` WHERE l.`tenant_id` = ? ORDER BY l.`id` DESC LIMIT 15',
            [$tid]
        );

        return view('admin.datasources', [
            'mode' => 'overview',
            'sources' => $sources,
            'intents' => $intents,
            'log' => $log,
        ]);
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 'admin';
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);
        $me = call_user_func(['\\Auth', 'id']);
        $action = (string) $request->input('action', '');
        $post = static fn(string $k): string => trim((string) $request->input($k, ''));

        try {
            if ($action === 'save_source') {
                $id = (int) $request->input('id', 0);
                $existing = $id > 0 ? \DataSource::findSource($tid, $id) : null;
                $type = $post('type') === \DataSource::TYPE_REST ? \DataSource::TYPE_REST : \DataSource::TYPE_MYSQL;
                $name = mb_substr($post('name'), 0, 100);
                if ($name === '') {
                    throw new \InvalidArgumentException('Give the connection a name.');
                }
                $old = $existing !== null ? \DataSource::config($existing) : [];
                if ($type === \DataSource::TYPE_MYSQL) {
                    $config = [
                        'host' => $post('host'),
                        'port' => max(1, min(65535, (int) ($post('port') ?: 3306))),
                        'database' => $post('database'),
                        'user' => $post('user'),
                        'password' => $post('password') !== '' ? (string) $request->input('password') : (string) ($old['password'] ?? ''),
                    ];
                    if ($config['host'] === '' || $config['database'] === '' || $config['user'] === '') {
                        throw new \InvalidArgumentException('Host, database and user are required.');
                    }
                } else {
                    $base = $post('base_url');
                    if (!preg_match('~^https?://[^\s]+$~i', $base)) {
                        throw new \InvalidArgumentException('The API base URL must start with https://');
                    }
                    $config = [
                        'base_url' => $base,
                        'headers' => $post('headers') !== '' ? (string) $request->input('headers') : (string) ($old['headers'] ?? ''),
                        'allow_private' => $request->boolean('allow_private'),
                    ];
                    if ($request->boolean('clear_headers')) {
                        $config['headers'] = '';
                    }
                }
                $blob = \DataSource::encryptConfig($config);
                $active = $request->boolean('is_active') ? 1 : 0;
                if ($existing !== null) {
                    \Db::exec('UPDATE `data_sources` SET `name` = ?, `type` = ?, `config_enc` = ?, `is_active` = ? WHERE `id` = ? AND `tenant_id` = ?', [$name, $type, $blob, $active, $id, $tid]);
                } else {
                    $id = \Db::insert('INSERT INTO `data_sources` (`tenant_id`, `name`, `type`, `config_enc`, `is_active`) VALUES (?, ?, ?, ?, ?)', [$tid, $name, $type, $blob, $active]);
                }
                \Activity::log(\Activity::DATASOURCE_CHANGE, $me, $tid, 'Saved source #' . $id);
                call_user_func(['\\Auth', 'flash'], 'success', 'Connection saved. Use "Test" to check it.');
                return redirect()->route('admin.datasources');
            }

            if ($action === 'test_source') {
                $source = \DataSource::findSource($tid, (int) $request->input('id', 0));
                if ($source === null) {
                    throw new \InvalidArgumentException('Connection not found.');
                }
                $result = \DataSource::testSource($source);
                \Db::exec('UPDATE `data_sources` SET `last_test_at` = NOW(), `last_test_ok` = ?, `last_test_msg` = ? WHERE `id` = ? AND `tenant_id` = ?', [$result['ok'] ? 1 : 0, mb_substr($result['message'], 0, 255), (int) $source['id'], $tid]);
                call_user_func(['\\Auth', 'flash'], $result['ok'] ? 'success' : 'danger', ($result['ok'] ? 'Test passed: ' : 'Test failed: ') . $result['message']);
                return redirect()->route('admin.datasources');
            }

            if ($action === 'delete_source') {
                $id = (int) $request->input('id', 0);
                \Db::exec('UPDATE `data_intents` SET `deleted_at` = NOW() WHERE `data_source_id` = ? AND `tenant_id` = ?', [$id, $tid]);
                \Db::exec('UPDATE `data_sources` SET `deleted_at` = NOW(), `is_active` = 0 WHERE `id` = ? AND `tenant_id` = ?', [$id, $tid]);
                \Activity::log(\Activity::DATASOURCE_CHANGE, $me, $tid, 'Deleted source #' . $id);
                call_user_func(['\\Auth', 'flash'], 'success', 'Connection and its questions removed.');
                return redirect()->route('admin.datasources');
            }

            if ($action === 'save_intent') {
                $id = (int) $request->input('id', 0);
                $source = \DataSource::findSource($tid, (int) $request->input('data_source_id', 0));
                if ($source === null) {
                    throw new \InvalidArgumentException('Choose one of your connections.');
                }
                $name = mb_substr($post('name'), 0, 100);
                $triggers = $post('trigger_phrases');
                $query = $post('query_template');
                $template = $post('response_template');
                $paramName = strtolower($post('param_name'));
                $pattern = $post('param_pattern');
                if ($name === '' || $triggers === '' || $query === '' || $template === '') {
                    throw new \InvalidArgumentException('Name, trigger phrases, query and answer template are required.');
                }
                $problems = \DataSource::validateIntent($source, $query, $paramName, $pattern);
                if ($paramName !== '' && $pattern === '') {
                    $problems[] = 'When the question needs a value, add a pattern that recognises it (e.g. (ORD-?[0-9]{4,10})).';
                }
                if ($problems !== []) {
                    throw new \InvalidArgumentException(implode(' ', $problems));
                }
                $values = [
                    (int) $source['id'],
                    $name,
                    $triggers,
                    $paramName === '' ? null : $paramName,
                    $pattern === '' ? null : $pattern,
                    $post('param_prompt') === '' ? null : mb_substr($post('param_prompt'), 0, 255),
                    $query,
                    $post('result_path') === '' ? null : mb_substr($post('result_path'), 0, 120),
                    $post('response_header') === '' ? null : $post('response_header'),
                    $template,
                    $post('empty_response') === '' ? null : mb_substr($post('empty_response'), 0, 500),
                    $post('mask_columns') === '' ? null : mb_substr($post('mask_columns'), 0, 255),
                    max(1, min(20, (int) ($post('max_rows') ?: 5))),
                    max(0, min(86400, (int) ($post('cache_ttl') ?: 0))),
                ];
                $query = $post('query_template');
                $template = $post('response_template');
                $paramName = strtolower($post('param_name'));
                $pattern = $post('param_pattern');
                if ($name === '' || $triggers === '' || $query === '' || $template === '') {
                    throw new \InvalidArgumentException('Name, trigger phrases, query and answer template are required.');
                }
                $problems = \DataSource::validateIntent($source, $query, $paramName, $pattern);
                if ($paramName !== '' && $pattern === '') {
                    $problems[] = 'When the question needs a value, add a pattern that recognises it (e.g. (ORD-?[0-9]{4,10})).';
                }
                if ($problems !== []) {
                    throw new \InvalidArgumentException(implode(' ', $problems));
                }
                $values = [
                    (int) $source['id'],
                    $name,
                    $triggers,
                    $paramName === '' ? null : $paramName,
                    $pattern === '' ? null : $pattern,
                    $post('param_prompt') === '' ? null : mb_substr($post('param_prompt'), 0, 255),
                    $query,
                    $post('result_path') === '' ? null : mb_substr($post('result_path'), 0, 120),
                    $post('response_header') === '' ? null : $post('response_header'),
                    $template,
                    $post('empty_response') === '' ? null : mb_substr($post('empty_response'), 0, 500),
                    $post('mask_columns') === '' ? null : mb_substr($post('mask_columns'), 0, 255),
                    max(1, min(20, (int) ($post('max_rows') ?: 5))),
                    max(0, min(86400, (int) $post('cache_ttl'))),
                    $request->boolean('require_lead') ? 1 : 0,
                    $request->boolean('is_active') ? 1 : 0,
                ];
                if ($id > 0 && $this->findIntent($tid, $id) !== null) {
                    \Db::exec(
                        'UPDATE `data_intents` SET `data_source_id` = ?, `name` = ?, `trigger_phrases` = ?, `param_name` = ?, `param_pattern` = ?, `param_prompt` = ?, `query_template` = ?, `result_path` = ?,
                                        `response_header` = ?, `response_template` = ?, `empty_response` = ?, `mask_columns` = ?, `max_rows` = ?, `cache_ttl` = ?, `require_lead` = ?, `is_active` = ?
                                 WHERE `id` = ? AND `tenant_id` = ?',
                        array_merge($values, [$id, $tid])
                    );
                } else {
                    $id = \Db::insert(
                        'INSERT INTO `data_intents` (`data_source_id`, `name`, `trigger_phrases`, `param_name`, `param_pattern`, `param_prompt`, `query_template`, `result_path`,
                                        `response_header`, `response_template`, `empty_response`, `mask_columns`, `max_rows`, `cache_ttl`, `require_lead`, `is_active`, `tenant_id`)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        array_merge($values, [$tid])
                    );
                }
                \Activity::log(\Activity::DATASOURCE_CHANGE, $me, $tid, 'Saved question #' . $id);
                call_user_func(['\\Auth', 'flash'], 'success', 'Live-data question saved. Try it with "Test".');
                return redirect()->route('admin.datasources');
            }

            if ($action === 'test_intent') {
                $intent = $this->findIntent($tid, (int) $request->input('id', 0));
                if ($intent === null) {
                    throw new \InvalidArgumentException('Question not found.');
                }
                $param = $post('test_value');
                $out = \DataSource::answer($intent, $param === '' ? null : $param, ['name' => 'Test', 'email' => $post('test_email'), 'phone' => $post('test_phone'), 'course' => ''], null);
                $text = match ($out['status']) {
                    'ok', 'empty' => "Result ({$out['rows']} row(s)): " . $out['reply'],
                    'need_lead'   => 'This question needs the visitor\'s e-mail or phone: fill in the test e-mail/phone fields.',
                    default       => 'The query failed. See "Recent queries" below for the error.',
                };
                call_user_func(['\\Auth', 'flash'], $out['status'] === 'error' ? 'danger' : 'info', $text);
                return redirect()->route('admin.datasources');
            }

            if ($action === 'delete_intent') {
                \Db::exec('UPDATE `data_intents` SET `deleted_at` = NOW(), `is_active` = 0 WHERE `id` = ? AND `tenant_id` = ?', [(int) $request->input('id', 0), $tid]);
                \Activity::log(\Activity::DATASOURCE_CHANGE, $me, $tid, 'Deleted question #' . (int) $request->input('id', 0));
                call_user_func(['\\Auth', 'flash'], 'success', 'Question removed.');
                return redirect()->route('admin.datasources');
            }
        } catch (\InvalidArgumentException $e) {
            call_user_func(['\\Auth', 'flash'], 'danger', $e->getMessage());
            $id = (int) $request->input('id', 0);
            if ($id > 0) {
                return redirect()->route('admin.datasources', [$action === 'save_source' ? 'source' : 'intent' => $id]);
            }
            return redirect()->route('admin.datasources');
        } catch (\RuntimeException $e) {
            call_user_func(['\\Auth', 'flash'], 'danger', $e->getMessage());
            return redirect()->route('admin.datasources');
        }

        return redirect()->route('admin.datasources');
    }
}
