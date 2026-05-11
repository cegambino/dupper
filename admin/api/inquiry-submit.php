<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

if (!api_rate_check('inquiry_' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 30, 900)) {
    api_json_out(['error' => 'Zu viele Anfragen. Bitte später erneut.'], 429);
}

$body = api_json_body();

$company = trim((string) ($body['company'] ?? $body['firma'] ?? ''));
$email = trim((string) ($body['email'] ?? ''));
$phone = trim((string) ($body['phone'] ?? $body['telefon'] ?? ''));
$itemsIn = $body['items'] ?? [];

$formFields = $body['form'] ?? [];
if (!is_array($formFields)) {
    $formFields = [];
}
$totalsIn = $body['totals'] ?? [];
if (!is_array($totalsIn)) {
    $totalsIn = [];
}

if ($company === '' || $email === '') {
    api_json_out(['error' => 'Firma und E-Mail sind Pflichtfelder.'], 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    api_json_out(['error' => 'Ungültige E-Mail-Adresse.'], 400);
}

/** Akzeptiert JSON-Zahlen (12.34) und deutsche Strings optional. */
function inquiry_parse_unit_price(mixed $raw): ?float
{
    if ($raw === null || $raw === '') {
        return null;
    }
    if (is_int($raw) || is_float($raw)) {
        $n = (float) $raw;

        return is_finite($n) && $n >= 0 ? round($n, 2) : null;
    }
    if (!is_string($raw)) {
        return null;
    }
    $s = trim($raw);
    if ($s === '') {
        return null;
    }
    $s = str_replace([' ', "\xc2\xa0"], '', $s);
    if (str_contains($s, ',') && !str_contains($s, '.')) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    } elseif (str_contains($s, ',') && str_contains($s, '.')) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    if (!is_numeric($s)) {
        return null;
    }
    $n = (float) $s;

    return is_finite($n) && $n >= 0 ? round($n, 2) : null;
}

$clean = [];
if (is_array($itemsIn)) {
    foreach ($itemsIn as $it) {
        if (!is_array($it)) {
            continue;
        }
        $article = trim((string) ($it['article'] ?? ''));
        $qty = (int) ($it['qty'] ?? 0);
        if ($article === '' || $qty < 1) {
            continue;
        }
        $row = ['article' => $article, 'qty' => $qty];
        $pid = trim((string) ($it['productId'] ?? ''));
        if ($pid !== '') {
            $row['productId'] = $pid;
        }
        $up = inquiry_parse_unit_price($it['unitPrice'] ?? null);
        if ($up !== null && $up > 0) {
            $row['unitPrice'] = $up;
            $row['lineTotal'] = round($up * $qty, 2);
        }
        $clean[] = $row;
    }
}

if ($clean === []) {
    api_json_out(['error' => 'Mindestens eine Position mit Artikel und Stückzahl angeben.'], 400);
}

$formBundle = [
    'fields' => $formFields,
    'totals' => $totalsIn,
];

try {
    $id = db_create_inquiry($company, $email, $phone, $clean, $formBundle);
} catch (Throwable) {
    api_json_out(['error' => 'Speichern fehlgeschlagen.'], 500);
}

$inquiry = [
    'company' => $company,
    'email' => $email,
    'phone' => $phone,
    'items' => $clean,
    'form' => $formBundle,
];

$settings = get_merged_settings();
try {
    $html = confirmation_email_html($inquiry, $settings);
    $subj = $settings['confirmationSubject'] ?: 'Ihre Anfrage ist eingegangen';
    insolvenz_send_mail($settings, $email, $subj, $html);
    db_mark_confirmation($id, true, null);
} catch (Throwable $e) {
    db_mark_confirmation($id, false, $e->getMessage());
}

api_json_out(['ok' => true, 'id' => $id, 'confirmationAttempted' => true]);
