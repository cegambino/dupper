<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

function insolvenz_send_mail(array $settings, string $to, string $subject, string $html): void
{
    $autoload = APP_PATH . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_readable($autoload)) {
        throw new RuntimeException('Composer-Abhängigkeiten fehlen. Bitte im Ordner „portal“ „composer install“ ausführen.');
    }
    require_once $autoload;

    $smtp = $settings['smtp'] ?? [];
    if (empty($smtp['host']) || empty($smtp['user'])) {
        throw new RuntimeException('SMTP nicht vollständig konfiguriert (Host, Benutzer).');
    }

    $mail = new PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->isSMTP();
    $mail->Host = (string) $smtp['host'];
    $port = (int) ($smtp['port'] ?? 587);
    $mail->Port = $port;
    $mail->SMTPAuth = true;
    $mail->Username = (string) $smtp['user'];
    $mail->Password = (string) ($smtp['pass'] ?? '');
    $secure = filter_var($smtp['secure'] ?? false, FILTER_VALIDATE_BOOLEAN);
    if ($port === 465 || $secure) {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } elseif (in_array($port, [587, 25], true)) {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    } else {
        $mail->SMTPAutoTLS = false;
        $mail->SMTPSecure = '';
    }
    $fromName = trim(preg_replace('/\s+/', ' ', str_replace(["\r", "\n"], ' ', (string) ($smtp['fromName'] ?? ''))));
    $mail->setFrom((string) $smtp['user'], $fromName);
    $mail->addAddress($to);
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body = $html;
    $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html));

    if (filter_var($smtp['disableSslVerify'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ];
    }

    try {
        $mail->send();
    } catch (MailException $e) {
        throw new RuntimeException($e->getMessage() ?: 'Mailversand fehlgeschlagen.');
    }
}
