<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class AccountController extends Controller
{
    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        call_user_func(['\\Auth', 'require']);
        $user = call_user_func(['\\Auth', 'user']);

        return view('admin.account', compact('user'));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        call_user_func(['\\Auth', 'require']);
        $user = call_user_func(['\\Auth', 'user']);
        $me = (int) $user['id'];

        $action = (string) $request->input('action', '');

        if ($action === 'profile') {
            $name = trim((string) $request->input('name', ''));
            if ($name === '' || mb_strlen($name) > 100) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Please enter your name (max 100 characters).');
            } else {
                \Db::exec('UPDATE `users` SET `name` = ? WHERE `id` = ?', [$name, $me]);
                call_user_func(['\\Auth', 'flash'], 'success', 'Profile updated.');
            }
        } elseif ($action === 'password') {
            $row = \Db::one('SELECT `password` FROM `users` WHERE `id` = ?', [$me]);
            $new = (string) $request->input('new_password', '');
            $problems = call_user_func(['\\Auth', 'passwordProblems'], $new);

            if ($row === null || !password_verify((string) $request->input('current_password', ''), (string) $row['password'])) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Your current password is not correct.');
            } elseif ($new !== (string) $request->input('confirm_password', '')) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'The new passwords do not match.');
            } elseif ($problems !== []) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'The new password needs ' . implode(', ', $problems) . '.');
            } else {
                $hashed = call_user_func(['\\Auth', 'hash'], $new);
                \Db::exec('UPDATE `users` SET `password` = ? WHERE `id` = ?', [$hashed, $me]);
                \Db::exec('UPDATE `remember_tokens` SET `deleted_at` = NOW() WHERE `user_id` = ?', [$me]);
                \Activity::log(\Activity::PASSWORD_CHANGE, $me, isset($user['tenant_id']) ? (int) $user['tenant_id'] : null, 'Changed own password');
                call_user_func(['\\Auth', 'flash'], 'success', 'Password changed.');
            }
        }

        return redirect()->route('admin.account');
    }
}
