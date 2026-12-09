<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class UserController extends Controller
{
    private function teamMember(int $tid, int $id): ?array
    {
        return \Db::one('SELECT * FROM `users` WHERE `id` = ? AND `tenant_id` = ? AND `deleted_at` IS NULL', [$id, $tid]);
    }

    private function activeAdminCount(int $tid, int $exceptId): int
    {
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        return (int) \Db::val('SELECT COUNT(*) FROM `users` WHERE `tenant_id` = ? AND `role` = ? AND `status` = 1 AND `deleted_at` IS NULL AND `id` <> ?', [$tid, $roleAdmin, $exceptId]);
    }

    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $roleAgent = defined('\\Auth::ROLE_AGENT') ? \Auth::ROLE_AGENT : 1;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);
        $me = call_user_func(['\\Auth', 'id']);

        $roleLabels = [$roleAgent => 'Agent', $roleAdmin => 'Admin'];
        $members = \Db::all('SELECT `id`, `name`, `email`, `role`, `status`, `is_platform_admin`, `created_at` FROM `users` WHERE `tenant_id` = ? AND `deleted_at` IS NULL ORDER BY `name`', [$tid]);

        return view('admin.users', compact('members', 'roleLabels', 'me'));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 2;
        $roleAgent = defined('\\Auth::ROLE_AGENT') ? \Auth::ROLE_AGENT : 1;
        $tid = call_user_func(['\\Auth', 'requireTenant'], $roleAdmin);
        $me = call_user_func(['\\Auth', 'id']);

        $action = (string) $request->input('action', '');
        $id = (int) $request->input('id', 0);

        if ($action === 'add') {
            $name = trim((string) $request->input('name', ''));
            $email = strtolower(trim((string) $request->input('email', '')));
            $role = (int) $request->input('role', $roleAgent) === $roleAdmin ? $roleAdmin : $roleAgent;

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Enter a name and a valid e-mail address.');
            } elseif (\Db::val('SELECT COUNT(*) FROM `users` WHERE `email` = ?', [$email])) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'That e-mail address is already registered.');
            } else {
                $temp = call_user_func(['\\Auth', 'randomPassword']);
                $hashed = call_user_func(['\\Auth', 'hash'], $temp);
                \Db::insert(
                    'INSERT INTO `users` (`tenant_id`, `name`, `email`, `password`, `role`, `status`, `is_platform_admin`) VALUES (?, ?, ?, ?, ?, 1, 0)',
                    [$tid, $name, $email, $hashed, $role]
                );
                \Activity::log(\Activity::REGISTER_USER, $me, $tid, 'Added ' . $email);
                call_user_func(['\\Auth', 'flash'], 'warning', "Account created for $email. Temporary password (shown once): $temp");
            }
        } elseif ($action === 'update') {
            $member = $this->teamMember($tid, $id);
            $role = (int) $request->input('role', 1) === $roleAdmin ? $roleAdmin : $roleAgent;
            $status = $request->boolean('status') ? 1 : 0;

            if ($member === null) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Team member not found.');
            } elseif ($id === $me && ($status === 0 || $role !== $roleAdmin) && !call_user_func(['\\Auth', 'isPlatformAdmin'])) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'You cannot disable or demote your own account.');
            } elseif ((int) $member['role'] === $roleAdmin && ($role !== $roleAdmin || $status === 0) && $this->activeAdminCount($tid, $id) === 0) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'A business needs at least one active admin.');
            } else {
                \Db::exec('UPDATE `users` SET `role` = ?, `status` = ? WHERE `id` = ? AND `tenant_id` = ?', [$role, $status, $id, $tid]);
                \Activity::log(\Activity::USER_CHANGE, $me, $tid, 'Updated #' . $id);
                call_user_func(['\\Auth', 'flash'], 'success', 'Team member updated.');
            }
        } elseif ($action === 'reset') {
            $member = $this->teamMember($tid, $id);
            if ($member === null) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Team member not found.');
            } else {
                $temp = call_user_func(['\\Auth', 'randomPassword']);
                $hashed = call_user_func(['\\Auth', 'hash'], $temp);
                \Db::exec('UPDATE `users` SET `password` = ? WHERE `id` = ? AND `tenant_id` = ?', [$hashed, $id, $tid]);
                \Db::exec('UPDATE `remember_tokens` SET `deleted_at` = NOW() WHERE `user_id` = ?', [$id]);
                \Activity::log(\Activity::PASSWORD_RESET, $me, $tid, 'Reset password of #' . $id);
                call_user_func(['\\Auth', 'flash'], 'warning', 'New temporary password for ' . $member['email'] . ' (shown once): ' . $temp);
            }
        } elseif ($action === 'delete') {
            $member = $this->teamMember($tid, $id);
            if ($member === null) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Team member not found.');
            } elseif ($id === $me) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'You cannot delete your own account.');
            } elseif ((int) $member['is_platform_admin'] === 1) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Platform administrators can only be removed from the database by the platform owner.');
            } elseif ((int) $member['role'] === $roleAdmin && $this->activeAdminCount($tid, $id) === 0) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'A business needs at least one active admin.');
            } else {
                \Db::exec('UPDATE `users` SET `deleted_at` = NOW(), `status` = 0 WHERE `id` = ? AND `tenant_id` = ?', [$id, $tid]);
                \Db::exec('UPDATE `remember_tokens` SET `deleted_at` = NOW() WHERE `user_id` = ?', [$id]);
                \Activity::log(\Activity::USER_CHANGE, $me, $tid, 'Deleted #' . $id);
                call_user_func(['\\Auth', 'flash'], 'success', 'Team member removed.');
            }
        }

        return redirect()->route('admin.users');
    }
}
