<?php

declare(strict_types=1);

use App\Helpers\FiscalCode;

const FISCAL_IMPORT_AGENCY_CODE = '16002';

function fiscalImportCell(mixed $cell): string
{
    return trim((string) $cell);
}

/**
 * @param list<list<mixed>> $rows
 */
function fiscalImportBudgetAgency(array $rows): ?string
{
    $seen = null;
    foreach (array_slice($rows, 1) as $row) {
        $hasContent = false;
        foreach ($row as $cell) {
            if (fiscalImportCell($cell) !== '') {
                $hasContent = true;
                break;
            }
        }
        if (!$hasContent) {
            continue;
        }

        $agc = fiscalImportCell($row[0] ?? '');
        if ($agc === '') {
            return null;
        }
        if ($agc !== FISCAL_IMPORT_AGENCY_CODE) {
            return $agc;
        }
        $seen = $agc;
    }

    return $seen;
}

/**
 * @param list<list<mixed>> $rows
 */
function fiscalImportActivityAgency(array $rows): ?string
{
    $header = fiscalImportCell($rows[1][0] ?? '');
    if (preg_match('/หน่วยงาน\s+(\d{5})\b/u', $header, $matches) !== 1) {
        return null;
    }

    return $matches[1];
}

function fiscalImportCodeHasAgencyPrefix(string $code): bool
{
    return str_starts_with($code, FISCAL_IMPORT_AGENCY_CODE);
}

function parseBudgetRows(array $rows, string $sourceFile, string $sourceSheet): array
{
    $parents = [];
    $children = [];
    $reportRows = [];
    $seen = [];

    foreach (array_slice($rows, 1) as $index => $row) {
        $code = fiscalImportCell($row[2] ?? '');
        $name = fiscalImportCell($row[3] ?? '');
        $kind = 'unknown';
        $reason = null;

        if ($name === '') {
            $reason = 'MISSING_NAME';
        } elseif (preg_match('/^\d{13}$/D', $code) === 1) {
            $kind = 'parent';
        } elseif (FiscalCode::isValid20($code)) {
            $kind = 'child';
        } else {
            $reason = 'INVALID_CODE';
        }

        if ($reason === null && !fiscalImportCodeHasAgencyPrefix($code)) {
            $reason = 'INVALID_CODE';
        }

        if ($reason === null && isset($seen[$code])) {
            $reason = 'SOURCE_DUPLICATE';
        } elseif ($reason === null) {
            $seen[$code] = true;
        }

        $reportRows[] = [
            'source_file' => $sourceFile,
            'source_sheet' => $sourceSheet,
            'row_number' => $index + 2,
            'code' => $code,
            'name' => $name,
            'kind' => $kind,
            'reason_code' => $reason,
        ];

        if ($reason !== null) {
            continue;
        }

        if ($kind === 'parent') {
            $parents[$code] = $name;
        } elseif ($kind === 'child') {
            $children[$code] = $name;
        }
    }

    $reportRows = array_map(
        static function (array $reportRow) use ($parents): array {
            if ($reportRow['reason_code'] !== null || $reportRow['kind'] !== 'child') {
                return $reportRow;
            }
            $parentCode = substr((string) $reportRow['code'], 0, 13);
            if (!isset($parents[$parentCode])) {
                $reportRow['reason_code'] = 'ORPHAN_CHILD';
            }
            return $reportRow;
        },
        $reportRows
    );

    return ['parents' => $parents, 'children' => $children, 'report_rows' => $reportRows];
}

function countParserRejections(array $budgetRows, array $activityRows): int
{
    $count = 0;
    foreach (array_merge($budgetRows, $activityRows) as $row) {
        if (isset($row['reason_code']) && $row['reason_code'] !== 'ORPHAN_CHILD') {
            $count++;
        }
    }

    return $count;
}

/**
 * Extract the Buddhist fiscal year from the activity sheet header.
 *
 * @param list<list<mixed>> $rows
 */
function fiscalImportSourceYear(array $rows): ?int
{
    $header = fiscalImportCell($rows[0][0] ?? '');

    return preg_match('/(?:พ\.ศ\.|ปีงบประมาณ)\s*(\d{4})/u', $header, $matches) === 1
        ? (int) $matches[1]
        : null;
}

/**
 * Extract the Buddhist fiscal year from budget sheet rows.
 *
 * The budget sheet carries the CE year in column B of every data row
 * (header row 1: AGC, ปี, รหัสงบประมาณ, ข้อความแบบยาว). CE years below
 * 2500 are converted to BE by adding 543. Returns null when no data row
 * carries a readable 4-digit year.
 *
 * @param list<list<mixed>> $rows
 */
function fiscalImportBudgetSourceYear(array $rows): ?int
{
    foreach (array_slice($rows, 1) as $row) {
        $year = fiscalImportCell($row[1] ?? '');
        if (preg_match('/^\d{4}$/D', $year) === 1) {
            $yearInt = (int) $year;

            return $yearInt < 2500 ? $yearInt + 543 : $yearInt;
        }
    }

    return null;
}

function parseActivityRows(array $rows, string $sourceFile, string $sourceSheet): array
{
    $activities = [];
    $reportRows = [];
    $seen = [];

    foreach (array_slice($rows, 4) as $index => $row) {
        $code = fiscalImportCell($row[0] ?? '');
        $name = fiscalImportCell($row[1] ?? '');
        $reason = null;

        if (!FiscalCode::isValidActivityCode($code) || !fiscalImportCodeHasAgencyPrefix($code)) {
            $reason = 'INVALID_CODE';
        } elseif ($name === '') {
            $reason = 'MISSING_NAME';
        } elseif (isset($seen[$code])) {
            $reason = 'SOURCE_DUPLICATE';
        } else {
            $seen[$code] = true;
        }

        $reportRows[] = [
            'source_file' => $sourceFile,
            'source_sheet' => $sourceSheet,
            'row_number' => $index + 5,
            'code' => $code,
            'name' => $name,
            'kind' => 'activity',
            'reason_code' => $reason,
        ];

        if ($reason === null) {
            $activities[$code] = $name;
        }
    }

    return ['map' => $activities, 'report_rows' => $reportRows];
}
