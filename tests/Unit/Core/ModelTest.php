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
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        Database::setInstance($this->pdo);
        $this->pdo->exec('CREATE TABLE probe_items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
        $this->pdo->exec("INSERT INTO probe_items (name) VALUES ('alpha'), ('beta')");
    }

    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    public function test_all_with_default_columns_returns_all_rows(): void
    {
        $rows = ProbeItemModel::all();

        $this->assertCount(2, $rows);
        $this->assertSame('alpha', $rows[0]['name']);
        $this->assertSame('beta', $rows[1]['name']);
    }

    public function test_all_allows_explicit_column_list_and_rejects_unsafe_names(): void
    {
        $rows = ProbeItemModel::all(['name']);
        $this->assertSame([['name' => 'alpha'], ['name' => 'beta']], $rows);

        $this->expectException(\InvalidArgumentException::class);
        ProbeItemModel::all(['id; DROP TABLE probe_items']);
    }
}

final class ProbeItemModel extends Model
{
    protected $table = 'probe_items';
}
