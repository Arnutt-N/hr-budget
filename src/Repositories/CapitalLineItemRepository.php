<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/** Budget items the plan book of a year counts as capital spending (migration 132). */
class CapitalLineItemRepository
{
    /** @return list<array{organization_id:int,expense_type_id:int,line_name:string}> */
    public function forYear(int $fiscalYear): array
    {
        return array_map(
            static fn (array $row): array => [
                'organization_id' => (int) $row['organization_id'],
                'expense_type_id' => (int) $row['expense_type_id'],
                'line_name' => (string) $row['line_name'],
            ],
            Database::query(
                'SELECT organization_id, expense_type_id, line_name
                 FROM capital_line_items WHERE fiscal_year = ? ORDER BY id',
                [$fiscalYear]
            )
        );
    }

    /** @param list<array{organization_id:int,expense_type_id:int,line_name:string}> $items */
    public function replaceYear(int $fiscalYear, array $items, int $userId): void
    {
        Database::query('DELETE FROM capital_line_items WHERE fiscal_year = ?', [$fiscalYear]);
        foreach ($items as $item) {
            Database::query(
                'INSERT INTO capital_line_items
                    (fiscal_year, organization_id, expense_type_id, line_name, created_by)
                 VALUES (?, ?, ?, ?, ?)',
                [
                    $fiscalYear, $item['organization_id'], $item['expense_type_id'],
                    $item['line_name'], $userId > 0 ? $userId : null,
                ]
            );
        }
    }

    /** @param array{organization_id:mixed,expense_type_id:mixed,line_name:mixed} $item */
    public static function key(array $item): string
    {
        return (int) $item['organization_id'] . '|' . (int) $item['expense_type_id'] . '|'
            . BudgetSnapshotRepository::lineKey((string) $item['line_name']);
    }
}
