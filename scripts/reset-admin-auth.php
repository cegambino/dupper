<?php

/**
 * Setzt die Admin-Anmeldung zurück: gespeicherter Passwort-Hash wird entfernt.
 * Beim nächsten Aufruf von /admin/ erscheint wieder „Passwort festlegen“
 * (sofern ADMIN_BOOT_PASSWORD in admin/.env nicht gesetzt ist).
 *
 * Ausführen vom Projektroot:
 *   php scripts/reset-admin-auth.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/admin/includes/bootstrap.php';

$pdo = insolvenz_pdo();
$pdo->exec('DELETE FROM admin_user');
echo "Admin-Passwort zurückgesetzt. Öffnen Sie /admin/index.html und legen Sie ein neues Passwort fest.\n";
