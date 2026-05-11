<?php

declare(strict_types=1);

function mt_escape(string|null $s): string
{
    if ($s === null) {
        return '';
    }
    return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function mt_letter_date_de(): string
{
    $d = new DateTimeImmutable('now');
    $n = (int) $d->format('n');
    $months = [
        1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April', 5 => 'Mai', 6 => 'Juni',
        7 => 'Juli', 8 => 'August', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember',
    ];
    return (int) $d->format('j') . '. ' . ($months[$n] ?? $d->format('m')) . ' ' . $d->format('Y');
}

/** Aktuelles Datum im Fließtext (jeweils Zeitpunkt des Versands). */
function mt_body_date_line(string $label): string
{
    $d = mt_escape(mt_letter_date_de());

    return '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;margin:0 0 20px;">'
        . '<tr><td style="padding:0 0 10px;border-bottom:1px solid #d4d4d4;font-family:Georgia,\'Times New Roman\',Times,serif;font-size:13px;line-height:1.5;color:#333;">'
        . '<span style="color:#555;">' . mt_escape($label) . '</span> '
        . '<strong style="color:#0a0a0a;font-weight:700;">' . $d . '</strong>'
        . '</td></tr></table>';
}

/** Inline styles for admin-provided HTML fragments — Anwaltsschriftstück, Serif. */
function mt_rich_block(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }
    return '<div style="margin:0 0 22px;font-family:Georgia,\'Times New Roman\',Times,serif;font-size:15px;line-height:1.7;color:#1a1a1a;text-align:left;word-wrap:break-word;overflow-wrap:break-word;">' . $html . '</div>';
}

function mt_company_footer_html(array $c): string
{
    $lines = [];
    $name = trim((string) ($c['name'] ?? ''));
    if ($name !== '') {
        $lines[] = '<span style="font-size:13px;font-weight:700;color:#111;">' . mt_escape($name) . '</span>';
    }
    $street = trim((string) ($c['street'] ?? ''));
    $zipCity = trim(trim((string) ($c['zip'] ?? '')) . ' ' . trim((string) ($c['city'] ?? '')));
    $addr = array_filter([$street, $zipCity]);
    if ($addr !== []) {
        $lines[] = '<span style="font-size:12px;color:#404040;line-height:1.5;">' . mt_escape(implode(', ', $addr)) . '</span>';
    }
    $contact = [];
    $em = trim((string) ($c['email'] ?? ''));
    if ($em !== '') {
        $contact[] = 'E-Mail: ' . mt_escape($em);
    }
    $ph = trim((string) ($c['phone'] ?? ''));
    if ($ph !== '') {
        $contact[] = 'Tel.: ' . mt_escape($ph);
    }
    if ($contact !== []) {
        $lines[] = '<span style="font-size:12px;color:#404040;">' . implode(' · ', $contact) . '</span>';
    }
    if ($lines === []) {
        return '';
    }
    return '<p style="margin:0 0 10px;font-size:12px;line-height:1.65;color:#404040;">' . implode('<br />', $lines) . '</p>';
}

/**
 * Kanzlei-Briefkopf: sachlich, ohne Werbe-Optik (kein Farbverlauf).
 */
