<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Database;
use PHPUnit\Framework\TestCase;

final class DatabaseBindingTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
        Database::setInstance($this->pdo);
        $this->pdo->exec('CREATE TABLE sample (id INTEGER PRIMARY KEY, flag INTEGER, note TEXT)');
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    public function test_query_binds_integers_as_integers_for_native_prepares(): void
    {
        $this->pdo->exec("INSERT INTO sample (id, flag, note) VALUES (1, 1, 'a'), (2, 0, 'b'), (3, 1, 'c')");

        $rows = Database::query('SELECT note FROM sample WHERE flag = ? LIMIT ? OFFSET ?', [1, 1, 1]);

        $this->assertSame('c', $rows[0]['note']);
        $this->assertCount(1, $rows);
    }

    public function test_query_one_binds_integers_as_integers_for_native_prepares(): void
    {
        $this->pdo->exec("INSERT INTO sample (id, flag, note) VALUES (1, 1, 'a'), (2, 0, 'b')");

        $row = Database::queryOne('SELECT note FROM sample WHERE flag = ? LIMIT ?', [0, 1]);

        $this->assertSame('b', $row['note']);
    }
}
