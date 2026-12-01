<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Database;
use PHPUnit\Framework\TestCase;

/**
 * Nested transactions must roll back to a savepoint, and the depth counter
 * must reset when the PDO instance is swapped (test teardown / reconnect).
 */
final class DatabaseTransactionTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, note TEXT)');
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    public function test_inner_rollback_keeps_outer_writes(): void
    {
        Database::beginTransaction();
        Database::query("INSERT INTO t (note) VALUES ('outer')");

        Database::beginTransaction();
        Database::query("INSERT INTO t (note) VALUES ('inner')");
        Database::rollback();

        Database::commit();

        $notes = array_column(Database::query('SELECT note FROM t ORDER BY id'), 'note');
        $this->assertSame(['outer'], $notes);
    }

    public function test_outer_rollback_discards_inner_commits(): void
    {
        Database::beginTransaction();
        Database::query("INSERT INTO t (note) VALUES ('outer')");

        Database::beginTransaction();
        Database::query("INSERT INTO t (note) VALUES ('inner')");
        Database::commit();

        Database::rollback();

        $this->assertCount(0, Database::query('SELECT id FROM t'));
    }

    public function test_depth_resets_when_instance_is_swapped(): void
    {
        Database::beginTransaction();
        Database::beginTransaction();

        $fresh = new \PDO('sqlite::memory:');
        $fresh->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($fresh);
        $fresh->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, note TEXT)');

        // With a stale depth of 2 this would try ROLLBACK TO sp_2 and throw.
        Database::beginTransaction();
        Database::query("INSERT INTO t (note) VALUES ('after swap')");
        Database::commit();

        $this->assertSame(['after swap'], array_column(Database::query('SELECT note FROM t'), 'note'));
    }

    public function test_savepoint_level_names_do_not_collide_across_siblings(): void
    {
        Database::beginTransaction();

        Database::beginTransaction();
        Database::query("INSERT INTO t (note) VALUES ('a')");
        Database::commit(); // releases sp_1

        Database::beginTransaction();
        Database::query("INSERT INTO t (note) VALUES ('b')");
        Database::rollback(); // rolls back to sp_1 again

        Database::commit();

        $this->assertSame(['a'], array_column(Database::query('SELECT note FROM t ORDER BY id'), 'note'));
    }
}