function mt_email_shell(
    string $documentTitle,
    string $preheader,
    string $headline,
    string|null $subhead,
    string $bodyInnerHtml,
    array $company,
    string $footerNote = ''
): string {
    $pre = mt_escape($preheader);
    $title = mt_escape($documentTitle);
    $hl = mt_escape($headline);
    $brand = mt_escape((string) ($company['name'] ?? 'Kanzlei'));
    $city = trim((string) ($company['city'] ?? ''));
    $dateLine = ($city !== '' ? mt_escape($city) . ', den ' : 'Den ') . mt_escape(mt_letter_date_de());
    $sub = $subhead !== null && $subhead !== ''
        ? '<p style="margin:12px 0 0;font-family:Georgia,\'Times New Roman\',Times,serif;font-size:13px;line-height:1.5;color:#333;font-weight:400;">' . $subhead . '</p>'
        : '';
    $footerCompany = mt_company_footer_html($company);
    $note = $footerNote !== ''
        ? '<p style="margin:14px 0 0;font-size:10px;line-height:1.5;color:#737373;border-top:1px solid #d9d9d9;padding-top:12px;">' . mt_escape($footerNote) . '</p>'
        : '';

    return '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">'
        . '<html xmlns="http://www.w3.org/1999/xhtml" lang="de">'
        . '<head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0" />'
        . '<meta name="x-apple-disable-message-reformatting" />'
        . '<title>' . $title . '</title>'
        . '<style type="text/css">'
        . 'img{border:0;height:auto;line-height:100%;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic;}'
        . '@media only screen and (max-width:600px){.mt-email-header-pad{padding-left:18px!important;padding-right:18px!important;padding-top:20px!important;padding-bottom:14px!important;}'
        . '.mt-email-body-pad{padding-left:18px!important;padding-right:18px!important;padding-top:6px!important;padding-bottom:26px!important;}'
        . '.mt-email-footer-pad{padding-left:18px!important;padding-right:18px!important;}}'
        . '</style>'
        . '</head>'
        . '<body style="margin:0;padding:0;background-color:#e8e6e3;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">'
        . '<span style="display:none !important;visibility:hidden;mso-hide:all;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;">' . $pre . '</span>'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#e8e6e3;">'
        . '<tr><td align="center" style="padding:28px 14px;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:620px;background-color:#ffffff;border:1px solid #c9c9c9;">'
        . '<tr><td class="mt-email-header-pad" style="padding:28px 36px 18px;font-family:Georgia,\'Times New Roman\',Times,serif;">'
        . '<p style="margin:0;font-size:15px;font-weight:700;letter-spacing:0.02em;color:#0a0a0a;line-height:1.35;">' . $brand . '</p>'
        . '<p style="margin:10px 0 0;font-size:12px;color:#404040;">' . $dateLine . '</p>'
        . '<div style="margin:18px 0 0;border-top:2px solid #0a0a0a;font-size:0;line-height:0;">&nbsp;</div>'
        . '<h1 style="margin:16px 0 0;font-size:17px;font-weight:700;color:#0a0a0a;line-height:1.35;letter-spacing:0.01em;">' . $hl . '</h1>'
        . $sub
        . '</td></tr>'
        . '<tr><td class="mt-email-body-pad" style="padding:6px 36px 32px;font-family:Georgia,\'Times New Roman\',Times,serif;font-size:15px;line-height:1.65;color:#1a1a1a;">'
        . $bodyInnerHtml
        . '</td></tr>'
        . '<tr><td class="mt-email-footer-pad" style="padding:20px 36px 26px;background-color:#f5f4f2;border-top:1px solid #d4d4d4;font-family:Georgia,\'Times New Roman\',Times,serif;">'
        . $footerCompany
        . '<p style="margin:12px 0 0;font-size:10px;line-height:1.55;color:#666;">Diese Nachricht ist ausschließlich für die genannte Adressatin / den genannten Adressaten bestimmt. Unbefugte Weitergabe oder Nutzung ist nicht gestattet.</p>'
        . $note
        . '</td></tr>'
        . '</table>'
        . '<p style="margin:14px 0 0;font-family:Georgia,Times,serif;font-size:10px;color:#6b6b6b;text-align:center;max-width:620px;line-height:1.45;">'
        . 'Bei sachlichen Rückfragen wenden Sie sich bitte an die oben genannten Kontaktdaten oder antworten Sie auf diese E-Mail.'
        . '</p>'
        . '</td></tr></table>'
        . '</body></html>';
}

function mt_section_title(string $label): string
{
    return '<p style="margin:26px 0 10px;font-size:12px;font-weight:700;color:#111;font-family:Georgia,\'Times New Roman\',Times,serif;letter-spacing:0.04em;">' . mt_escape($label) . '</p>';
}

