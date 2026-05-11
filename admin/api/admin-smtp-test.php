<?php

declare(strict_types=1);

require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json_out(['error' => 'Method not allowed'], 405);
}

api_require_admin();

$body = api_json_body();
$current = get_merged_settings();
$smtpForm = is_array($body['smtp'] ?? null) ? $body['smtp'] : [];

$smtp = array_merge($current['smtp'], $smtpForm);
if (!array_key_exists('pass', $smtpForm) || $smtpForm['pass'] === null || $smtpForm['pass'] === '') {
    $smtp['pass'] = $current['smtp']['pass'];
} else {
    $smtp['pass'] = (string) $smtpForm['pass'];
}

if (array_key_exists('disableSslVerify', $smtpForm)) {
    $smtp['disableSslVerify'] = filter_var($smtpForm['disableSslVerify'], FILTER_VALIDATE_BOOLEAN);
}

$testSettings = array_merge($current, ['smtp' => $smtp]);

$to = trim((string) ($body['testEmail'] ?? ''));
if ($to === '') {
    $to = trim((string) ($current['company']['email'] ?? ''));
}
if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    api_json_out(['error' => 'Bitte eine gültige Test-E-Mail angeben (Feld unten oder Firmen-E-Mail).'], 400);
}

try {
    insolvenz_send_mail(
        $testSettings,
        $to,
        'SMTP-Test (Insolvenz-Portal)',
        '<p>Die SMTP-Verbindung war erfolgreich. Dies ist eine Testnachricht aus dem Admin-Dashboard.</p>'
    );
    api_json_out(['ok' => true, 'message' => 'Test-E-Mail wurde gesendet.']);
} catch (Throwable $e) {
    api_json_out(['error' => $e->getMessage() ?: 'SMTP-Test fehlgeschlagen.'], 500);
}
