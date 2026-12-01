<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Database;
use App\Core\Model;
use PDO;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);
        $this->pdo->exec('CREATE TABLE widgets (id INTEGER PRIMARY KEY, name TEXT)');
        $this->pdo->exec("INSERT INTO widgets (id, name) VALUES (1, 'one')");
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    private function model(): Model
    {
        return new class extends Model {
            protected $table = 'widgets';
        };
    }

    public function test_all_returns_requested_columns(): void
    {
        $rows = $this->model()::all(['id', 'name']);

        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $rows[0]['id']);
        $this->assertSame('one', $rows[0]['name']);
    }

    public function test_all_rejects_expression_columns_before_hitting_sql(): void
    {
        $this->pdo->exec('DROP TABLE widgets');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid column name: 1+1 AS injected');

        $this->model()::all(['id', '1+1 AS injected']);
    }
}
