<?php

declare(strict_types=1);

/**
 * Shared rows for fiscal importer decision tests.
 *
 * Codes follow the production shape: 13-digit parent, 20-digit child with
 * expense category at offset 12, and 17-digit activity.
 */

return [
    'parent_code' => '1600207001200',
    'parent_999_code' => '1600207001209',
    'child_code' => '16002070012001000001',
    'second_child_code' => '16002070012002000001',
    'child_999_code' => '16002070012099900001',
    'orphan_code' => '16002070013001000001',
    'activity_code' => '16002690001800000',
    'rows' => static function (): array {
        $budgetRow = static function (int $row, string $kind, string $code, string $name, ?string $reason = null): array {
            return [
                'source_file' => 'budget.xlsx',
                'source_sheet' => '16002',
                'row_number' => $row,
                'code' => $code,
                'name' => $name,
                'kind' => $kind,
                'reason_code' => $reason,
            ];
        };
        $activityRow = static function (int $row, string $code, string $name): array {
            return [
                'source_file' => 'activity.xls',
                'source_sheet' => 'report',
                'row_number' => $row,
                'code' => $code,
                'name' => $name,
                'kind' => 'activity',
                'reason_code' => null,
            ];
        };

        return [
            $budgetRow(2, 'parent', '1600207001200', 'งบบุคลากร'),
            $budgetRow(3, 'parent', '1600207001209', 'หมวด 999'),
            $budgetRow(4, 'child', '16002070012001000001', 'รายการปกติ'),
            $budgetRow(5, 'child', '16002070012002000001', 'รายการที่สอง'),
            $budgetRow(6, 'child', '16002070012099900001', 'รายการ 999'),
            $budgetRow(7, 'child', '16002070013001000001', 'ลูกไม่มีแม่', 'ORPHAN_CHILD'),
            $activityRow(5, '16002690001800000', 'กิจกรรมหลัก'),
        ];
    },
    'config' => static function (int $fiscalYear = 2569): array {
        return [
            'fiscal_year' => $fiscalYear,
            'budget_file' => 'budget.xlsx',
            'budget_sheet' => '16002',
            'activity_file' => 'activity.xls',
            'activity_sheet' => 'report',
        ];
    },
];
