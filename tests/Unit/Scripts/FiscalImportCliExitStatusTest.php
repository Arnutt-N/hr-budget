<?php

declare(strict_types=1);

namespace Tests\Unit\Scripts;

use PHPUnit\Framework\TestCase;

final class FiscalImportCliExitStatusTest extends TestCase
{
    public function test_importer_refuses_non_test_database_before_reading_sources(): void
    {
        $script = dirname(__DIR__, 3) . '/scripts/import_fiscal_codes.php';
        $process = proc_open(
            [PHP_BINARY, $script, '--database=__invalid__'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        $this->assertSame(1, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('[ERROR] Refusing to run', $stderr);
    }

    public function test_importer_rejects_non_numeric_fiscal_year_before_reading_sources(): void
    {
        [$status, $stdout, $stderr] = $this->runImporter([
            '--database=hr_budget_test',
            '--fiscal-year=abc',
        ]);

        $this->assertSame(1, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('[ERROR] --fiscal-year must be a 4-digit year.', $stderr);
    }

    public function test_importer_reports_missing_config_as_usage_error(): void
    {
        [$status, $stdout, $stderr] = $this->runImporter([
            '--database=hr_budget_test',
            '--config=' . dirname(__DIR__, 3) . '/tests/Fixtures/does-not-exist.php',
        ]);

        $this->assertSame(1, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('[ERROR] Configuration file not found', $stderr);
    }

    public function test_help_lists_approve_flag(): void
    {
        [$status, $stdout, $stderr] = $this->runImporter(['--help']);

        $this->assertSame(0, $status);
        $this->assertSame('', $stderr);
        $this->assertStringContainsString('--approve', $stdout);
    }

    public function test_write_without_approve_exits_1_and_writes_nothing(): void
    {
        $fixture = $this->writeCliFixture('16002', 'หน่วยงาน 16002 : สำนักงานปลัดกระทรวงยุติธรรม');

        [$status, $stdout, $stderr] = $this->runImporter([
            '--database=fiscal_import_cli_test',
            '--config=' . $fixture['config'],
        ]);

        $this->assertSame(1, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('--approve', $stderr);
        $this->assertStringNotContainsString('IMPORT COMPLETE', $stdout . $stderr);
        $this->assertStringNotContainsString('Written ', $stdout . $stderr);
    }

    public function test_approve_does_not_relax_the_test_database_guard(): void
    {
        [$status, $stdout, $stderr] = $this->runImporter([
            '--database=__invalid__',
            '--approve',
        ]);

        $this->assertSame(1, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('[ERROR] Refusing to run', $stderr);
    }

    public function test_wrong_budget_agc_exits_2_with_mismatch(): void
    {
        $fixture = $this->writeCliFixture('99999', 'หน่วยงาน 16002 : สำนักงานปลัดกระทรวงยุติธรรม');

        [$status, $stdout, $stderr] = $this->runImporter([
            '--database=fiscal_import_cli_test',
            '--dry-run',
            '--config=' . $fixture['config'],
        ]);

        $this->assertSame(2, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('AGC_MISMATCH', $stderr);
    }

    public function test_wrong_activity_agc_exits_2_with_mismatch(): void
    {
        $fixture = $this->writeCliFixture('16002', 'หน่วยงาน 99999 : หน่วยงานอื่น');

        [$status, $stdout, $stderr] = $this->runImporter([
            '--database=fiscal_import_cli_test',
            '--dry-run',
            '--config=' . $fixture['config'],
        ]);

        $this->assertSame(2, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('AGC_MISMATCH', $stderr);
    }

    public function test_unreadable_budget_agc_exits_2(): void
    {
        $fixture = $this->writeCliFixture('', 'หน่วยงาน 16002 : สำนักงานปลัดกระทรวงยุติธรรม');

        [$status, $stdout, $stderr] = $this->runImporter([
            '--database=fiscal_import_cli_test',
            '--dry-run',
            '--config=' . $fixture['config'],
        ]);

        $this->assertSame(2, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('AGC_UNREADABLE', $stderr);
    }

    public function test_unreadable_activity_agc_exits_2(): void
    {
        $fixture = $this->writeCliFixture('16002', 'ไม่มีรหัสหน่วยงาน');

        [$status, $stdout, $stderr] = $this->runImporter([
            '--database=fiscal_import_cli_test',
            '--dry-run',
            '--config=' . $fixture['config'],
        ]);

        $this->assertSame(2, $status);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('AGC_UNREADABLE', $stderr);
    }

    /** @param list<string> $args @return array{int,string,string} */
    private function runImporter(array $args): array
    {
        $script = dirname(__DIR__, 3) . '/scripts/import_fiscal_codes.php';
        $process = proc_open(
            [PHP_BINARY, $script, ...$args],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), (string) $stdout, (string) $stderr];
    }

    /**
     * @return array{config:string, dir:string}
     */
    private function writeCliFixture(string $budgetAgc, string $activityAgencyHeader): array
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fiscal-import-210-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $this->cliFixtureDirs[] = $dir;

        $budgetPath = $dir . DIRECTORY_SEPARATOR . 'budget.xlsx';
        $activityPath = $dir . DIRECTORY_SEPARATOR . 'activity.xlsx';
        $configPath = $dir . DIRECTORY_SEPARATOR . 'config.php';

        $this->writeSheet($budgetPath, '16002', [
            ['AGC', 'ปี', 'รหัสงบประมาณ', 'ข้อความแบบยาว'],
            [$budgetAgc, '2026', '1600207001200', 'งบบุคลากร'],
        ]);
        $this->writeSheet($activityPath, 'report', [
            ['ข้อมูลกิจกรรมหลักปีงบประมาณ พ.ศ. 2569'],
            [$activityAgencyHeader],
            [],
            ['รหัสกิจกรรมหลัก', 'คำอธิบาย'],
            ['16002690001800000', 'กิจกรรมหลัก'],
        ]);

        file_put_contents($configPath, "<?php\nreturn " . var_export([
            'budget_file' => $budgetPath,
            'budget_sheet' => '16002',
            'activity_file' => $activityPath,
            'activity_sheet' => 'report',
            'fiscal_year' => 2569,
        ], true) . ";\n");

        return ['config' => $configPath, 'dir' => $dir];
    }

    /** @param list<list<mixed>> $rows */
    private function writeSheet(string $path, string $title, array $rows): void
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($title);
        $sheet->fromArray($rows, null, 'A1');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($path);
        $spreadsheet->disconnectWorksheets();
    }

    /** @var list<string> */
    private array $cliFixtureDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->cliFixtureDirs as $dir) {
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
        $this->cliFixtureDirs = [];
    }
}
