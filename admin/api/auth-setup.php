<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

if (db_get_admin_hash() !== null) {
    api_json_out(['error' => 'Passwort wurde bereits gesetzt.'], 400);
}

$body = api_json_body();
$password = (string) ($body['password'] ?? '');
if (strlen($password) < 8) {
    api_json_out(['error' => 'Passwort mindestens 8 Zeichen.'], 400);
}

if (!api_rate_check('auth_setup_' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 20, 900)) {
    api_json_out(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
}

$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
db_set_admin_password_hash($hash);
$_SESSION['admin'] = true;
session_regenerate_id(true);

api_json_out(['ok' => true]);
