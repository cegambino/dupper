<?php

declare(strict_types=1);

function default_settings(): array
{
    return [
        'smtp' => [
            'host' => '',
            'port' => '587',
            'secure' => false,
            'user' => '',
            'pass' => '',
            'fromName' => '',
            'disableSslVerify' => false,
        ],
        'bank' => [
            'accountHolder' => '',
            'iban' => '',
            'bic' => '',
            'bankName' => '',
        ],
        'company' => [
            'name' => 'Kristian Dupper Rechtsanwaltsgesellschaft mbH & Co. KG',
            'street' => 'Unter den Linden 21',
            'zip' => '10117',
            'city' => 'Berlin',
            'email' => 'info@kristian-dupper-ra.de',
            'phone' => '',
            'taxId' => '',
            'vatId' => '',
        ],
        'confirmationSubject' => 'Eingangsbestätigung – Ihre Anfrage',
        'confirmationBodyHtml' => '<p>Sehr geehrte Damen und Herren,</p><p>wir bestätigen den Eingang Ihrer Anfrage mit dem Inhalt der unten aufgeführten Angaben. Die Mitteilung dient der lückenlosen Dokumentation des fristwahrenden bzw. ordnungsgemäßen Eingangs bei uns.</p><p>Die weitere Bearbeitung erfolgt unter Berücksichtigung des mitgeteilten Sachverhalts. Über den Fortgang der Angelegenheit werden wir uns mit Ihnen in Verbindung setzen, soweit dies erforderlich ist.</p><p>Rückfragen zu diesem Schreiben beantworten wir gern unter den angegebenen Kontaktdaten.</p><p>Mit freundlichen Grüßen</p>',
        'invoiceSubject' => 'Rechnung',
        'invoiceIntroHtml' => '<p>Sehr geehrte Damen und Herren,</p><p>wir stellen Ihnen nachstehend die Rechnung für die zugrunde liegenden Leistungen in Übersicht dar. Den ausgewiesenen Betrag bitten wir unter Angabe der Rechnungsnummer als Verwendungszweck fristgerecht auf das benannte Konto zu überweisen.</p><p>Soweit Sie Rückfragen zur Abrechnung oder zu den Zahlungsmodalitäten haben, stehen wir Ihnen unter den genannten Kontaktdaten zur Verfügung.</p><p>Mit freundlichen Grüßen</p>',
        'invoicePrefix' => 'RE',
        'invoiceNextNumber' => 1,
    ];
}

function merge_settings(array $stored): array
{
    $d = default_settings();
    $smtp = array_merge($d['smtp'], $stored['smtp'] ?? []);
    $smtp['from'] = trim((string) ($smtp['user'] ?? ''));
    $bank = array_merge($d['bank'], $stored['bank'] ?? []);
    $company = array_merge($d['company'], $stored['company'] ?? []);
    return [
        'smtp' => $smtp,
        'bank' => $bank,
        'company' => $company,
        'confirmationSubject' => $stored['confirmationSubject'] ?? $d['confirmationSubject'],
        'confirmationBodyHtml' => $stored['confirmationBodyHtml'] ?? $d['confirmationBodyHtml'],
        'invoiceSubject' => $stored['invoiceSubject'] ?? $d['invoiceSubject'],
        'invoiceIntroHtml' => $stored['invoiceIntroHtml'] ?? $d['invoiceIntroHtml'],
        'invoicePrefix' => $stored['invoicePrefix'] ?? $d['invoicePrefix'],
        'invoiceNextNumber' => $stored['invoiceNextNumber'] ?? $d['invoiceNextNumber'],
    ];
}

function get_merged_settings(): array
{
    return merge_settings(db_get_settings_raw());
}

function format_invoice_number(array $settings): string
{
    $n = isset($settings['invoiceNextNumber']) ? (int) $settings['invoiceNextNumber'] : 1;
    if ($n < 1) {
        $n = 1;
    }
    $prefix = $settings['invoicePrefix'] ?? 'RE';
    return $prefix . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
}
