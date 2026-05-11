<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

api_require_admin();

$body = api_json_body();
$current = get_merged_settings();

$next = [
    'smtp' => array_merge($current['smtp'], $body['smtp'] ?? []),
    'bank' => array_merge($current['bank'], $body['bank'] ?? []),
    'company' => array_merge($current['company'], $body['company'] ?? []),
    'confirmationSubject' => $body['confirmationSubject'] ?? $current['confirmationSubject'],
    'confirmationBodyHtml' => $body['confirmationBodyHtml'] ?? $current['confirmationBodyHtml'],
    'invoiceSubject' => $body['invoiceSubject'] ?? $current['invoiceSubject'],
    'invoiceIntroHtml' => $body['invoiceIntroHtml'] ?? $current['invoiceIntroHtml'],
    'invoicePrefix' => $body['invoicePrefix'] ?? $current['invoicePrefix'],
    'invoiceNextNumber' => $body['invoiceNextNumber'] ?? $current['invoiceNextNumber'],
];

$newPass = $body['smtp']['pass'] ?? null;
if ($newPass === null || $newPass === '') {
    $next['smtp']['pass'] = $current['smtp']['pass'];
} else {
    $next['smtp']['pass'] = (string) $newPass;
}

$next['smtp']['from'] = trim((string) ($next['smtp']['user'] ?? ''));
$next['smtp']['fromName'] = trim(preg_replace('/\s+/', ' ', str_replace(["\r", "\n"], ' ', (string) ($next['smtp']['fromName'] ?? ''))));

db_save_settings($next);

$safe = $next;
$safe['smtp']['pass'] = '';
$safe['smtp']['passIsSet'] = !empty($next['smtp']['pass']);

api_json_out(['ok' => true, 'settings' => $safe]);
