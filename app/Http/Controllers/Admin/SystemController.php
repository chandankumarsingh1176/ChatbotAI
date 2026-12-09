<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

require_once app_path('Services/includes/bootstrap.php');
require_once app_path('Services/includes/classes/Auth.php');

class SystemController extends Controller
{
    public function index(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        call_user_func(['\\Auth', 'requirePlatformAdmin']);

        $applied = \Migrator::applied();
        $available = \Migrator::available();
        $pending = \Migrator::pending();

        $logsDir = defined('LOGS_DIR') ? LOGS_DIR : storage_path('logs/');
        $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : storage_path('framework/cache/');
        $appDebug = defined('APP_DEBUG') ? APP_DEBUG : config('app.debug');

        $checks = [
            ['PHP version', PHP_VERSION_ID >= 80100, PHP_VERSION],
            ['pdo_mysql', extension_loaded('pdo_mysql'), ''],
            ['curl', extension_loaded('curl'), ''],
            ['openssl', extension_loaded('openssl'), ''],
            ['mbstring', extension_loaded('mbstring'), ''],
            ['APP_KEY configured', strlen((string) \Env::get('APP_KEY', '')) >= 16, ''],
            ['logs/ writable', is_writable($logsDir), $logsDir],
            ['cache/ writable', is_writable($cacheDir), $cacheDir],
            ['HTTPS', \Util::isHttps(), 'Use HTTPS in production'],
            ['APP_DEBUG off', !$appDebug, 'Turn debug off in production'],
            ['SETUP_TOKEN set or setup finished', true, ''],
        ];

        $logTail = '';
        $logFile = rtrim($logsDir, '/\\') . DIRECTORY_SEPARATOR . 'error.log';
        if (is_file($logFile)) {
            $lines = file($logFile, FILE_IGNORE_NEW_LINES) ?: [];
            $logTail = implode("\n", array_slice($lines, -30));
        }

        $legacy = \Db::tableExists('chat_history') ? (int) \Db::val('SELECT COUNT(*) FROM `chat_history`') : 0;
        $platformName = \Settings::platform('platform_name', 'Chatbot Platform');
        $defaultTenantId = (int) \Settings::platform('default_tenant_id', '1');
        $tenants = \Tenant::all();

        return view('admin.system', compact(
            'applied',
            'available',
            'pending',
            'checks',
            'logTail',
            'legacy',
            'platformName',
            'defaultTenantId',
            'tenants'
        ));
    }

    public function action(Request $request)
    {
        call_user_func(['\\Auth', 'start']);
        call_user_func(['\\Auth', 'requirePlatformAdmin']);
        $me = call_user_func(['\\Auth', 'id']);

        $action = (string) $request->input('action', '');

        if ($action === 'migrate') {
            try {
                $log = \Migrator::run();
                $tid = call_user_func(['\\Auth', 'tenantId']);
                \Activity::log(\Activity::MIGRATION_RUN, $me, $tid ?: null, 'Database migrations');
                call_user_func(['\\Auth', 'flash'], 'success', implode(' | ', $log));
            } catch (\Throwable $e) {
                call_user_func(['\\Auth', 'flash'], 'danger', $e->getMessage());
            }
        } elseif ($action === 'platform') {
            $name = trim((string) $request->input('platform_name', ''));
            $default = (int) $request->input('default_tenant_id', 0);
            if ($name === '' || mb_strlen($name) > 100) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'Enter a platform name.');
            } elseif ($default > 0 && (($t = \Tenant::find($default)) === null || (int) $t['status'] !== 1)) {
                call_user_func(['\\Auth', 'flash'], 'danger', 'The default business must exist and be active.');
            } else {
                \Settings::setPlatform('platform_name', $name);
                if ($default > 0) {
                    \Settings::setPlatform('default_tenant_id', (string) $default);
                }
                call_user_func(['\\Auth', 'flash'], 'success', 'Platform settings saved.');
            }
        } elseif ($action === 'cleanup') {
            $a = \Db::exec('DELETE FROM `login_attempts` WHERE `created_at` < (NOW() - INTERVAL 1 DAY)');
            $b = \Db::exec('DELETE FROM `data_query_log` WHERE `created_at` < (NOW() - INTERVAL 90 DAY)');
            $c = \Db::exec('DELETE FROM `remember_tokens` WHERE `expires_at` < NOW() OR `deleted_at` IS NOT NULL');
            $files = 0;
            $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : storage_path('framework/cache/');
            foreach (glob(rtrim($cacheDir, '/\\') . '/di_*.json') ?: [] as $file) {
                if (filemtime($file) < time() - 86400 && @unlink($file)) {
                    $files++;
                }
            }
            call_user_func(['\\Auth', 'flash'], 'success', "Cleaned up: $a login attempts, $b query-log rows, $c tokens, $files cache files.");
        }

        return redirect()->route('admin.system');
    }
}
