<?php
/**
 * Import Thai fiscal codes from the 16002 source spreadsheets.
 *
 * Reads 15 thirteen-digit parents and 75 twenty-digit children into
 * budget_categories, and 15 activity codes into plans. The existing taxonomy
 * is reused; no second expense table is created. All rows are keyed by the
 * fiscal code, so a second run skips everything it already inserted.
 *
 * Usage: php scripts/import_fiscal_codes.php --database=NAME [--dry-run] [--approve] [--verbose] [--strict] [--config=PATH] [--fiscal-year=YYYY] [--help]
 *   --database=NAME    Required. Must end in _test, so production writes are impossible.
 *   --dry-run          Read the files, print the preflight report, write nothing.
 *   --approve          Required for writes. Dry-run does not need it. Does not relax the _test guard.
 *   --verbose          Print row-level findings and written or skipped rows.
 *   --strict           Refuse to write when any row has a finding.
 *   --config=PATH      Optional alternate config file.
 *   --fiscal-year=YYYY Override the configured Buddhist fiscal year (4 digits).
 *   --help             Print this message and exit.
 *
 * Exit codes: 0 success, 1 usage/IO, 2 validation failure, 3 partial commit, 4 rollback.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

use App\Core\Database;
use App\Helpers\FiscalCode;
use PhpOffice\PhpSpreadsheet\IOFactory;

require_once __DIR__ . '/lib/fiscal_import_preflight.php';
require_once __DIR__ . '/lib/fiscal_import_parsers.php';

$options = getopt('', ['dry-run', 'approve', 'verbose', 'strict', 'help', 'database::', 'config::', 'fiscal-year::']);

if (isset($options['help'])) {
    echo "Fiscal code import script\n";
    echo "Usage: php scripts/import_fiscal_codes.php --database=NAME [OPTIONS]\n\n";
    echo "Options:\n";
    echo "  --database=NAME    Required. Target database, must end in _test.\n";
    echo "  --dry-run          Print a preflight report without writing.\n";
    echo "  --approve          Required for writes. Dry-run does not need it.\n";
    echo "  --verbose          Print row-level findings and written or skipped rows.\n";
    echo "  --strict           Exit 2 without writing when any row has a finding.\n";
    echo "  --config=PATH      Optional alternate config file.\n";
    echo "  --fiscal-year=YYYY Override configured fiscal year (4 digits).\n";
    echo "  --help             Show this help message.\n";
    exit(FISCAL_IMPORT_EXIT_OK);
}

$configFile = is_string($options['config'] ?? null) && $options['config'] !== ''
    ? $options['config']
    : __DIR__ . '/../config/import_fiscal_codes.php';
if (!is_file($configFile)) {
    fwrite(STDERR, "[ERROR] Configuration file not found: {$configFile}\n");
    exit(FISCAL_IMPORT_EXIT_USAGE);
}
$config = require $configFile;

if (isset($options['fiscal-year'])) {
    $year = (string) $options['fiscal-year'];
    if (preg_match('/^\d{4}$/D', $year) !== 1) {
        fwrite(STDERR, "[ERROR] --fiscal-year must be a 4-digit year.\n");
        exit(FISCAL_IMPORT_EXIT_USAGE);
    }
    $config['fiscal_year'] = (int) $year;
}

$isDryRun = isset($options['dry-run']);
$isApprove = isset($options['approve']);
$isVerbose = isset($options['verbose']);
$isStrict = isset($options['strict']);

// The database name is a write boundary. Require it explicitly and reject
// anything that is not a test database before opening a connection.
$database = $options['database'] ?? null;
if (!is_string($database) || $database === '' || !str_ends_with($database, '_test')) {
    fwrite(STDERR, "[ERROR] Refusing to run: --database=NAME is required and NAME must end in _test.\n");
    exit(FISCAL_IMPORT_EXIT_USAGE);
}

// Populate $_ENV so config/database.php can be read after the guard above.
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
$_ENV['DB_DATABASE'] = $database;

set_time_limit(0);

/**
 * Read one named sheet as an array of rows.
 *
 * @return list<list<mixed>>
 */
