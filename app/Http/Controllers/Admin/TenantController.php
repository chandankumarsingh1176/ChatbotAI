<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class TenantController extends Controller
{
    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $user = call_user_func(['\\Auth', 'user']);
        if ($user === null) {
            return redirect()->route('admin.login');
        }

        call_user_func(['\\Auth', 'requirePlatformAdmin']);

        $tenants = \Db::all(
            'SELECT t.*,
                (SELECT COUNT(*) FROM `users` u WHERE u.`tenant_id` = t.`id` AND u.`deleted_at` IS NULL) AS `users`,
                (SELECT COUNT(*) FROM `chat_sessions` s WHERE s.`tenant_id` = t.`id`) AS `chats`,
                (SELECT COUNT(*) FROM `faq` f WHERE f.`tenant_id` = t.`id` AND f.`deleted_at` IS NULL) AS `faqs`
             FROM `tenants` t WHERE t.`deleted_at` IS NULL ORDER BY t.`name`'
        );

        return view('admin.tenants', compact('tenants'));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $user = call_user_func(['\\Auth', 'user']);
        if ($user === null) {
            return redirect()->route('admin.login');
        }

        $me = (int) $user['id'];
        call_user_func(['\\Auth', 'requirePlatformAdmin']);

        $action = (string) $request->input('action', '');

        if ($action === 'switch') {
            if (call_user_func(['\\Auth', 'switchTenant'], (int) $request->input('tenant_id', 0))) {
                return redirect()->route('admin.dashboard');
            }
            call_user_func(['\\Auth', 'flash'], 'danger', 'Business not found.');
        } elseif ($action === 'create') {
            $name = trim((string) $request->input('name', ''));
            $adminName = trim((string) $request->input('admin_name', ''));
            $adminEmail = strtolower(trim((string) $request->input('admin_email', '')));

            if ($name === '' || mb_strlen($name) > 120) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Enter the business name.');
            } elseif ($adminName === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Enter the first admin\'s name and a valid e-mail address.');
            } elseif (\Db::val('SELECT COUNT(*) FROM `users` WHERE `email` = ?', [$adminEmail])) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'That e-mail address is already registered.');
            } else {
                $pdo = \Db::pdo();
                $pdo->beginTransaction();
                try {
                    $newId = \Tenant::create($name);
                    $temp = call_user_func(['\\Auth', 'randomPassword']);
                    $hashed = call_user_func(['\\Auth', 'hash'], $temp);
                    $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 'admin';

                    \Db::exec(
                        'INSERT INTO `users` (`tenant_id`, `name`, `email`, `password`, `role`, `status`, `is_platform_admin`) VALUES (?, ?, ?, ?, ?, 1, 0)',
                        [$newId, $adminName, $adminEmail, $hashed, $roleAdmin]
                    );
                    $pdo->commit();
                    \Activity::log(\Activity::TENANT_CHANGE, $me, $newId, 'Created business ' . $name);
                    call_user_func(['\\Auth', 'flash'], 'warning', "Business created. First admin $adminEmail, temporary password (shown once): $temp");
                } catch (\Throwable $e) {
                    $pdo->rollBack();
                    \Util::log('tenant create failed: ' . $e->getMessage(), 'error.log');
                    call_user_func(['\\Auth', 'flash'], 'danger', 'Could not create the business.');
                }
            }
        } elseif ($action === 'toggle') {
            $id = (int) $request->input('id', 0);
            $default = (int) \Settings::platform('default_tenant_id', '1');
            if ($id === $default) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'The default business cannot be disabled. Choose another default first (System & Updates).');
            } elseif (\Tenant::find($id) !== null) {
                \Db::exec('UPDATE `tenants` SET `status` = 1 - `status` WHERE `id` = ?', [$id]);
                \Activity::log(\Activity::TENANT_CHANGE, $me, $id, 'Toggled business status');
                call_user_func(['\\Auth', 'flash'], 'success', 'Business updated.');
            }
        }

        return redirect()->route('admin.tenants');
    }
}
