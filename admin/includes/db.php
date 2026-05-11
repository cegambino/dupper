<?php

declare(strict_types=1);

function insolvenz_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dataDir = APP_PATH . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0755, true);
    }
    $dbPath = $dataDir . DIRECTORY_SEPARATOR . 'app.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admin_user (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            password_hash TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS settings (
            id INTEGER PRIMARY KEY CHECK (id = 1),
            data_json TEXT NOT NULL DEFAULT '{}'
        );
        CREATE TABLE IF NOT EXISTS inquiries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            company TEXT NOT NULL,
            email TEXT NOT NULL,
            phone TEXT,
            items_json TEXT NOT NULL,
            form_json TEXT,
            created_at TEXT NOT NULL,
            confirmation_sent INTEGER NOT NULL DEFAULT 0,
            confirmation_error TEXT,
            invoice_sent INTEGER NOT NULL DEFAULT 0,
            invoice_number TEXT,
            invoice_sent_at TEXT,
            invoice_error TEXT
        );
        INSERT OR IGNORE INTO settings (id, data_json) VALUES (1, '{}');
    ");
    db_migrate_inquiries_form_json($pdo);
    return $pdo;
}

/** Bestehende SQLite-DB: Spalte form_json nachrüsten (vollständiges Formular + Summen). */
function db_migrate_inquiries_form_json(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $cols = $pdo->query('PRAGMA table_info(inquiries)')->fetchAll(PDO::FETCH_ASSOC);
    $names = array_column($cols, 'name');
    if (!in_array('form_json', $names, true)) {
        $pdo->exec('ALTER TABLE inquiries ADD COLUMN form_json TEXT');
    }
}

function db_get_settings_raw(): array
{
    $row = insolvenz_pdo()->query('SELECT data_json FROM settings WHERE id = 1')->fetch();
    if (!$row || !isset($row['data_json'])) {
        return [];
    }
    try {
        $d = json_decode($row['data_json'], true, 512, JSON_THROW_ON_ERROR);
        return is_array($d) ? $d : [];
    } catch (Throwable) {
        return [];
    }
}

function db_save_settings(array $data): void
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    $st = insolvenz_pdo()->prepare('INSERT OR REPLACE INTO settings (id, data_json) VALUES (1, ?)');
    $st->execute([$json]);
}

function db_get_admin_hash(): ?string
{
    $row = insolvenz_pdo()->query('SELECT password_hash FROM admin_user WHERE id = 1')->fetch();
    return $row['password_hash'] ?? null;
}

function db_set_admin_password_hash(string $hash): void
{
    $st = insolvenz_pdo()->prepare('INSERT OR REPLACE INTO admin_user (id, password_hash) VALUES (1, ?)');
    $st->execute([$hash]);
}

function db_create_inquiry(string $company, string $email, string $phone, array $items, array $formBundle = []): int
{
    $created = (new DateTimeImmutable('now'))->format(DateTimeInterface::ATOM);
    $json = json_encode($items, JSON_UNESCAPED_UNICODE);
    $formJson = json_encode($formBundle, JSON_UNESCAPED_UNICODE);
    $st = insolvenz_pdo()->prepare(
        'INSERT INTO inquiries (company, email, phone, items_json, form_json, created_at) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $st->execute([trim($company), trim($email), trim($phone), $json, $formJson, $created]);
    return (int) insolvenz_pdo()->lastInsertId();
}

function db_list_inquiries(): array
{
    return insolvenz_pdo()
        ->query(
            'SELECT id, company, email, phone, items_json, form_json, created_at, confirmation_sent, confirmation_error, invoice_sent, invoice_number, invoice_sent_at, invoice_error FROM inquiries ORDER BY id DESC'
        )
        ->fetchAll();
}

function db_get_inquiry(int $id): ?array
{
    $st = insolvenz_pdo()->prepare(
        'SELECT id, company, email, phone, items_json, form_json, created_at, confirmation_sent, confirmation_error, invoice_sent, invoice_number, invoice_sent_at, invoice_error FROM inquiries WHERE id = ?'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function db_delete_inquiry(int $id): bool
{
    $st = insolvenz_pdo()->prepare('DELETE FROM inquiries WHERE id = ?');
    $st->execute([$id]);
    return $st->rowCount() > 0;
}

function db_mark_confirmation(int $id, bool $ok, ?string $err): void
{
    $st = insolvenz_pdo()->prepare(
        'UPDATE inquiries SET confirmation_sent = ?, confirmation_error = ? WHERE id = ?'
    );
    $st->execute([$ok ? 1 : 0, $err, $id]);
}

function db_mark_invoice_sent(int $id, ?string $invoiceNumber, bool $ok, ?string $err): void
{
    $now = (new DateTimeImmutable('now'))->format(DateTimeInterface::ATOM);
    $st = insolvenz_pdo()->prepare(
        'UPDATE inquiries SET invoice_sent = ?, invoice_number = ?, invoice_sent_at = ?, invoice_error = ? WHERE id = ?'
    );
    $st->execute([$ok ? 1 : 0, $invoiceNumber, $ok ? $now : null, $err, $id]);
}

function db_advance_invoice_counter(): void
{
    $raw = db_get_settings_raw();
    $n = isset($raw['invoiceNextNumber']) ? (int) $raw['invoiceNextNumber'] : 1;
    if ($n < 1) {
        $n = 1;
    }
    $raw['invoiceNextNumber'] = $n + 1;
    db_save_settings($raw);
}