/** Einspaltig (Label über Wert) — lesbar auf schmalen Displays, kein gequetschter zweispaltiger Text. */
function mt_detail_row(string $label, string $value): string
{
    return '<tr><td style="padding:10px 0;border-bottom:1px solid #e5e5e5;font-family:Georgia,Times,serif;vertical-align:top;">'
        . '<p style="margin:0 0 5px;font-size:11px;font-weight:700;color:#555;letter-spacing:0.03em;">' . mt_escape($label) . '</p>'
        . '<p style="margin:0;font-size:14px;line-height:1.5;color:#0a0a0a;word-wrap:break-word;overflow-wrap:break-word;-ms-word-break:break-word;">' . $value . '</p>'
        . '</td></tr>';
}

function mt_format_eur_de(float $n): string
{
    return number_format($n, 2, ',', '.') . ' EUR';
}

/** Summe aus gespeicherten Positionen (lineTotal bevorzugt). */
function mt_sum_items_eur(array $items): ?float
{
    $sum = 0.0;
    $any = false;
    foreach ($items as $it) {
        if (!is_array($it)) {
            continue;
        }
        if (isset($it['lineTotal']) && is_numeric($it['lineTotal'])) {
            $sum += (float) $it['lineTotal'];
            $any = true;

            continue;
        }
        $up = $it['unitPrice'] ?? null;
        $q = (int) ($it['qty'] ?? 0);
        if (is_numeric($up) && $q > 0) {
            $sum += (float) $up * $q;
            $any = true;
        }
    }

    return $any ? round($sum, 2) : null;
}

/**
 * Positionen für E-Mail: gestapeltes Layout (keine schmalen Tabellenspalten auf Mobilgeräten).
 * Beträge jeweils netto wie im Katalog.
 */
function mt_render_items_table(array $items): string
{
    $showPrices = false;
    foreach ($items as $it) {
        if (!is_array($it)) {
            continue;
        }
        if (isset($it['unitPrice']) && is_numeric($it['unitPrice']) && (float) $it['unitPrice'] > 0) {
            $showPrices = true;
            break;
        }
        if (isset($it['lineTotal']) && is_numeric($it['lineTotal']) && (float) $it['lineTotal'] > 0) {
            $showPrices = true;
            break;
        }
    }

    $cellText = 'font-size:15px;line-height:1.45;color:#111;font-family:Georgia,Times,serif;word-wrap:break-word;overflow-wrap:break-word;-ms-word-break:break-word;';
    $metaText = 'margin:8px 0 0;font-size:13px;line-height:1.65;color:#333;font-family:Georgia,Times,serif;word-wrap:break-word;';

    $blocks = '';
    foreach ($items as $it) {
        if (!is_array($it)) {
            continue;
        }
        $a = mt_escape((string) ($it['article'] ?? ''));
        $q = mt_escape((string) ($it['qty'] ?? ''));
        if ($showPrices) {
            $up = isset($it['unitPrice']) && is_numeric($it['unitPrice']) ? (float) $it['unitPrice'] : null;
            $lt = isset($it['lineTotal']) && is_numeric($it['lineTotal']) ? (float) $it['lineTotal'] : null;
            if ($lt === null && $up !== null && $up > 0) {
                $qtyN = (int) ($it['qty'] ?? 0);
                $lt = $qtyN > 0 ? round($up * $qtyN, 2) : null;
            }
            $upCell = $up !== null && $up > 0 ? mt_escape(mt_format_eur_de($up)) : '—';
            $ltCell = $lt !== null && $lt > 0 ? mt_escape(mt_format_eur_de($lt)) : '—';
            $pid = isset($it['productId']) ? trim((string) $it['productId']) : '';
            $pidHtml = $pid !== '' ? '<span style="display:block;margin-top:6px;font-size:12px;color:#666;">Art.-Nr.: ' . mt_escape($pid) . '</span>' : '';
            $blocks .= '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="width:100%;max-width:100%;border-collapse:collapse;border-bottom:1px solid #dedede;">'
                . '<tr><td style="padding:14px 12px 6px;' . $cellText . '">' . $a . $pidHtml . '</td></tr>'
                . '<tr><td style="padding:0 12px 14px;' . $metaText . '">'
                . '<strong style="color:#222;">Menge:</strong> ' . $q . '<br />'
                . '<strong style="color:#222;">Einzelpreis (netto):</strong> ' . $upCell . '<br />'
                . '<strong style="color:#222;">Zeilensumme (netto):</strong> ' . $ltCell
                . '</td></tr></table>';
        } else {
            $blocks .= '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="width:100%;max-width:100%;border-collapse:collapse;border-bottom:1px solid #dedede;">'
                . '<tr><td style="padding:14px 12px 6px;' . $cellText . '">' . $a . '</td></tr>'
                . '<tr><td style="padding:0 12px 14px;' . $metaText . '"><strong style="color:#222;">Menge:</strong> ' . $q . '</td></tr></table>';
        }
    }
    if ($blocks === '') {
        $blocks = '<p style="margin:0;padding:14px 12px;font-size:14px;color:#666;font-family:Georgia,Times,serif;border:1px solid #bfbfbf;">Es sind keine Positionen verzeichnet.</p>';
    }

    $sumBlock = '';
    if ($showPrices) {
        $sum = mt_sum_items_eur($items);
        if ($sum !== null && $sum > 0) {
            $sumBlock = '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="width:100%;max-width:100%;border-collapse:collapse;background-color:#f7f6f4;border:1px solid #bfbfbf;border-top:none;">'
                . '<tr><td style="padding:14px 12px;font-size:14px;font-weight:700;color:#0a0a0a;font-family:Georgia,Times,serif;text-align:left;line-height:1.5;word-wrap:break-word;">Summe (netto): ' . mt_escape(mt_format_eur_de($sum)) . '</td></tr>'
                . '</table>';
        }
    }

    return '<div style="border:1px solid #bfbfbf;">' . $blocks . $sumBlock . '</div>';
}

