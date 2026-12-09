<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $tid = call_user_func(['\\Auth', 'requireTenant']);

        $count = static fn(string $sql, array $params = []): int => (int) \Db::val($sql, $params);

        $stats = [
            ['Chats today', $count('SELECT COUNT(*) FROM `chat_sessions` WHERE `tenant_id` = ? AND `started_at` >= CURDATE()', [$tid]), 'comments'],
            ['Total chats', $count('SELECT COUNT(*) FROM `chat_sessions` WHERE `tenant_id` = ?', [$tid]), 'inbox'],
            ['Leads captured', $count("SELECT COUNT(*) FROM `chatbot_visitors` WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND `email` IS NOT NULL AND `email` <> ''", [$tid]), 'user-plus'],
            ['Hand-over requests', $count('SELECT COUNT(*) FROM `chat_sessions` WHERE `tenant_id` = ? AND `status` = ?', [$tid, \ChatEngine::STATUS_HANDOVER]), 'handshake'],
            ['Visitor messages', $count('SELECT COUNT(*) FROM `chat_messages` WHERE `tenant_id` = ? AND `sender` = ?', [$tid, \ChatEngine::SENDER_VISITOR]), 'message'],
            ['Active FAQs', $count('SELECT COUNT(*) FROM `faq` WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND `kind` <> 3', [$tid]), 'book-open'],
            ['Unanswered (30 days)', $count("SELECT COUNT(*) FROM `chat_messages` WHERE `tenant_id` = ? AND `sender` = ? AND `source` = 'fallback' AND `timestamp` > (NOW() - INTERVAL 30 DAY)", [$tid, \ChatEngine::SENDER_BOT]), 'circle-question'],
            ['Live-data answers (30 days)', $count("SELECT COUNT(*) FROM `chat_messages` WHERE `tenant_id` = ? AND `sender` = ? AND `source` = 'data' AND `timestamp` > (NOW() - INTERVAL 30 DAY)", [$tid, \ChatEngine::SENDER_BOT]), 'database'],
        ];

        $perDay = [];
        foreach (
            \Db::all(
                'SELECT DATE(`timestamp`) AS `d`, COUNT(*) AS `c` FROM `chat_messages`
             WHERE `tenant_id` = ? AND `sender` = ? AND `timestamp` >= (CURDATE() - INTERVAL 13 DAY) GROUP BY DATE(`timestamp`)',
                [$tid, \ChatEngine::SENDER_VISITOR]
            ) as $row
        ) {
            $perDay[(string) $row['d']] = (int) $row['c'];
        }
        $labels = [];
        $values = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime("-$i day"));
            $labels[] = date('d M', strtotime($day));
            $values[] = $perDay[$day] ?? 0;
        }

        $sourceNames = [
            'faq' => 'FAQ',
            'flow' => 'Guided flow',
            'data' => 'Live data',
            'ai' => 'AI',
            'fallback' => 'Unanswered',
            'system' => 'System',
            'error' => 'Error'
        ];
        $sourceLabels = [];
        $sourceValues = [];
        foreach (
            \Db::all(
                "SELECT COALESCE(`source`, 'system') AS `s`, COUNT(*) AS `c` FROM `chat_messages`
             WHERE `tenant_id` = ? AND `sender` = ? AND `timestamp` >= (NOW() - INTERVAL 30 DAY) GROUP BY `source`",
                [$tid, \ChatEngine::SENDER_BOT]
            ) as $row
        ) {
            $sourceLabels[] = $sourceNames[$row['s']] ?? (string) $row['s'];
            $sourceValues[] = (int) $row['c'];
        }

        $topButtons = \Db::all(
            'SELECT `suggestion_text`, COUNT(*) AS `c` FROM `chatbot_suggestion_logs`
             WHERE `tenant_id` = ? AND `deleted_at` IS NULL AND `selected` = 1 GROUP BY `suggestion_text` ORDER BY `c` DESC LIMIT 6',
            [$tid]
        );

        $unanswered = \Db::all(
            "SELECT m.`message`, m.`timestamp` FROM `chat_messages` m
             JOIN `chat_messages` b ON b.`session_id` = m.`session_id` AND b.`sender` = ? AND b.`source` = 'fallback'
              AND b.`id` = (SELECT MIN(x.`id`) FROM `chat_messages` x WHERE x.`session_id` = m.`session_id` AND x.`id` > m.`id`)
             WHERE m.`tenant_id` = ? AND m.`sender` = ? ORDER BY m.`id` DESC LIMIT 8",
            [\ChatEngine::SENDER_BOT, $tid, \ChatEngine::SENDER_VISITOR]
        );

        $recent = \Db::all(
            'SELECT s.`id`, s.`started_at`, s.`status`, v.`full_name`, v.`email`, v.`city`,
                    (SELECT COUNT(*) FROM `chat_messages` m WHERE m.`session_id` = s.`id`) AS `msgs`
             FROM `chat_sessions` s LEFT JOIN `chatbot_visitors` v ON v.`session_id` = s.`id`
             WHERE s.`tenant_id` = ? ORDER BY s.`id` DESC LIMIT 8',
            [$tid]
        );

        return view('admin.dashboard', compact(
            'stats',
            'labels',
            'values',
            'sourceLabels',
            'sourceValues',
            'topButtons',
            'unanswered',
            'recent'
        ));
    }
}
