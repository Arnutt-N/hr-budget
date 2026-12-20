<?php

declare(strict_types=1);

/**
 * Seed a throwaway e2e schema with the data the browser specs assume.
 *
 * Usage:
 *   DB_HOST=127.0.0.1 DB_PORT=3307 DB_DATABASE=hr_budget_e2e_test DB_USERNAME=root \
 *   E2E_USER_EMAIL=... E2E_USER_PASSWORD=... php scripts/seed_e2e_fixture.php
 *
 * Seeds, rerunnably:
 *   - the E2E login account (viewer role) from E2E_USER_EMAIL / E2E_USER_PASSWORD
 *   - one unread "คำขอได้รับการอนุมัติ" notification for every active admin
 *   - twelve months of expenditure for the current fiscal year in an active
 *     organization, so the dashboard chart renders
 *
 * Connection settings come from the process environment only; the app .env is
 * never read. The script refuses any database whose name does not end in
 * _test, and it writes inside one transaction.
 */

function envValue(string $name, string $default): string
{
    $value = getenv($name);

    return $value === false || $value === '' ? $default : $value;
}

$database = envValue('DB_DATABASE', 'hr_budget');
if (!str_ends_with($database, '_test')) {
    fwrite(STDERR, "Refusing to seed {$database}: the database name must end in _test.\n");
    exit(1);
}

$email = envValue('E2E_USER_EMAIL', '');
$password = envValue('E2E_USER_PASSWORD', '');
if ($email === '' || $password === '') {
    fwrite(STDERR, "Set E2E_USER_EMAIL and E2E_USER_PASSWORD.\n");
    exit(1);
}

$pdo = new PDO(
    sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        envValue('DB_HOST', 'localhost'),
        envValue('DB_PORT', '3306'),
        $database,
    ),
    envValue('DB_USERNAME', 'root'),
    envValue('DB_PASSWORD', ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
);

const NOTIFICATION_TITLE = 'คำขอได้รับการอนุมัติ';

$pdo->beginTransaction();
try {
    $findUser = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $findUser->execute([$email]);
    $userId = $findUser->fetchColumn();
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if ($userId !== false) {
        $pdo->prepare('UPDATE users SET password = ?, is_active = 1 WHERE id = ?')->execute([$hash, $userId]);
    } else {
        $pdo->prepare("INSERT INTO users (email, password, name, role, is_active) VALUES (?, ?, 'E2E User', 'viewer', 1)")
            ->execute([$email, $hash]);
    }

    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
    $countNote = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title = ?');
    $markUnread = $pdo->prepare('UPDATE notifications SET is_read = 0 WHERE user_id = ? AND title = ?');
    $insertNote = $pdo->prepare(
        "INSERT INTO notifications (user_id, type, title, message, is_read) VALUES (?, 'approved', ?, 'คำขอของคุณได้รับการอนุมัติแล้ว', 0)"
    );
    foreach ($admins as $adminId) {
        $countNote->execute([$adminId, NOTIFICATION_TITLE]);
        if ((int) $countNote->fetchColumn() === 0) {
            $insertNote->execute([$adminId, NOTIFICATION_TITLE]);
        } else {
            $markUnread->execute([$adminId, NOTIFICATION_TITLE]);
        }
    }

    $year = (int) $pdo->query('SELECT year FROM fiscal_years WHERE is_current = 1 ORDER BY year DESC LIMIT 1')->fetchColumn();
    $orgId = (int) $pdo->query('SELECT id FROM organizations WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if ($year === 0 || $orgId === 0) {
        throw new RuntimeException('The schema has no current fiscal year or no active organization.');
    }
    $pdo->prepare('DELETE FROM budget_trackings WHERE fiscal_year = ? AND organization_id = ?')->execute([$year, $orgId]);
    $insertRow = $pdo->prepare(
        'INSERT INTO budget_trackings (fiscal_year, record_month, organization_id, allocated, transfer, disbursed, pending, po)
         VALUES (?, ?, ?, 12000.00, 0, ?, 0, 0)'
    );
    for ($month = 1; $month <= 12; $month++) {
        $insertRow->execute([$year, $month, $orgId, 1000.00 * $month]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Seed failed: {$e->getMessage()}\n");
    exit(1);
}

fwrite(STDOUT, sprintf(
    "Seeded %s: e2e account, unread notification for %d admin(s), 12 tracking rows for year %d.\n",
    $database,
    count($admins),
    $year,
));
