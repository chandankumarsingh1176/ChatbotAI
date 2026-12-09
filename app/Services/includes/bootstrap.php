<?php

declare(strict_types=1);

/**
 * Single entry point every page and endpoint includes first.
 * Loads configuration, class autoloading, error handling and the timezone. Opens no database connection by itself.
 */

if (defined('APP_ROOT')) {
    return;
}

define('APP_ROOT', dirname(__DIR__));
define('LOGS_DIR', APP_ROOT . '/logs/');
define('CACHE_DIR', APP_ROOT . '/cache/');

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('PHP 8.1 or newer is required.');
}

spl_autoload_register(static function (string $class): void {
    $file = __DIR__ . '/classes/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

Env::load(APP_ROOT);

define('APP_DEBUG', Env::bool('APP_DEBUG', false));

foreach ([LOGS_DIR, CACHE_DIR] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
}

@date_default_timezone_set((string) Env::get('APP_TIMEZONE', 'UTC'));

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', LOGS_DIR . 'php-error.log');

set_exception_handler(static function (Throwable $e): void {
    Util::log(get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'error.log');
    if (!headers_sent()) {
        http_response_code(500);
    }
    $isApi = defined('API_MODE');
    if ($isApi) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'reply' => 'Something went wrong. Please try again.', 'suggestions' => []]);
    } else {
        echo APP_DEBUG ? '<pre>' . Util::e((string) $e) . '</pre>' : 'Something went wrong. Please try again later.';
    }
});

header_remove('X-Powered-By');
