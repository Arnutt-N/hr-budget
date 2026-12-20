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
 *   - twelve months of expenditure for the current fiscal year in the seeder's
 *     own organization (code E2E-SEED-ORG), so the dashboard chart renders
 *
 * Connection settings come from the process environment only; the app .env is
 * never read. The script refuses any connected database whose name does not
 * end in _test, and it writes inside one transaction.
 */

const NOTIFICATION_TITLE = 'คำขอได้รับการอนุมัติ';
const SEEDER_ORG_CODE = 'E2E-SEED-ORG';
const SEEDER_ORG_NAME = 'หน่วยงานข้อมูลทดสอบ';
const SEEDER_USER_ROLE = 'viewer';
const SEEDER_USER_NAME = 'E2E User';

function envValue(string $name, string $default): string
{
    $value = getenv($name);

    return $value === false || $value === '' ? $default : $value;
}

/** @param list<mixed> $params */
function seedOne(PDO $pdo, string $sql, array $params = []): ?array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return is_array($row) ? $row : null;
}

/** @param list<mixed> $params */
function seedExec(PDO $pdo, string $sql, array $params = []): void
{
    $pdo->prepare($sql)->execute($params);
}

/**
 * Seed the fixture rows. Refuses non-_test databases, a user account whose
 * email belongs to someone else, and an organization whose seeded code was
 * taken by another name. Reruns restore the same fixture rows and leave every
 * other row untouched. Returns the admin count and the seeded fiscal year.
 *
 * @return array{admins:int,year:int}
 */
function seedFixture(PDO $pdo, string $email, string $password, string $connectedDatabase): array
{
    if (!str_ends_with($connectedDatabase, '_test')) {
        throw new RuntimeException("Refusing to seed {$connectedDatabase}: the connected database name must end in _test.");
    }

    $pdo->beginTransaction();
    try {
        $user = seedOne($pdo, 'SELECT id, role, name FROM users WHERE email = ?', [$email]);
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($user !== null) {
            if ($user['role'] !== SEEDER_USER_ROLE || $user['name'] !== SEEDER_USER_NAME) {
                throw new RuntimeException('Refusing to rewrite a user account this seeder does not own.');
            }
            seedExec($pdo, 'UPDATE users SET password = ?, is_active = 1 WHERE id = ?', [$hash, (int) $user['id']]);
        } else {
            seedExec(
                $pdo,
                "INSERT INTO users (email, password, name, role, is_active) VALUES (?, ?, '" . SEEDER_USER_NAME . "', '" . SEEDER_USER_ROLE . "', 1)",
                [$email, $hash],
            );
        }

        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")
            ->fetchAll(PDO::FETCH_COLUMN);
        $ownsNote = "type = 'approved' AND title = ? AND message = 'คำขอของคุณได้รับการอนุมัติแล้ว'";
        foreach ($admins as $adminId) {
            $note = seedOne($pdo, "SELECT COUNT(*) AS n FROM notifications WHERE user_id = ? AND {$ownsNote}", [(int) $adminId, NOTIFICATION_TITLE]);
            if ((int) ($note['n'] ?? 0) === 0) {
                seedExec(
                    $pdo,
                    "INSERT INTO notifications (user_id, type, title, message, is_read) VALUES (?, 'approved', ?, 'คำขอของคุณได้รับการอนุมัติแล้ว', 0)",
                    [(int) $adminId, NOTIFICATION_TITLE],
                );
            } else {
                seedExec($pdo, "UPDATE notifications SET is_read = 0 WHERE user_id = ? AND {$ownsNote}", [(int) $adminId, NOTIFICATION_TITLE]);
            }
        }

        $yearRow = seedOne($pdo, 'SELECT year FROM fiscal_years WHERE is_current = 1 ORDER BY year DESC LIMIT 1');
        $year = (int) ($yearRow['year'] ?? 0);
        if ($year === 0) {
            throw new RuntimeException('The schema has no current fiscal year.');
        }

        $org = seedOne($pdo, 'SELECT id, name_th, is_active FROM organizations WHERE code = ?', [SEEDER_ORG_CODE]);
        if ($org === null) {
            seedExec($pdo, 'INSERT INTO organizations (code, name_th, is_active) VALUES (?, ?, 1)', [SEEDER_ORG_CODE, SEEDER_ORG_NAME]);
            $org = seedOne($pdo, 'SELECT id, name_th, is_active FROM organizations WHERE code = ?', [SEEDER_ORG_CODE]);
        }
        if (!is_array($org) || $org['name_th'] !== SEEDER_ORG_NAME) {
            throw new RuntimeException('Refusing to touch an organization this seeder does not own.');
        }
        $orgId = (int) $org['id'];
        if ((int) $org['is_active'] !== 1) {
            seedExec($pdo, 'UPDATE organizations SET is_active = 1 WHERE id = ?', [$orgId]);
        }

        seedExec($pdo, 'DELETE FROM budget_trackings WHERE fiscal_year = ? AND organization_id = ?', [$year, $orgId]);
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12] as $month) {
            seedExec(
                $pdo,
                'INSERT INTO budget_trackings (fiscal_year, record_month, organization_id, allocated, transfer, disbursed, pending, po) VALUES (?, ?, ?, 12000.00, 0, ?, 0, 0)',
                [$year, $month, $orgId, 1000.00 * $month],
            );
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return ['admins' => count($admins), 'year' => $year];
}

/**
 * Seed using the database the connection actually selected, not the name the
 * caller asked for.
 *
 * @return array{admins:int,year:int}
 */
function seedFromConnection(PDO $pdo, string $email, string $password): array
{
    $connected = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

    return seedFixture($pdo, $email, $password, $connected);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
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

    try {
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
        $result = seedFromConnection($pdo, $email, $password);
    } catch (Throwable $e) {
        fwrite(STDERR, "Seed failed: {$e->getMessage()}\n");
        exit(1);
    }

    fwrite(STDOUT, sprintf(
        "Seeded %s: e2e account, unread notification for %d admin(s), 12 tracking rows for year %d.\n",
        $database,
        $result['admins'],
        $result['year'],
    ));
}
