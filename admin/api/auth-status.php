<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

$hash = db_get_admin_hash();
$boot = $_ENV['ADMIN_BOOT_PASSWORD'] ?? '';

api_json_out([
    'needsSetup' => $hash === null && $boot === '',
    'canUseBootPassword' => $boot !== '',
    'loggedIn' => !empty($_SESSION['admin']),
]);