function readSheet(string $file, string $sheetName): array
{
    if (!is_file($file)) {
        throw new RuntimeException("Source file not found: {$file}");
    }

    $spreadsheet = IOFactory::load($file);
    $sheet = $spreadsheet->getSheetByName($sheetName);
    if ($sheet === null) {
        throw new RuntimeException("Sheet '{$sheetName}' not found in {$file}");
    }

    return $sheet->toArray(null, true, true, false);
}

try {
    $activitySheetRows = readSheet($config['activity_file'], $config['activity_sheet']);
    $sourceYear = fiscalImportSourceYear($activitySheetRows);
    if ($sourceYear === null) {
        fwrite(STDERR, "[ERROR] FISCAL_YEAR_UNREADABLE: activity file year unreadable.\n");
        exit(FISCAL_IMPORT_EXIT_VALIDATION);
    }
    if ($sourceYear !== (int) $config['fiscal_year']) {
        fwrite(STDERR, sprintf(
            "[ERROR] FISCAL_YEAR_MISMATCH: activity file year %d, configured year %d.\n",
            $sourceYear,
            (int) $config['fiscal_year']
        ));
        exit(FISCAL_IMPORT_EXIT_VALIDATION);
    }

    $budgetSheetRows = readSheet($config['budget_file'], $config['budget_sheet']);
    $budgetSourceYear = fiscalImportBudgetSourceYear($budgetSheetRows);
    if ($budgetSourceYear === null) {
        fwrite(STDERR, "[ERROR] FISCAL_YEAR_UNREADABLE: budget file year unreadable.\n");
        exit(FISCAL_IMPORT_EXIT_VALIDATION);
    }
    if ($budgetSourceYear !== (int) $config['fiscal_year']) {
        fwrite(STDERR, sprintf(
            "[ERROR] FISCAL_YEAR_MISMATCH: budget file year %d, configured year %d.\n",
            $budgetSourceYear,
            (int) $config['fiscal_year']
        ));
        exit(FISCAL_IMPORT_EXIT_VALIDATION);
    }

    $budgetAgency = fiscalImportBudgetAgency($budgetSheetRows);
    if ($budgetAgency === null) {
        fwrite(STDERR, "[ERROR] AGC_UNREADABLE: อ่านรหัสหน่วยงานจากไฟล์งบประมาณไม่ได้\n");
        exit(FISCAL_IMPORT_EXIT_VALIDATION);
    }
    if ($budgetAgency !== FISCAL_IMPORT_AGENCY_CODE) {
        fwrite(STDERR, sprintf(
            "[ERROR] AGC_MISMATCH: หน่วยงานในไฟล์งบประมาณคือ %s ต้องเป็น %s\n",
            $budgetAgency,
            FISCAL_IMPORT_AGENCY_CODE
        ));
        exit(FISCAL_IMPORT_EXIT_VALIDATION);
    }

    $activityAgency = fiscalImportActivityAgency($activitySheetRows);
    if ($activityAgency === null) {
        fwrite(STDERR, "[ERROR] AGC_UNREADABLE: อ่านรหัสหน่วยงานจากไฟล์กิจกรรมไม่ได้\n");
        exit(FISCAL_IMPORT_EXIT_VALIDATION);
    }
    if ($activityAgency !== FISCAL_IMPORT_AGENCY_CODE) {
        fwrite(STDERR, sprintf(
            "[ERROR] AGC_MISMATCH: หน่วยงานในไฟล์กิจกรรมคือ %s ต้องเป็น %s\n",
            $activityAgency,
            FISCAL_IMPORT_AGENCY_CODE
        ));
        exit(FISCAL_IMPORT_EXIT_VALIDATION);
    }

    $budget = parseBudgetRows(
        $budgetSheetRows,
        (string) $config['budget_file'],
        (string) $config['budget_sheet']
    );
    $activities = parseActivityRows(
        $activitySheetRows,
        (string) $config['activity_file'],
        (string) $config['activity_sheet']
    );
} catch (Throwable $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
    exit(FISCAL_IMPORT_EXIT_USAGE);
}

