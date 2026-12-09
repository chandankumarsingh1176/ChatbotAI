<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class SetupController extends Controller
{
    public function index(Request $request)
    {
        return $this->handleSetup($request, false);
    }

    public function store(Request $request)
    {
        return $this->handleSetup($request, true);
    }

    private function handleSetup(Request $request, bool $isPost)
    {
        call_user_func(['\\Auth', 'start']);
        $token = (string) \Env::get('SETUP_TOKEN', '');
        $messages = [];
        $errors = [];

        $dbError = null;
        try {
            \Db::pdo();
        } catch (\Throwable $e) {
            $dbError = $e->getMessage();
        }

        $pending = [];
        $usersExist = false;
        if ($dbError === null) {
            $pending = \Migrator::pending();
            $usersExist = \Db::tableExists('users') && (int) \Db::val('SELECT COUNT(*) FROM `users`') > 0;
            if ($pending === [] && $usersExist) {
                return redirect()->route('admin.login');
            }
        }

        $checks = [
            ['PHP 8.1 or newer', PHP_VERSION_ID >= 80100, 'Current: ' . PHP_VERSION],
            ['PDO MySQL extension', extension_loaded('pdo_mysql'), 'Enable pdo_mysql in cPanel > Select PHP Version'],
            ['cURL extension', extension_loaded('curl'), 'Needed for AI and live-data APIs'],
            ['OpenSSL extension', extension_loaded('openssl'), 'Needed to encrypt stored secrets'],
            ['mbstring extension', extension_loaded('mbstring'), 'Needed for multi-language text'],
            ['APP_KEY set (16+ characters)', strlen((string) \Env::get('APP_KEY', '')) >= 16, 'Add APP_KEY to .env'],
            ['logs/ writable', defined('LOGS_DIR') ? is_writable(LOGS_DIR) : is_writable(storage_path('logs')), 'chmod 750 logs'],
            ['cache/ writable', defined('CACHE_DIR') ? is_writable(CACHE_DIR) : is_writable(storage_path('framework/cache')), 'chmod 750 cache'],
        ];

        if ($isPost && $dbError === null) {
            $action = (string) $request->input('action', '');
            $tokenOk = $token === '' || hash_equals($token, (string) $request->input('setup_token', ''));

            if (!$tokenOk) {
                $errors[] = 'The setup token is wrong.';
            } elseif ($action === 'migrate') {
                if ($usersExist && $token === '') {
                    $errors[] = 'This database already has users. Run "php bin/migrate.php" from the command line, or set SETUP_TOKEN in .env to allow upgrades from the browser.';
                } else {
                    try {
                        $messages = \Migrator::run();
                        $pending = \Migrator::pending();
                        $usersExist = \Db::tableExists('users') && (int) \Db::val('SELECT COUNT(*) FROM `users`') > 0;
                    } catch (\Throwable $e) {
                        $errors[] = $e->getMessage();
                    }
                }
            } elseif ($action === 'create_admin' && $pending === [] && !$usersExist) {
                $name = trim((string) $request->input('name', ''));
                $email = strtolower(trim((string) $request->input('email', '')));
                $business = trim((string) $request->input('business', ''));
                $password = (string) $request->input('password', '');

                if ($name === '' || $business === '') {
                    $errors[] = 'Name and business name are required.';
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Enter a valid e-mail address.';
                }
                $problems = call_user_func(['\\Auth', 'passwordProblems'], $password);
                if ($problems !== []) {
                    $errors[] = 'Password needs ' . implode(', ', $problems) . '.';
                }
                if ($errors === []) {
                    $hashedPassword = call_user_func(['\\Auth', 'hash'], $password);
                    $roleAdmin = defined('\\Auth::ROLE_ADMIN') ? \Auth::ROLE_ADMIN : 'admin';

                    \Db::exec(
                        'INSERT INTO `users` (`tenant_id`, `name`, `email`, `password`, `role`, `status`, `is_platform_admin`) VALUES (1, ?, ?, ?, ?, 1, 1)',
                        [$name, $email, $hashedPassword, $roleAdmin]
                    );
                    if (\Db::val('SELECT `slug` FROM `tenants` WHERE `id` = 1') === 'default') {
                        \Db::exec('UPDATE `tenants` SET `name` = ? WHERE `id` = 1', [$business]);
                        \Settings::setMany(1, [
                            'site_name' => $business,
                            'widget_title' => $business . ' Assistant',
                            'timezone' => (string) \Env::get('APP_TIMEZONE', 'UTC')
                        ]);
                    }
                    call_user_func(['\\Auth', 'flash'], 'success', 'Setup complete. Sign in with the account you just created.');
                    return redirect()->route('admin.login');
                }
            }
        }

        $appDebug = defined('APP_DEBUG') ? APP_DEBUG : config('app.debug');

        return view('admin.setup', compact(
            'errors',
            'messages',
            'checks',
            'dbError',
            'appDebug',
            'pending',
            'token',
            'usersExist'
        ));
    }
}