function mt_bank_box(array $b): string
{
    $parts = [];
    if (!empty($b['accountHolder'])) {
        $parts[] = '<span style="color:#555;font-size:12px;">Kontoinhaber</span><br /><span style="font-size:14px;color:#0a0a0a;font-weight:600;font-family:Georgia,Times,serif;">' . mt_escape((string) $b['accountHolder']) . '</span>';
    }
    if (!empty($b['iban'])) {
        $parts[] = '<span style="color:#555;font-size:12px;">IBAN</span><br /><span style="font-family:Consolas,\'Courier New\',monospace;font-size:14px;color:#0a0a0a;letter-spacing:0.03em;">' . mt_escape((string) $b['iban']) . '</span>';
    }
    if (!empty($b['bic'])) {
        $parts[] = '<span style="color:#555;font-size:12px;">BIC</span><br /><span style="font-family:Consolas,\'Courier New\',monospace;font-size:14px;color:#0a0a0a;">' . mt_escape((string) $b['bic']) . '</span>';
    }
    if (!empty($b['bankName'])) {
        $parts[] = '<span style="color:#555;font-size:12px;">Kreditinstitut</span><br /><span style="font-size:14px;color:#0a0a0a;font-family:Georgia,Times,serif;">' . mt_escape((string) $b['bankName']) . '</span>';
    }
    if ($parts === []) {
        return '<p style="margin:0;font-size:13px;color:#555;font-family:Georgia,Times,serif;">Die Bankverbindung teilen wir Ihnen auf gesondertes Verlangen oder mit der formellen Rechnungsurkunde mit.</p>';
    }
    $inner = implode('<br /><br />', $parts);
    return '<div style="margin:0;padding:16px 18px;background-color:#fafafa;border:1px solid #c9c9c9;border-left:3px solid #0a0a0a;word-wrap:break-word;overflow-wrap:break-word;">' . $inner . '</div>';
}

