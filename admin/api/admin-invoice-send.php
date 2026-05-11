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

$row = db_get_inquiry($id);
if ($row === null) {
    api_json_out(['error' => 'Anfrage nicht gefunden.'], 404);
}

if (!empty($row['invoice_sent'])) {
    api_json_out(['error' => 'Rechnung wurde bereits gesendet.'], 400);
}

try {
    $items = json_decode($row['items_json'] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
} catch (Throwable) {
    $items = [];
}

$inquiry = [
    'company' => $row['company'],
    'email' => $row['email'],
    'phone' => $row['phone'] ?? '',
    'items' => is_array($items) ? $items : [],
];

$settings = get_merged_settings();
$invoiceNo = format_invoice_number($settings);
$note = trim((string) ($body['note'] ?? ''));
$totalAmount = trim((string) ($body['totalAmount'] ?? ''));

if ($totalAmount === '') {
    $sum = mt_sum_items_eur($inquiry['items']);
    if ($sum !== null && $sum > 0) {
        $totalAmount = mt_format_eur_de($sum);
    }
}

try {
    $html = invoice_email_html($inquiry, $settings, $invoiceNo, [
        'note' => $note,
        'totalAmount' => $totalAmount,
    ]);
    $subj = ($settings['invoiceSubject'] ?: 'Rechnung') . ' ' . $invoiceNo;
    insolvenz_send_mail($settings, $inquiry['email'], $subj, $html);
    db_advance_invoice_counter();
    db_mark_invoice_sent($id, $invoiceNo, true, null);
    api_json_out(['ok' => true, 'invoiceNumber' => $invoiceNo]);
} catch (Throwable $e) {
    db_mark_invoice_sent($id, null, false, $e->getMessage());
    api_json_out(['error' => $e->getMessage() ?: 'Versand fehlgeschlagen.'], 500);
}
