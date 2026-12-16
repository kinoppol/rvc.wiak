<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

spl_autoload_register(function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $path = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    $installUrl = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/') . '/install.php';
    echo '<!doctype html><meta charset="utf-8"><title>ยังไม่ได้ติดตั้ง</title>'
        . '<body style="font-family:sans-serif;max-width:640px;margin:80px auto;text-align:center">'
        . '<h1>ระบบยังไม่ได้ติดตั้ง</h1>'
        . '<p>กรุณาเรียกใช้ตัวติดตั้งก่อนใช้งาน</p>'
        . '<p><a href="' . htmlspecialchars($installUrl) . '">เริ่มการติดตั้ง (install.php)</a></p></body>';
    exit;
}

/** @var array<string,mixed> $config */
$config = require $configFile;

// Open Authenticator (SSO) settings: committed defaults in config/oa.php,
// optionally overridden per-key by an 'oa' block in config/config.php.
$config['oa'] = array_merge(
    require APP_ROOT . '/config/oa.php',
    is_array($config['oa'] ?? null) ? $config['oa'] : []
);

date_default_timezone_set($config['app']['timezone'] ?? 'Asia/Bangkok');

error_reporting(E_ALL);
ini_set('display_errors', !empty($config['app']['debug']) ? '1' : '0');

App\Core\Database::configure($config['db']);
App\Core\Upload::configure($config['upload']);
App\Core\Oa::configure($config['oa']);
// The /admin/update button; set 'self_update' => false in config/config.php to turn it off.
App\Services\SelfUpdate::configure(($config['self_update'] ?? true) !== false);

// No session for CLI scripts (cli/oa-user-sync.php under cron), nor for the
// desktop API: it uses bearer tokens, and each cookie-less poll would otherwise
// leave a new session file behind. The public update feed is the same.
$sessionless = str_starts_with(App\Core\Request::path(), '/api/desktop/')
    || str_starts_with(App\Core\Request::path(), '/desktop/updates/');
if (PHP_SAPI !== 'cli' && !$sessionless) {
    session_name('rvcwiak_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/') ?: '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}