$parents = $budget['parents'];
$children = $budget['children'];

if ($isDryRun) {
    try {
        $existingCategories = existingCategoryContext(
            Database::getInstance(),
            categoryContextCodes(array_keys($parents), array_keys($children))
        );
        $existingActivities = findExistingActivities(
            Database::getInstance(),
            array_keys($activities['map']),
            (int) $config['fiscal_year']
        );
    } catch (Throwable $e) {
        fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
        exit(FISCAL_IMPORT_EXIT_USAGE);
    }

    $report = buildFiscalImportDecisions(
        array_merge($budget['report_rows'], $activities['report_rows']),
        ['categories' => $existingCategories, 'activities' => $existingActivities],
        $config
    );

    echo sprintf("ปีแหล่งที่มา: %d\n", $report['source']['fiscal_year']);
    echo sprintf("ไฟล์งบ: %s (%s)\n", $report['source']['budget_file'], $report['source']['budget_sheet']);
    echo sprintf("ไฟล์กิจกรรม: %s (%s)\n", $report['source']['activity_file'], $report['source']['activity_sheet']);
    echo sprintf(
        "ตรวจ %d แถว: อ่าน %d แถว, สร้างใหม่ %d แถว, พบปัญหา %d รายการ\n",
        $report['summary']['source_rows'],
        count($parents) + count($children) + count($activities['map']),
        $report['summary']['planned_new_rows'],
        $report['summary']['finding_count']
    );
    echo sprintf(
        "Read %d rows: %d parents, %d children, %d activities.\n",
        count($parents) + count($children) + count($activities['map']),
        count($parents),
        count($children),
        count($activities['map'])
    );
    foreach ($report['summary']['finding_counts'] as $reasonCode => $count) {
        echo sprintf("%s: %d\n", $reasonCode, $count);
    }
    if ($isVerbose) {
        foreach ($report['findings'] as $finding) {
            echo sprintf(
                "%s | %s | %s | %s:%d | %s\n",
                $finding['reason_code'],
                $finding['message'],
                $finding['code'],
                $finding['source_file'],
                $finding['row_number'],
                $finding['name']
            );
        }
    }
    foreach ($report['planned_rows'] as $plannedRow) {
        if (($plannedRow['action'] ?? '') === 'skip') {
            echo fiscalImportSkipReportLine($plannedRow) . "\n";
        }
    }
    echo "[DRY-RUN] ไม่มีการเขียนข้อมูล\n";
    exit($report['summary']['finding_count'] > 0
        ? FISCAL_IMPORT_EXIT_VALIDATION
        : FISCAL_IMPORT_EXIT_OK);
}

if (!$isApprove) {
    fwrite(STDERR, "[ERROR] ต้องระบุ --approve ก่อนเขียนข้อมูล\n");
    exit(FISCAL_IMPORT_EXIT_USAGE);
}

echo sprintf(
    "Read %d rows: %d parents, %d children, %d activities.\n",
    count($parents) + count($children) + count($activities['map']),
    count($parents),
    count($children),
    count($activities['map'])
);

$stats = [
    'parents_written' => 0,
    'children_written' => 0,
    'activities_written' => 0,
    'categories_skipped' => 0,
    'activities_skipped' => 0,
    'errors' => 0,
    'findings' => [],
];

try {
    $existingCategories = existingCategoryContext(
        Database::getInstance(),
        categoryContextCodes(array_keys($parents), array_keys($children))
    );
    $existingActivities = findExistingActivities(
        Database::getInstance(),
        array_keys($activities['map']),
        (int) $config['fiscal_year']
    );
} catch (Throwable $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
    exit(FISCAL_IMPORT_EXIT_USAGE);
}

