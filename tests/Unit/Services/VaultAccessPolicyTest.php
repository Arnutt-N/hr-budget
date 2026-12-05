<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Services\VaultAccessPolicy;
use PHPUnit\Framework\TestCase;

final class VaultAccessPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        $db = new \PDO('sqlite::memory:');
        $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($db);
        $db->exec('CREATE TABLE organizations (id INTEGER PRIMARY KEY, parent_id INTEGER)');
        $db->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY, is_active INTEGER)');
        $db->exec('CREATE TABLE permissions (id INTEGER PRIMARY KEY, code TEXT)');
        $db->exec('CREATE TABLE role_permissions (role_id INTEGER, permission_id INTEGER)');
        $db->exec('CREATE TABLE user_access_grants (id INTEGER PRIMARY KEY, user_id INTEGER, role_id INTEGER, scope_type TEXT, scope_ref_id INTEGER, is_active INTEGER)');
        $db->exec("INSERT INTO organizations VALUES (1, NULL), (2, NULL)");
        $db->exec("INSERT INTO roles VALUES (1,1), (2,1), (3,0)");
        $db->exec("INSERT INTO permissions VALUES (1,'vault.view'), (2,'vault.manage')");
        $db->exec('INSERT INTO role_permissions VALUES (1,1), (2,2), (3,2)');
        $db->exec("INSERT INTO user_access_grants VALUES (1, 1, 1, 'all', NULL, 1), (2, 1, 2, 'organization', 1, 1), (3, 2, 2, 'organization', 2, 1), (4, 3, 3, 'all', NULL, 1)");
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    public function test_permissions_must_each_have_global_scope(): void
    {
        $policy = new VaultAccessPolicy();
        self::assertTrue($policy->allows(['id' => 1, 'role' => 'custom'], 'vault.view'));
        self::assertFalse($policy->allows(['id' => 1, 'role' => 'custom'], 'vault.manage'));
        self::assertFalse($policy->allows(['id' => 2, 'role' => 'editor'], 'vault.manage'));
        self::assertFalse($policy->allows(['id' => 3, 'role' => 'editor'], 'vault.manage'));
        self::assertTrue($policy->allows(['id' => 4, 'role' => 'admin'], 'vault.manage'));
    }
}