function mt_inquiry_form_field_label(string $key): string
{
    static $map = [
        'firma' => 'Firma / Unternehmen',
        'rechtsform' => 'Rechtsform',
        'ustid' => 'USt-IdNr.',
        'hrb' => 'Handelsregister-Nr.',
        'strasse' => 'Straße',
        'hausnr' => 'Hausnummer',
        'plz' => 'PLZ',
        'ort' => 'Ort',
        'land' => 'Land',
        'anrede' => 'Anrede',
        'vorname' => 'Vorname',
        'nachname' => 'Nachname',
        'position' => 'Position / Funktion',
        'email' => 'E-Mail',
        'telefon' => 'Telefon',
        'versand' => 'Abholung / Lieferung',
        'liefer-firma' => 'Lieferung: Firma / Empfänger',
        'liefer-strasse' => 'Lieferung: Straße',
        'liefer-hausnr' => 'Lieferung: Hausnummer',
        'liefer-plz' => 'Lieferung: PLZ',
        'liefer-ort' => 'Lieferung: Ort',
        'liefer-land' => 'Lieferung: Land',
        'nachricht' => 'Ihre Nachricht',
        'consent' => 'Datenschutz-Zustimmung',
        'consent-agb' => 'AGB / Unternehmerstatus',
    ];

    return $map[$key] ?? $key;
}

/** Formular- und Summenblock für Bestätigung & interne Doku. */
function mt_inquiry_form_bundle_html(?array $bundle): string
{
    if ($bundle === null || $bundle === []) {
        return '';
    }
    $fields = $bundle['fields'] ?? [];
    if (!is_array($fields)) {
        $fields = [];
    }
    $totals = $bundle['totals'] ?? [];
    if (!is_array($totals)) {
        $totals = [];
    }

    $rows = '';
    foreach ($fields as $k => $v) {
        if (!is_string($k) || $k === '') {
            continue;
        }
        $val = is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
        $val = trim($val);
        if ($val === '') {
            continue;
        }
        if ($val === 'on') {
            $val = 'ja';
        }
        $rows .= mt_detail_row(mt_inquiry_form_field_label($k), mt_escape($val));
    }

    $block = '';
    if ($rows !== '') {
        $block .= mt_section_title('Weitere Angaben aus dem Formular')
            . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">' . $rows . '</table>';
    }

    $tRows = '';
    if (isset($totals['positions']) && is_numeric($totals['positions'])) {
        $tRows .= mt_detail_row('Positionen', mt_escape((string) (int) $totals['positions']));
    }
    if (isset($totals['qtyTotal']) && is_numeric($totals['qtyTotal'])) {
        $tRows .= mt_detail_row('Stück gesamt', mt_escape((string) (int) $totals['qtyTotal']));
    }
    foreach (['netto' => 'Summe netto (EUR)', 'mwst' => 'MwSt. 19 % (EUR)', 'brutto' => 'Brutto (EUR)'] as $tk => $label) {
        if (!isset($totals[$tk]) || !is_numeric($totals[$tk])) {
            continue;
        }
        $tRows .= mt_detail_row($label, mt_escape(mt_format_eur_de((float) $totals[$tk])));
    }
    if ($tRows !== '') {
        $block .= mt_section_title('Warenkorb-Summen (indikativ)')
            . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">' . $tRows . '</table>';
    }

    return $block;
}

function confirmation_email_html(array $inquiry, array $settings): string
{
    $c = $settings['company'] ?? [];
    $body = $settings['confirmationBodyHtml']
        ?? '<p>Sehr geehrte Damen und Herren,</p><p>wir bestätigen den Eingang Ihrer Anfrage.</p>';
    $items = $inquiry['items'] ?? [];
    $formBundle = $inquiry['form'] ?? null;
    if (!is_array($formBundle)) {
        $formBundle = null;
    }

    $details = '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">'
        . mt_detail_row('Firma / Name', mt_escape((string) ($inquiry['company'] ?? '')))
        . mt_detail_row('E-Mail', mt_escape((string) ($inquiry['email'] ?? '')))
        . mt_detail_row('Telefon', mt_escape((string) (($inquiry['phone'] ?? '') !== '' ? $inquiry['phone'] : '—')))
        . '</table>';

    $inner = mt_body_date_line('Datum dieser Mitteilung (Versand)')
        . mt_rich_block($body)
        . mt_section_title('Zur Dokumentation Ihrer Angaben')
        . $details
        . mt_inquiry_form_bundle_html($formBundle)
        . mt_section_title('Gegenstand (bestellte Positionen)')
        . mt_render_items_table($items);

    return mt_email_shell(
        'Eingangsbestätigung',
        'Eingangsbestätigung vom ' . mt_letter_date_de() . ': Ihre Anfrage ist bei uns eingegangen.',
        'Eingangsbestätigung',
        'Bezug: Ihre schriftliche Anfrage · Diese E-Mail dient der lückenlosen Dokumentation des Eingangs.',
        $inner,
        $c,
        'Hinweis: Diese Nachricht wurde technisch erzeugt und ersetzt keine rechtsgeschäftliche Willenserklärung. Rechtlich verbindliche Erklärungen erfolgen nur in der von uns gewählten Form.'
    );
}

