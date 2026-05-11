<?php

declare(strict_types=1);

/** Basis dieses Portals: Formular, Admin, API, Daten, vendor, .env */
if (!defined('APP_PATH')) {
    define('APP_PATH', dirname(__DIR__));
}
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', APP_PATH);
}

$envFile = APP_PATH . DIRECTORY_SEPARATOR . '.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\"'");
        $_ENV[$k] = $v;
        putenv("$k=$v");
    }
}

session_name('insolvenz_sid');
$secure = ($_ENV['APP_ENV'] ?? '') === 'production';
session_set_cookie_params([
    'lifetime' => 7 * 24 * 60 * 60,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once APP_PATH . '/includes/db.php';
require_once APP_PATH . '/includes/settings.php';
require_once APP_PATH . '/includes/mail_templates.php';
require_once APP_PATH . '/includes/mailer.php';
