<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

api_require_admin();

$rows = db_list_inquiries();
$out = [];
foreach ($rows as $r) {
    try {
        $items = json_decode($r['items_json'] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        $items = [];
    }
    unset($r['items_json']);
    $r['items'] = is_array($items) ? $items : [];
    $formBundle = [];
    if (!empty($r['form_json'])) {
        try {
            $fb = json_decode((string) $r['form_json'], true, 512, JSON_THROW_ON_ERROR);
            $formBundle = is_array($fb) ? $fb : [];
        } catch (Throwable) {
            $formBundle = [];
        }
    }
    unset($r['form_json']);
    $r['form'] = $formBundle;
    $out[] = $r;
}

api_json_out($out);
