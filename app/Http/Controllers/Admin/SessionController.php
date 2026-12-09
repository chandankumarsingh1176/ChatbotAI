<?php


namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class SessionController extends Controller
{
    public function index(Request $request)
    {
        $tid = call_user_func(['\\Auth', 'requireTenant']);
        $detailId = (int) $request->query('id', 0);

        if ($detailId > 0) {
            $session = \Db::one(
                'SELECT s.*, v.`full_name`, v.`email`, v.`mobile`, v.`selected_course`, v.`extra`, v.`city`, v.`country`, v.`ip_address`, v.`user_agent`
                 FROM `chat_sessions` s LEFT JOIN `chatbot_visitors` v ON v.`session_id` = s.`id`
                 WHERE s.`id` = ? AND s.`tenant_id` = ?',
                [$detailId, $tid]
            );
            if ($session === null) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Conversation not found.');
                return redirect()->route('admin.sessions');
            }
            $messages = \Db::all(
                'SELECT `sender`, `message`, `source`, `timestamp` FROM `chat_messages` WHERE `session_id` = ? AND `tenant_id` = ? ORDER BY `id`',
                [$detailId, $tid]
            );
            $extra = \Util::jsonDecode((string) ($session['extra'] ?? '')) ?? [];
            $isAdmin = call_user_func(['\\Auth', 'isAdmin']);

            return view('admin.sessions', [
                'detailId' => $detailId,
                'session' => $session,
                'messages' => $messages,
                'extra' => $extra,
                'isAdmin' => $isAdmin,
            ]);
        }

        $statusParam = $request->query('status');
        $status = ($statusParam !== null && $statusParam !== '') ? (int) $statusParam : null;
        $q = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $per = 20;

        $where = 's.`tenant_id` = ?';
        $params = [$tid];
        if ($status !== null) {
            $where .= ' AND s.`status` = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (v.`full_name` LIKE ? OR v.`email` LIKE ? OR EXISTS (SELECT 1 FROM `chat_messages` m WHERE m.`session_id` = s.`id` AND m.`message` LIKE ?))';
            array_push($params, $like, $like, $like);
        }

        $from = 'FROM `chat_sessions` s LEFT JOIN `chatbot_visitors` v ON v.`session_id` = s.`id` WHERE ' . $where;
        $total = (int) \Db::val('SELECT COUNT(*) ' . $from, $params);
        $pages = max(1, (int) ceil($total / $per));
        $page = min($page, $pages);
        $offset = ($page - 1) * $per;

        $rows = \Db::all(
            'SELECT s.`id`, s.`started_at`, s.`status`, s.`user_ip`, v.`full_name`, v.`email`, v.`city`,
                    (SELECT COUNT(*) FROM `chat_messages` m WHERE m.`session_id` = s.`id`) AS `msgs` ' . $from . " ORDER BY s.`id` DESC LIMIT $offset, $per",
            $params
        );

        return view('admin.sessions', [
            'detailId' => 0,
            'status' => $status,
            'q' => $q,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'rows' => $rows,
        ]);
    }

    public function action(Request $request)
    {
        $tid = call_user_func(['\\Auth', 'requireTenant']);
        $id = (int) $request->input('id', 0);
        $action = (string) $request->input('action', '');
        $exists = \Db::val('SELECT COUNT(*) FROM `chat_sessions` WHERE `id` = ? AND `tenant_id` = ?', [$id, $tid]);

        if ($exists) {
            if ($action === 'close') {
                \Db::exec('UPDATE `chat_sessions` SET `status` = ?, `ended_at` = NOW() WHERE `id` = ? AND `tenant_id` = ?', [\ChatEngine::STATUS_CLOSED, $id, $tid]);
                call_user_func(['\\Auth', 'flash'], 'success', 'Conversation closed.');
            } elseif ($action === 'resolve') {
                \Db::exec('UPDATE `chat_sessions` SET `status` = ? WHERE `id` = ? AND `tenant_id` = ?', [\ChatEngine::STATUS_ACTIVE, $id, $tid]);
                call_user_func(['\\Auth', 'flash'], 'success', 'Hand-over marked as handled.');
            } elseif ($action === 'delete' && call_user_func(['\\Auth', 'isAdmin'])) {
                \Db::exec('DELETE FROM `chatbot_visitors` WHERE `session_id` = ? AND `tenant_id` = ?', [$id, $tid]);
                \Db::exec('DELETE FROM `chat_sessions` WHERE `id` = ? AND `tenant_id` = ?', [$id, $tid]);
                call_user_func(['\\Auth', 'flash'], 'success', 'Conversation deleted.');
                return redirect()->route('admin.sessions');
            }
        }

        return redirect()->route('admin.sessions', ['id' => $id]);
    }
}
