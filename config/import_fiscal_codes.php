<?php
/**
 * Fiscal code import configuration.
 *
 * Source spreadsheets are git-ignored. Paths live here so the script has one
 * place to read them from. No credentials are stored in this file: the target
 * database is supplied by the required --database=NAME CLI flag.
 */

// Source spreadsheets are git-ignored and live only in the primary checkout.
// Worktrees and other machines override FISCAL_IMPORT_SOURCE_DIR.
$sourceDir = getenv('FISCAL_IMPORT_SOURCE_DIR') ?: __DIR__ . '/../secrets/fisical-code';

return [
    'budget_file' => $sourceDir . '/16002_รหัสงบประมาณ.xlsx',
    'budget_sheet' => '16002',
    'activity_file' => $sourceDir . '/16002_กิจกรรมหลัก.xls',
    'activity_sheet' => 'report',
    // 16002_รหัสงบประมาณ.xlsx uses FY 2569, also used for its activity workbook.
    'fiscal_year' => 2569,
    'dry_run' => false,
    'verbose' => false,
];
