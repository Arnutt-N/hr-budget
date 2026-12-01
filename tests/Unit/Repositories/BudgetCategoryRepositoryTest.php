<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use App\Core\Database;
use App\Repositories\BudgetCategoryRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class BudgetCategoryRepositoryTest extends TestCase
{
    public function testUpdateWritesEveryFiscalFieldTheServiceSends(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE budget_categories (
            id INTEGER PRIMARY KEY, code TEXT, name_th TEXT, name_en TEXT, description TEXT,
            parent_id INTEGER, level INTEGER, sort_order INTEGER, is_active INTEGER,
            is_plan INTEGER, plan_name TEXT, fiscal_code TEXT, fiscal_code_parent TEXT,
            expense_cat_code TEXT)');
        $pdo->exec("INSERT INTO budget_categories (id, name_th) VALUES (1, 'old')");
        Database::setInstance($pdo);

        try {
            $repo = new BudgetCategoryRepository();
            $data = [
                'fiscal_code' => '16002070012001000001',
                'fiscal_code_parent' => '1600207001200',
                'expense_cat_code' => '010',
            ];

            $this->assertTrue($repo->update(1, $data));
            $this->assertSame($data, array_intersect_key($repo->findById(1), $data));
        } finally {
            Database::resetInstance();
        }
    }
}
