<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

if (!api_rate_check('auth_login_' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 40, 900)) {
    api_json_out(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
}

$body = api_json_body();
$password = (string) ($body['password'] ?? '');
$hash = db_get_admin_hash();
$boot = $_ENV['ADMIN_BOOT_PASSWORD'] ?? '';

if ($hash === null) {
    if ($boot !== '' && hash_equals($boot, $password)) {
        $h = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        db_set_admin_password_hash($h);
        $_SESSION['admin'] = true;
        session_regenerate_id(true);
        api_json_out(['ok' => true, 'message' => 'Erstes Passwort gespeichert.']);
    }
    api_json_out(['error' => 'Bitte zuerst Passwort unter /admin/ festlegen.'], 400);
}

if (!password_verify($password, $hash)) {
    api_json_out(['error' => 'Anmeldung fehlgeschlagen.'], 401);
}

$_SESSION['admin'] = true;
session_regenerate_id(true);
api_json_out(['ok' => true]);