function invoice_email_html(array $inquiry, array $settings, string $invoiceNo, array $options = []): string
{
    $c = $settings['company'] ?? [];
    $b = $settings['bank'] ?? [];
    $intro = $settings['invoiceIntroHtml']
        ?? '<p>Sehr geehrte Damen und Herren,</p><p>wir übersenden Ihnen hiermit die Rechnungsinformationen.</p>';
    $note = (string) ($options['note'] ?? '');
    $totalAmount = (string) ($options['totalAmount'] ?? '');

    $subhead = 'Rechnungs-Nr. <strong style="color:#0a0a0a;font-weight:700;">' . mt_escape($invoiceNo) . '</strong>';

    $totalBox = '';
    if ($totalAmount !== '') {
        $totalBox = '<div style="margin:22px 0 0;padding:14px 18px;background-color:#fafafa;border:1px solid #bfbfbf;text-align:left;word-wrap:break-word;overflow-wrap:break-word;">'
            . '<span style="font-size:11px;color:#555;text-transform:uppercase;letter-spacing:0.08em;font-family:Georgia,Times,serif;">Rechnungsbetrag (brutto)</span><br />'
            . '<span style="display:inline-block;margin-top:6px;font-size:20px;font-weight:700;color:#0a0a0a;letter-spacing:-0.02em;font-family:Georgia,Times,serif;line-height:1.25;">' . mt_escape($totalAmount) . '</span>'
            . '</div>';
    }

    $noteHtml = $note !== ''
        ? '<div style="margin:20px 0 0;padding:14px 16px;background-color:#f5f4f2;border:1px solid #bfbfbf;font-size:14px;line-height:1.6;color:#1a1a1a;font-family:Georgia,Times,serif;">'
        . '<strong style="display:block;margin-bottom:8px;font-size:11px;letter-spacing:0.06em;color:#333;">Ergänzender Hinweis</strong>'
        . nl2br(mt_escape($note))
        . '</div>'
        : '';

    $recipient = '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">'
        . mt_detail_row('Rechnungsempfänger', mt_escape((string) ($inquiry['company'] ?? '')))
        . mt_detail_row('E-Mail', mt_escape((string) ($inquiry['email'] ?? '')))
        . '</table>';

    $items = $inquiry['items'] ?? [];

    $inner = mt_body_date_line('Rechnungsdatum')
        . mt_rich_block($intro)
        . $noteHtml
        . mt_section_title('Rechnungsempfänger')
        . $recipient
        . mt_section_title('Leistungs-/Positionsübersicht')
        . mt_render_items_table($items)
        . $totalBox
        . mt_section_title('Zahlungsinformationen')
        . mt_bank_box($b)
        . '<p style="margin:22px 0 0;font-size:13px;line-height:1.65;color:#404040;font-family:Georgia,Times,serif;">Wir bitten um Überweisung des Rechnungsbetrages unter Angabe der Rechnungs-Nr. <strong style="color:#111;">' . mt_escape($invoiceNo) . '</strong> als Verwendungszweck auf das bezeichnete Konto.</p>';

    return mt_email_shell(
        'Rechnung ' . $invoiceNo,
        'Rechnung ' . $invoiceNo . ' vom ' . mt_letter_date_de() . ' – Zahlungsinformationen.',
        'Rechnung',
        $subhead,
        $inner,
        $c,
        'Diese E-Mail wurde technisch zum Versand der Rechnungsdaten erstellt. Maßgeblich bleiben die gesetzlichen und vertraglichen Bestimmungen sowie ggf. eine gesondert übersandte Rechnung in Papierform oder qualifiziert elektronischer Form, soweit anwendbar.'
    );
}
