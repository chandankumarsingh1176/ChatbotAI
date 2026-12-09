<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
// आपकी पुरानी Auth क्लास को सीधे लोड करें ताकि Laravel के Auth से टकराव न हो
require_once app_path('Services/includes/classes/Auth.php');

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        $legacyAuth = \Auth::class;

        call_user_func(['\\Auth', 'start']);

        try {
            if (!\Db::tableExists('users') || \Migrator::pending() !== []) {
                return redirect()->route('admin.setup');
            }
            if ((int) \Db::val('SELECT COUNT(*) FROM `users`') === 0) {
                return redirect()->route('admin.setup');
            }
        } catch (\PDOException $e) {
            \Util::log('login: ' . $e->getMessage(), 'error.log');
            dd('Database Error: ' . $e->getMessage());
        }

        if (call_user_func(['\\Auth', 'user']) !== null) {
            return redirect()->route('admin.dashboard');
        }

        $platformName = \Settings::platform('platform_name', 'Chatbot Platform');
        $flashes = call_user_func(['\\Auth', 'takeFlash']);
        $logout = $request->has('logout');

        return view('admin.login', compact('platformName', 'flashes', 'logout'));
    }

    public function login(Request $request)
    {
        call_user_func(['\\Auth', 'start']);

        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');
        $remember = $request->boolean('remember');

        $result = call_user_func(['\\Auth', 'login'], $email, $password, $remember);

        if ($result['ok']) {
            $user = call_user_func(['\\Auth', 'user']);
            $defaultTid = (int) ($user['tenant_id'] ?? 1) ?: 1;
            call_user_func(['\\Auth', 'switchTenant'], $defaultTid);
            session(['active_tenant_id' => $defaultTid]);
            session_write_close();
            return redirect()->route('admin.dashboard');
        }

        return back()
            ->withInput($request->only('email'))
            ->with('login_error', $result['error']);
    }
    // public function login(Request $request)
    // {
    //     call_user_func(['\\Auth', 'start']);

    //     $email = trim((string) $request->input('email', ''));
    //     $password = (string) $request->input('password', '');
    //     $remember = $request->boolean('remember');

    //     $result = call_user_func(['\\Auth', 'login'], $email, $password, $remember);

    //     if ($result['ok']) {
    //         return redirect()->route('admin.dashboard');
    //     }

    //     return back()
    //         ->withInput($request->only('email'))
    //         ->with('login_error', $result['error']);
    // }

    public function logout(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        call_user_func(['\\Auth', 'logout']);

        return redirect()->route('admin.login', ['logout' => 1]);
    }
}
