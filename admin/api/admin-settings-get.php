<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

api_require_admin();

$s = get_merged_settings();
$passSet = !empty($s['smtp']['pass']);
$s['smtp']['pass'] = '';
$s['smtp']['passIsSet'] = $passSet;

api_json_out($s);
