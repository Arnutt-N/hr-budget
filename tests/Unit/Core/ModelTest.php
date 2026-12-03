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

    public function test_all_with_empty_columns_defaults_to_wildcard(): void
    {
        $rows = ProbeItemModel::all([]);
        $this->assertCount(2, $rows);
    }

    public function test_empty_create_and_update_are_zero_without_a_write(): void
    {
        $this->assertSame(0, ProbeFillableModel::create(['secret' => 'ignored']));
        $this->assertSame(0, ProbeFillableModel::create([]));
        $this->assertSame(0, ProbeFillableModel::update(1, ['secret' => 'ignored']));
        $this->assertSame(0, ProbeFillableModel::update(1, []));
        $this->assertCount(2, ProbeItemModel::all());
    }

    public function test_update_filters_by_fillable_and_binds_booleans_via_typed_execute(): void
    {
        $this->pdo->exec('CREATE TABLE probe_fillable (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1, secret TEXT NOT NULL DEFAULT "keep")');
        $id = Database::insert('probe_fillable', ['name' => 'init', 'is_active' => true, 'secret' => 'keep']);

        $affected = ProbeFillableModel::update($id, ['name' => 'next', 'is_active' => false, 'secret' => 'hacked']);

        $this->assertSame(1, $affected);
        $row = Database::queryOne('SELECT name, is_active, secret FROM probe_fillable WHERE id = ?', [$id]);
        $this->assertSame('next', $row['name']);
        $this->assertSame(0, (int) $row['is_active']);
        $this->assertSame('keep', $row['secret']);
        $this->assertSame(0, ProbeFillableModel::update($id, ['secret' => 'ignored']));
    }
}

final class ProbeItemModel extends Model
{
    protected $table = 'probe_items';
}

final class ProbeFillableModel extends Model
{
    protected $table = 'probe_fillable';
    protected $fillable = ['name', 'is_active'];
}