$decisions = buildFiscalImportDecisions(
    array_merge($budget['report_rows'], $activities['report_rows']),
    ['categories' => $existingCategories, 'activities' => $existingActivities],
    $config
);
$stats['findings'] = $decisions['findings'];
$stats['errors'] = count($decisions['findings']);

if ($isStrict && $stats['errors'] > 0) {
    foreach ($decisions['findings'] as $finding) {
        fwrite(STDERR, sprintf(
            "[ERROR] %s %s row %d: %s\n",
            $finding['reason_code'],
            $finding['code'],
            $finding['row_number'],
            $finding['message']
        ));
    }
    exit(FISCAL_IMPORT_EXIT_VALIDATION);
}

// Parents must be inserted before children so every child resolves its id.
$inserts = array_filter(
    $decisions['planned_rows'],
    static fn (array $row): bool => $row['action'] === 'insert'
);
usort($inserts, static function (array $a, array $b): int {
    $rank = ['parent' => 0, 'child' => 1, 'activity' => 2];

    return ($rank[$a['kind']] ?? 9) <=> ($rank[$b['kind']] ?? 9);
});

Database::beginTransaction();
try {
    $parentIds = $existingCategories;
    $sortOrder = 0;
    foreach ($inserts as $row) {
        $kind = $row['kind'];
        $code = $row['code'];
        $name = $row['name'];

        if ($kind === 'parent') {
            $id = Database::insert('budget_categories', [
                'code' => $code,
                'name_th' => $name,
                'fiscal_code' => $code,
                'level' => 0,
            ]);
            $parentIds[$code] = ['id' => $id, 'is_active' => true];
            $stats['parents_written']++;
        } elseif ($kind === 'child') {
            $parentCode = $row['parent_code'];
            Database::insert('budget_categories', [
                'code' => $code,
                'name_th' => $name,
                'fiscal_code' => $code,
                'fiscal_code_parent' => $parentCode,
                'expense_cat_code' => FiscalCode::expenseCategory($code),
                'parent_id' => $parentIds[$parentCode]['id'],
                'level' => 1,
            ]);
            $stats['children_written']++;
        } elseif ($kind === 'activity') {
            Database::insert('plans', [
                'activity_code' => $code,
                'name_th' => $name,
                'code' => $code,
                'fiscal_year' => (int) $config['fiscal_year'],
                'budget_type_id' => null,
                'sort_order' => $sortOrder,
            ]);
            $sortOrder++;
            $stats['activities_written']++;
        }
        if ($isVerbose) {
            echo "INSERT {$kind} {$code}\n";
        }
    }

    foreach ($decisions['planned_rows'] as $row) {
        if ($row['action'] !== 'skip') {
            continue;
        }
        if ($row['kind'] === 'activity') {
            $stats['activities_skipped']++;
        } else {
            $stats['categories_skipped']++;
        }
        if ($isVerbose) {
            echo fiscalImportSkipReportLine($row) . "\n";
        }
    }
    foreach ($decisions['findings'] as $finding) {
        fwrite(STDERR, sprintf(
            "[ERROR] %s %s row %d: %s\n",
            $finding['reason_code'],
            $finding['code'],
            $finding['row_number'],
            $finding['message']
        ));
    }

    Database::commit();
} catch (Throwable $e) {
    Database::rollback();
    fwrite(STDERR, '[ERROR] Import failed, all writes rolled back: ' . $e->getMessage() . "\n");
    exit(FISCAL_IMPORT_EXIT_ROLLBACK);
}

echo buildFiscalImportSummary($stats) . "\n";

exit($stats['errors'] > 0 ? FISCAL_IMPORT_EXIT_PARTIAL : FISCAL_IMPORT_EXIT_OK);
