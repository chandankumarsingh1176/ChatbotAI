<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);

        $labels = \Activity::labels();
        $actionParam = $request->query('action');
        $action = ($actionParam !== null && $actionParam !== '') ? (int) $actionParam : null;
        $userId = (int) $request->query('user', 0);
        $page = max(1, (int) $request->query('page', 1));
        $per = 25;

        $where = 'a.`tenant_id` = ? AND a.`deleted_at` IS NULL';
        $params = [$tid];
        if ($action !== null) {
            $where .= ' AND a.`action` = ?';
            $params[] = $action;
        }
        if ($userId > 0) {
            $where .= ' AND a.`user_id` = ?';
            $params[] = $userId;
        }

        $from = 'FROM `user_activity_log` a JOIN `users` u ON u.`id` = a.`user_id` WHERE ' . $where;
        $total = (int) \Db::val('SELECT COUNT(*) ' . $from, $params);
        $pages = max(1, (int) ceil($total / $per));
        $page = min($page, $pages);
        $offset = ($page - 1) * $per;

        $rows = \Db::all('SELECT a.`created_at`, a.`action`, a.`ip_address`, a.`details`, u.`name`, u.`email` ' . $from . " ORDER BY a.`id` DESC LIMIT $offset, $per", $params);
        $users = \Db::all('SELECT `id`, `name` FROM `users` WHERE `tenant_id` = ? AND `deleted_at` IS NULL ORDER BY `name`', [$tid]);

        return view('admin.activity', compact(
            'labels',
            'action',
            'userId',
            'page',
            'pages',
            'rows',
            'users'
        ));
    }
}
