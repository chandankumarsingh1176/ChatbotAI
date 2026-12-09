<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class VisitorController extends Controller
{
    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $tid = call_user_func(['\\Auth', 'requireTenant']);

        $q = trim((string) $request->query('q', ''));
        $onlyLeads = $request->boolean('leads');
        $where = '`tenant_id` = ? AND `deleted_at` IS NULL';
        $params = [$tid];

        if ($onlyLeads) {
            $where .= " AND `email` IS NOT NULL AND `email` <> ''";
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (`full_name` LIKE ? OR `email` LIKE ? OR `mobile` LIKE ? OR `selected_course` LIKE ? OR `city` LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        if ($request->boolean('export')) {
            $rows = \Db::all(
                "SELECT `created_at`, `full_name`, `email`, `mobile`, `selected_course`, `extra`, `city`, `country` FROM `chatbot_visitors` WHERE $where ORDER BY `id` DESC LIMIT 20000",
                $params
            );
            $filename = 'leads-' . date('Ymd') . '.csv';

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Date', 'Name', 'E-mail', 'Phone', 'Interested in', 'Details', 'City', 'Country']);
                $safe = static fn(mixed $v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
                foreach ($rows as $r) {
                    $extra = \Util::jsonDecode((string) ($r['extra'] ?? '')) ?? [];
                    $details = implode('; ', array_map(static fn($k, $v): string => "$k: $v", array_keys($extra), $extra));
                    fputcsv($out, array_map($safe, [
                        $r['created_at'],
                        $r['full_name'],
                        $r['email'],
                        $r['mobile'],
                        $r['selected_course'],
                        $details,
                        $r['city'],
                        $r['country']
                    ]));
                }
                fclose($out);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=utf-8',
            ]);
        }

        $page = max(1, (int) $request->query('page', 1));
        $per = 25;
        $total = (int) \Db::val("SELECT COUNT(*) FROM `chatbot_visitors` WHERE $where", $params);
        $pages = max(1, (int) ceil($total / $per));
        $page = min($page, $pages);
        $offset = ($page - 1) * $per;

        $rows = \Db::all("SELECT * FROM `chatbot_visitors` WHERE $where ORDER BY `id` DESC LIMIT $offset, $per", $params);
        $uniq = (int) \Db::val('SELECT COUNT(DISTINCT `ip_hash`) FROM `chatbot_visitors` WHERE `tenant_id` = ? AND `deleted_at` IS NULL', [$tid]);
        $isAdmin = call_user_func(['\\Auth', 'isAdmin']);

        return view('admin.visitors', compact(
            'q',
            'onlyLeads',
            'page',
            'pages',
            'total',
            'rows',
            'uniq',
            'isAdmin'
        ));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $tid = call_user_func(['\\Auth', 'requireTenant']);

        if (call_user_func(['\\Auth', 'isAdmin']) && (string) $request->input('action', '') === 'delete') {
            \Db::exec('UPDATE `chatbot_visitors` SET `deleted_at` = NOW() WHERE `id` = ? AND `tenant_id` = ?', [(int) $request->input('id', 0), $tid]);
            call_user_func(['\\Auth', 'flash'], 'success', 'Record removed.');
        }

        return redirect()->route('admin.visitors');
    }
}
