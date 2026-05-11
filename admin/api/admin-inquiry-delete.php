<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

api_require_admin();

$body = api_json_body();
$id = (int) ($body['id'] ?? 0);
if ($id < 1) {
    api_json_out(['error' => 'Ungültige Anfrage.'], 400);
}

if (!db_delete_inquiry($id)) {
    api_json_out(['error' => 'Anfrage nicht gefunden.'], 404);
}

api_json_out(['ok' => true]);
