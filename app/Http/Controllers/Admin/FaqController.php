<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class FaqController extends Controller
{
    private const KIND_LABELS = [1 => 'FAQ', 2 => 'Flow button', 3 => 'System message'];
    private const FAQ_COLUMNS = 'id, parent_id, user_question, bot_response, system_key, kind, is_suggestion, is_welcome, is_handover, keywords, capture_var, route_rules, sort_order';

    private function faqRows(int $tid): array
    {
        $rows = [];
        foreach (\Db::all('SELECT ' . self::FAQ_COLUMNS . ' FROM `faq` WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND (`status` = \'approved\' OR `status` IS NULL) ORDER BY `sort_order`, `id`', [$tid]) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        return $rows;
    }


    private function faqSubtree(array $rows, int $id): array
    {
        $found = [$id => $id];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($rows as $row) {
                $parent = $row['parent_id'] === null ? null : (int) $row['parent_id'];
                if ($parent !== null && isset($found[$parent]) && !isset($found[(int) $row['id']])) {
                    $found[(int) $row['id']] = (int) $row['id'];
                    $changed = true;
                }
            }
        }
        return array_values($found);
    }

    private function renderTreeHtml(array $nodes, array $children, array &$seen, int $depth = 0): string
    {
        $html = '<ul>';
        foreach ($nodes as $n) {
            $id = (int) $n['id'];
            if (isset($seen[$id]) || $depth > 12) {
                continue;
            }
            $seen[$id] = true;
            $editUrl = route('admin.faqs', ['edit' => $id]);
            $newChildUrl = route('admin.faqs', ['new' => 1, 'parent' => $id]);

            $html .= '<li><span class="node">';
            $html .= '<a href="' . \Util::e($editUrl) . '"><strong>' . \Util::e(\Util::truncate((string) $n['user_question'], 70)) . '</strong></a>';
            if ((int) $n['is_welcome']) {
                $html .= ' <span class="badge-pill badge-active">welcome</span>';
            }
            if ((int) $n['is_handover']) {
                $html .= ' <span class="badge-pill badge-warning">hand-over</span>';
            }
            if (!empty($n['capture_var'])) {
                $html .= ' <span class="badge-pill badge-info" title="remembers the choice">→ ' . \Util::e((string) $n['capture_var']) . '</span>';
            }
            if (!empty($n['route_rules'])) {
                $html .= ' <span class="badge-pill badge-info">routes</span>';
            }
            $html .= ' <a class="text-muted small" href="' . \Util::e($newChildUrl) . '" title="Add a button under this item"><i class="fa-solid fa-plus"></i></a>';
            $html .= '</span>';

            if (!empty($children[$id])) {
                $html .= $this->renderTreeHtml($children[$id], $children, $seen, $depth + 1);
            }
            $html .= '</li>';
        }
        $html .= '</ul>';
        return $html;
    }

    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $tid = call_user_func(['\\Auth', 'requireTenant']);

        if ($request->boolean('export')) {
            $rows = array_values($this->faqRows($tid));
            $filename = 'flow-' . date('Ymd') . '.json';
            $content = json_encode(['format' => 'botai-flow-1', 'rows' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return response()->streamDownload(function () use ($content) {
                echo $content;
            }, $filename, [
                'Content-Type' => 'application/json; charset=utf-8',
            ]);
        }

        $rows = $this->faqRows($tid);

        if ($request->has('edit') || $request->has('new')) {
            $editId = (int) $request->query('edit', 0);
            $row = $editId > 0 ? ($rows[$editId] ?? null) : null;
            if ($editId > 0 && $row === null) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Item not found.');
                return redirect()->route('admin.faqs');
            }
            $newParam = (string) $request->query('new', '');
            $newText = ($request->has('new') && $newParam !== '1' && $newParam !== '') ? $newParam : '';

            $f = $row ?? [
                'id' => 0,
                'parent_id' => $request->has('parent') ? (int) $request->query('parent') : null,
                'user_question' => $newText,
                'bot_response' => '',
                'system_key' => null,
                'kind' => $newText !== '' ? 1 : 2,
                'is_suggestion' => $request->has('parent') ? 1 : 0,
                'is_welcome' => 0,
                'is_handover' => 0,
                'keywords' => null,
                'capture_var' => null,
                'route_rules' => null,
                'sort_order' => 0,
            ];
            $blocked = $editId > 0 ? $this->faqSubtree($rows, $editId) : [];

            return view('admin.faqs', [
                'isEditor' => true,
                'editId' => $editId,
                'f' => $f,
                'rows' => $rows,
                'blocked' => $blocked,
                'kindLabels' => self::KIND_LABELS,
            ]);
        }

        $children = [];
        $roots = [];
        foreach ($rows as $row) {
            $parent = $row['parent_id'] === null ? null : (int) $row['parent_id'];
            if ($parent !== null && isset($rows[$parent])) {
                $children[$parent][] = $row;
            } elseif ((int) $row['kind'] !== 3) {
                $roots[] = $row;
            }
        }
        $system = array_values(array_filter($rows, static fn(array $r): bool => (int) $r['kind'] === 3));
        $seen = [];
        $treeHtml = $roots === [] ? '' : $this->renderTreeHtml($roots, $children, $seen);
        $isAdmin = call_user_func(['\\Auth', 'isAdmin']);
        $pendingFaqs = \Db::all(
            'SELECT * FROM `faq` WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND `status` = ? ORDER BY `id` DESC',
            [$tid, 'pending']
        );
        return view('admin.faqs', [
            'isEditor' => false,
            'rows' => $rows,
            'roots' => $roots,
            'treeHtml' => $treeHtml,
            'system' => $system,
            'kindLabels' => self::KIND_LABELS,
            'isAdmin' => $isAdmin,
            'pendingFaqs' => $pendingFaqs,
        ]);
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $tid = call_user_func(['\\Auth', 'requireTenant']);
        $me = call_user_func(['\\Auth', 'id']);
        $action = (string) $request->input('action', '');
        $rows = $this->faqRows($tid);
        if ($action === 'approve') {
            $id = (int) $request->input('id', 0);
            \Db::exec(
                'UPDATE `faq` SET `status` = ? WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL',
                ['approved', $id, $tid]
            );
            \Activity::log(\Activity::FAQ_CHANGE, $me, $tid, 'Approved AI-learned FAQ #' . $id);
            call_user_func(['\\Auth', 'flash'], 'success', 'FAQ candidate approved and is now live.');
            return redirect()->route('admin.faqs');
        }

        if ($action === 'delete') {
            $id = (int) $request->input('id', 0);
            if (isset($rows[$id])) {
                $ids = $this->faqSubtree($rows, $id);
                $in = implode(',', array_map('intval', $ids));
                \Db::exec("UPDATE `faq` SET `deleted_at` = NOW() WHERE `tenant_id` = ? AND `id` IN ($in)", [$tid]);
                \Activity::log(\Activity::FAQ_CHANGE, $me, $tid, 'Deleted #' . $id . ' (' . count($ids) . ' item(s))');
                call_user_func(['\\Auth', 'flash'], 'success', count($ids) . ' item(s) deleted.');
            }
            return redirect()->route('admin.faqs');
        }

        if ($action === 'import' && call_user_func(['\\Auth', 'isAdmin'])) {
            $uploadedFile = $request->file('file');
            $data = ($uploadedFile && $uploadedFile->isValid())
                ? \Util::jsonDecode((string) file_get_contents($uploadedFile->getRealPath(), false, null, 0, 5 * 1024 * 1024))
                : null;

            if ($data === null || ($data['format'] ?? '') !== 'botai-flow-1' || !is_array($data['rows'] ?? null)) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'That is not a valid flow export file.');
                return redirect()->route('admin.faqs');
            }
            $map = [];
            $pdo = \Db::pdo();
            $pdo->beginTransaction();
            try {
                foreach ($data['rows'] as $r) {
                    if (!is_array($r) || !isset($r['id'], $r['user_question'], $r['bot_response'])) {
                        continue;
                    }
                    $map[(int) $r['id']] = \Db::insert(
                        'INSERT INTO `faq` (`tenant_id`, `user_question`, `bot_response`, `system_key`, `kind`, `parent_id`, `is_suggestion`, `is_welcome`, `sort_order`, `keywords`, `capture_var`, `route_rules`, `is_handover`)
                         VALUES (?, ?, ?, ?, ?, NULL, ?, 0, ?, ?, ?, ?, ?)',
                        [
                            $tid,
                            mb_substr((string) $r['user_question'], 0, 2000),
                            mb_substr((string) $r['bot_response'], 0, 8000),
                            !empty($r['system_key']) ? substr((string) $r['system_key'], 0, 50) : null,
                            in_array((int) ($r['kind'] ?? 1), [1, 2, 3], true) ? (int) $r['kind'] : 1,
                            !empty($r['is_suggestion']) ? 1 : 0,
                            (int) ($r['sort_order'] ?? 0),
                            !empty($r['keywords']) ? substr((string) $r['keywords'], 0, 500) : null,
                            !empty($r['capture_var']) ? substr((string) $r['capture_var'], 0, 40) : null,
                            !empty($r['route_rules']) ? (string) $r['route_rules'] : null,
                            !empty($r['is_handover']) ? 1 : 0,
                        ]
                    );
                }
                foreach ($data['rows'] as $r) {
                    if (is_array($r) && isset($r['id'], $r['parent_id']) && isset($map[(int) $r['id']], $map[(int) $r['parent_id']])) {
                        \Db::exec('UPDATE faq SET parent_id = ? WHERE id = ? AND tenant_id = ?', [$map[(int) $r['parent_id']], $map[(int) $r['id']], $tid]);
                    }
                }
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                \Util::log('flow import failed: ' . $e->getMessage(), 'error.log');
                call_user_func(['\Auth', 'flash'], 'danger', 'Import failed; nothing was changed.');
                return redirect()->route('admin.faqs');
            }
            \Activity::log(\Activity::FAQ_CHANGE, $me, $tid, 'Imported ' . count($map) . ' item(s)');
            call_user_func(['\Auth', 'flash'], 'success', count($map) . ' item(s) imported. Review them, then set the welcome message if needed.');
            return redirect()->route('admin.faqs');
        }
        if ($action === 'save') {
            $id = (int) $request->input('id', 0);
            $kind = (int) $request->input('kind', 1);
            $question = trim((string) $request->input('user_question', ''));
            $answer = trim((string) $request->input('bot_response', ''));
            $key = trim((string) $request->input('system_key', ''));
            $parent = (int) $request->input('parent_id', 0);
            $keywords = trim((string) $request->input('keywords', ''));
            $capture = trim((string) $request->input('capture_var', ''));
            $routes = trim((string) $request->input('route_rules', ''));
            $order = (int) $request->input('sort_order', 0);
            $errors = [];
            if (!in_array($kind, [1, 2, 3], true)) {
                $kind = 1;
            }
            if ($kind === 3 && $question === '') {
                $question = 'system';
            }
            if ($question === '' || mb_strlen($question) > 2000) {
                $errors[] = 'The question / button text is required.';
            }
            if ($answer === '' || mb_strlen($answer) > 8000) {
                $errors[] = 'The answer is required (max 8000 characters).';
            }
            if ($key !== '' && !preg_match('/^[a-z0-9_]{1,50}$/', $key)) {
                $errors[] = 'Key: lowercase letters, digits and underscores only (max 50).';
            }
            if ($id > 0 && !isset($rows[$id])) {
                $errors[] = 'That item no longer exists.';
            }
            if ($parent > 0) {
                if (!isset($rows[$parent])) {
                    $errors[] = 'The parent item does not exist.';
                } elseif ($id > 0 && in_array($parent, $this->faqSubtree($rows, $id), true)) {
                    $errors[] = 'An item cannot be placed under itself or one of its own sub-items.';
                }
            }
            if ($routes !== '') {
                $decoded = json_decode($routes, true);
                if (!is_array($decoded) || !array_is_list($decoded)) {
                    $errors[] = 'Routing rules must be a JSON list, e.g. [{"if":{"course":"Full Stack"},"goto_key":"other_key"}].';
                }
            }
            if ($errors === []) {
                $capture = $capture === '' ? null : substr(\Template::key($capture), 0, 40);
                $values = [
                    $question,
                    $answer,
                    $key === '' ? null : $key,
                    $kind,
                    $parent > 0 ? $parent : null,
                    $request->boolean('is_suggestion') ? 1 : 0,
                    $request->boolean('is_welcome') ? 1 : 0,
                    $request->boolean('is_handover') ? 1 : 0,
                    $order,
                    $keywords === '' ? null : mb_substr($keywords, 0, 500),
                    $capture,
                    $routes === '' ? null : $routes,
                ];
                if ($id > 0) {
                    \Db::exec(
                        'UPDATE faq SET user_question = ?, bot_response = ?, system_key = ?, kind = ?, parent_id = ?, is_suggestion = ?, is_welcome = ?, is_handover = ?,
sort_order = ?, keywords = ?, capture_var = ?, route_rules = ? WHERE id = ? AND tenant_id = ?',
                        array_merge($values, [$id, $tid])
                    );
                } else {
                    $id = \Db::insert(
                        'INSERT INTO faq (user_question, bot_response, system_key, kind, parent_id, is_suggestion, is_welcome, is_handover, sort_order, keywords, capture_var, route_rules, tenant_id)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        array_merge($values, [$tid])
                    );
                }
                if ($request->boolean('is_welcome')) {
                    \Db::exec('UPDATE faq SET is_welcome = 0 WHERE tenant_id = ? AND id <> ?', [$tid, $id]);
                }
                \Activity::log(\Activity::FAQ_CHANGE, $me, $tid, 'Saved #' . $id);
                call_user_func(['\Auth', 'flash'], 'success', 'Saved.');
                return redirect()->route('admin.faqs');
            }
            foreach ($errors as $err) {
                call_user_func(['\Auth', 'flash'], 'danger', $err);
            }
            return redirect()->route('admin.faqs', $id > 0 ? ['edit' => $id] : ['new' => 1]);
        }
        return redirect()->route('admin.faqs');
    }
}
