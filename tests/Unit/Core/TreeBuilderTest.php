<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Database;
use App\Models\BudgetCategory;
use App\Repositories\FolderRepository;
use PHPUnit\Framework\TestCase;

final class TreeBuilderTest extends TestCase
{
    protected function tearDown(): void
    {
        Database::resetInstance();
    }

    public function test_category_leaves_omit_children_and_cycles_stop(): void
    {
        $rows = [
            ['id' => 1, 'parent_id' => null],
            ['id' => 2, 'parent_id' => 1],
        ];
        self::assertSame([['id' => 1, 'parent_id' => null, 'children' => [['id' => 2, 'parent_id' => 1]]]], BudgetCategory::buildTree($rows));
        self::assertSame([], BudgetCategory::buildTree([['id' => 1, 'parent_id' => 1]], 1, [1 => true]));
    }

    public function test_vault_leaves_include_empty_children(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($pdo);
        $pdo->exec('CREATE TABLE folders (id INTEGER, parent_id INTEGER, fiscal_year INTEGER, is_system INTEGER, name TEXT)');
        $pdo->exec("INSERT INTO folders VALUES (1, NULL, 2569, 1, 'root'), (2, 1, 2569, 0, 'leaf')");

        $tree = (new FolderRepository())->findTree(2569);
        self::assertSame([], $tree[0]['children'][0]['children']);
        self::assertSame(2, $tree[0]['children'][0]['id']);
    }
}
