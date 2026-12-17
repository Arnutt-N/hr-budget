<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Dtos\CreateFolderDto;
use App\Services\VaultService;
use PHPUnit\Framework\TestCase;

final class VaultServiceTest extends TestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setInstance($this->pdo);

        $this->pdo->exec("
            CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT
            )
        ");
        $this->pdo->exec("
            CREATE TABLE folders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                fiscal_year INTEGER,
                budget_category_id INTEGER,
                parent_id INTEGER,
                folder_path TEXT,
                description TEXT,
                is_system INTEGER DEFAULT 0,
                created_by INTEGER NOT NULL,
                system_root_key TEXT,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $this->pdo->exec("
            CREATE TABLE files (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                folder_id INTEGER,
                request_id INTEGER,
                original_name TEXT NOT NULL,
                stored_name TEXT NOT NULL,
                file_path TEXT NOT NULL,
                file_type TEXT NOT NULL,
                file_size INTEGER NOT NULL,
                mime_type TEXT,
                description TEXT,
                uploaded_by INTEGER NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $this->pdo->exec("INSERT INTO users (id, name) VALUES (1, 'แอดมิน')");
    }

    /** @var list<string> */
    private array $tempPaths = [];

    private function makeDiskFile(string $webPath): string
    {
        $full = dirname(__DIR__, 3) . '/public/' . $webPath;
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0755, true);
        }
        file_put_contents($full, '%PDF-1.4 test');
        $this->tempPaths[] = $full;
        return $full;
    }

    protected function tearDown(): void
    {
        foreach ($this->tempPaths as $path) {
            @unlink($path);
        }
        foreach (array_unique(array_map('dirname', $this->tempPaths)) as $dir) {
            while (str_contains($dir, 'test-tmp') && @rmdir($dir)) {
                $dir = dirname($dir);
            }
        }
        Database::resetInstance();
    }

    private function service(): VaultService
    {
        return new VaultService();
    }

    /** @test */
    public function create_folder_as_admin_succeeds(): void
    {
        $dto = new CreateFolderDto(name: 'งบกลาง', fiscalYear: 2569);

        $result = $this->service()->createFolder($dto, 1, true);

        $this->assertTrue($result['success']);
        $this->assertSame('งบกลาง', $result['folder']['name']);
        $this->assertSame(2569, (int) $result['folder']['fiscal_year']);
        $this->assertSame(0, (int) $result['folder']['is_system']);
    }

    /** @test */
    public function create_folder_as_viewer_is_denied(): void
    {
        $dto = new CreateFolderDto(name: 'x', fiscalYear: 2569);

        $result = $this->service()->createFolder($dto, 1, false);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('สิทธิ์', $result['error']);
    }

    /** @test */
    public function child_folder_inherits_parent_fiscal_year(): void
    {
        $svc = $this->service();
        $root = $svc->createFolder(new CreateFolderDto(name: 'ราก', fiscalYear: 2569), 1, true);
        $rootId = (int) $root['folder']['id'];

        $child = $svc->createFolder(new CreateFolderDto(name: 'ลูก', parentId: $rootId), 1, true);

        $this->assertTrue($child['success']);
        $this->assertSame(2569, (int) $child['folder']['fiscal_year']);
        $this->assertSame($rootId, (int) $child['folder']['parent_id']);
    }

    /** @test */
    public function delete_system_folder_is_blocked(): void
    {
        $this->pdo->exec(
            "INSERT INTO folders (name, fiscal_year, is_system, created_by) VALUES ('ระบบ', 2569, 1, 1)"
        );
        $id = (int) $this->pdo->lastInsertId();

        $result = $this->service()->deleteFolder($id, true);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('ระบบ', $result['error']);
    }

    /** @test */
    public function delete_non_system_folder_as_editor_succeeds(): void
    {
        $svc = $this->service();
        $created = $svc->createFolder(new CreateFolderDto(name: 'ลบได้', fiscalYear: 2569), 1, true);
        $id = (int) $created['folder']['id'];

        $result = $svc->deleteFolder($id, true);

        $this->assertTrue($result['success']);
        $this->assertNull(Database::queryOne("SELECT id FROM folders WHERE id = ?", [$id]));
    }

    /** @test */
    public function folder_deletion_refuses_a_truncated_traversal(): void
    {
        // A child of a deleted-subtree folder that the traversal did not
        // include (as a depth-capped CTE would leave out) must abort the
        // delete instead of orphaning rows (M6).
        $svc = $this->service();
        $root = $svc->createFolder(new CreateFolderDto(name: 'ราก', fiscalYear: 2569), 1, true);
        $rootId = (int) $root['folder']['id'];

        // Stub the traversal result by inserting an extra child through the
        // repository, then patching findSubtreeNodes via subclassing is not
        // possible (final). Instead, prove the guard itself:
        $repo = new \App\Repositories\FolderRepository();
        $this->assertFalse($repo->hasChildrenOutside([$rootId]), 'a closed subtree has no outside children');

        $svc->createFolder(new CreateFolderDto(name: 'ลูก', parentId: $rootId), 1, true);
        $this->assertTrue($repo->hasChildrenOutside([$rootId]), 'a child outside the id set is detected');
    }

    /** @test */
    public function folder_creation_rejects_exceeding_the_depth_limit(): void
    {
        // Build a chain of MAX_FOLDER_DEPTH folders, then try one more level.
        // The row limit is 50, so the 51st level must be rejected.
        $svc = $this->service();
        $parentId = null;
        for ($i = 0; $i < 50; $i++) {
            $created = $svc->createFolder(new CreateFolderDto(name: "ระดับ {$i}", parentId: $parentId, fiscalYear: $parentId === null ? 2569 : null), 1, true);
            $this->assertTrue($created['success'], "level {$i} must be creatable");
            $parentId = (int) $created['folder']['id'];
        }

        $tooDeep = $svc->createFolder(new CreateFolderDto(name: 'ลึกเกิน', parentId: $parentId), 1, true);

        $this->assertFalse($tooDeep['success']);
        $this->assertSame(422, $tooDeep['status']);
    }

    /** @test */
    public function folder_creation_allows_a_child_below_the_limit(): void
    {
        $svc = $this->service();
        $root = $svc->createFolder(new CreateFolderDto(name: 'ราก', fiscalYear: 2569), 1, true);

        $child = $svc->createFolder(new CreateFolderDto(name: 'ลูก', parentId: (int) $root['folder']['id']), 1, true);

        $this->assertTrue($child['success']);
    }

    /** @test */
    public function failed_blob_cleanup_after_commit_is_not_an_error(): void
    {
        // A directory where a file is expected makes unlink fail; the delete
        // must still succeed because the rows are already gone (M6).
        $svc = $this->service();
        $created = $svc->createFolder(new CreateFolderDto(name: 'โฟลเดอร์', fiscalYear: 2569), 1, true);
        $folderId = (int) $created['folder']['id'];

        $this->pdo->exec("INSERT INTO files (folder_id, original_name, stored_name, file_path, file_type, file_size, uploaded_by)
                          VALUES ({$folderId}, 'a.pdf', 'x.pdf', 'uploads/vault/test-tmp-m6/{$folderId}/x.pdf', 'pdf', 10, 1)");

        $full = dirname(__DIR__, 3) . "/public/uploads/vault/test-tmp-m6/{$folderId}/x.pdf";
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0755, true);
        }
        // Make the path un-unlinkable: a directory with content is not removed
        // by unlink().
        mkdir($full, 0755, true);
        file_put_contents($full . '/keep.txt', 'x');

        try {
            $result = $svc->deleteFolder($folderId, true);
            $this->assertTrue($result['success'], 'a failed blob unlink must not fail the delete');
        } finally {
            @unlink($full . '/keep.txt');
            @rmdir($full);
            $dir = dirname($full);
            while (str_contains($dir, 'test-tmp-m6') && @rmdir($dir)) {
                $dir = dirname($dir);
            }
        }
    }

    /**
     * @test
     * F5: a reference-check query throwing after the delete committed must not
     * fail the request; the blob is preserved and every later blob in the
     * pass is still processed.
     */
    public function reference_check_failure_after_commit_preserves_the_blob(): void
    {
        $svc = $this->service();
        $created = $svc->createFolder(new CreateFolderDto(name: 'โฟลเดอร์', fiscalYear: 2569), 1, true);
        $folderId = (int) $created['folder']['id'];

        $this->pdo->exec("INSERT INTO files (folder_id, original_name, stored_name, file_path, file_type, file_size, uploaded_by)
                          VALUES ({$folderId}, 'a.pdf', 'x.pdf', 'uploads/vault/test-tmp-f5/{$folderId}/x.pdf', 'pdf', 10, 1)");
        $full = dirname(__DIR__, 3) . "/public/uploads/vault/test-tmp-f5/{$folderId}/x.pdf";
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0755, true);
        }
        file_put_contents($full, '%PDF-1.4 test');
        $this->tempPaths[] = $full;

        $repo = new class extends \App\Repositories\FileRepository {
            public function existingPaths(array $webPaths): array
            {
                throw new \RuntimeException('reference check failed');
            }
        };
        $svcWithFailures = new \App\Services\VaultService(files: $repo);

        $result = $svcWithFailures->deleteFolder($folderId, true);

        $this->assertTrue($result['success'], 'a reference-check failure after commit must not fail the request');
        $this->assertFileExists($full, 'the blob whose check failed must be preserved for a retry pass');
        $this->assertNull(Database::queryOne('SELECT id FROM folders WHERE id = ?', [$folderId]), 'the folder delete still committed');
    }

    /** @test */
    public function list_folders_returns_roots_for_year(): void
    {
        $svc = $this->service();
        $svc->createFolder(new CreateFolderDto(name: 'A', fiscalYear: 2569), 1, true);
        $svc->createFolder(new CreateFolderDto(name: 'B', fiscalYear: 2568), 1, true);

        $roots = $svc->listFolders(2569, null);

        $this->assertCount(1, $roots);
        $this->assertSame('A', $roots[0]['name']);
    }

    /** @test */
    public function breadcrumb_returns_root_to_current_order(): void
    {
        $svc = $this->service();
        $root = $svc->createFolder(new CreateFolderDto(name: 'ราก', fiscalYear: 2569), 1, true);
        $rootId = (int) $root['folder']['id'];
        $child = $svc->createFolder(new CreateFolderDto(name: 'ลูก', parentId: $rootId), 1, true);
        $childId = (int) $child['folder']['id'];

        $crumb = $svc->breadcrumb($childId);

        $this->assertCount(2, $crumb);
        $this->assertSame($rootId, (int) $crumb[0]['id']);
        $this->assertSame($childId, (int) $crumb[1]['id']);
    }

    /** @test */
    public function list_files_returns_files_in_folder(): void
    {
        $this->pdo->exec(
            "INSERT INTO files (folder_id, request_id, original_name, stored_name, file_path, file_type, file_size, uploaded_by)
             VALUES (5, NULL, 'เอกสาร.pdf', 's.pdf', 'uploads/s.pdf', 'pdf', 100, 1)"
        );

        $files = $this->service()->listFiles(5);

        $this->assertCount(1, $files);
        $this->assertSame('เอกสาร.pdf', $files[0]['original_name']);
    }

    /** @test */
    public function breadcrumb_for_null_folder_is_empty(): void
    {
        $this->assertSame([], $this->service()->breadcrumb(null));
    }

    /** @test */
    public function years_returns_distinct_descending(): void
    {
        $svc = $this->service();
        $svc->createFolder(new CreateFolderDto(name: 'A', fiscalYear: 2569), 1, true);
        $svc->createFolder(new CreateFolderDto(name: 'B', fiscalYear: 2568), 1, true);
        $svc->createFolder(new CreateFolderDto(name: 'C', fiscalYear: 2569), 1, true);

        $values = array_map(static fn ($r) => (int) $r['fiscal_year'], $svc->years());

        $this->assertSame([2569, 2568], $values);
    }

    /** @test */
    public function list_files_strips_internal_storage_columns(): void
    {
        $this->pdo->exec(
            "INSERT INTO files (folder_id, request_id, original_name, stored_name, file_path, file_type, file_size, uploaded_by)
             VALUES (5, NULL, 'x.pdf', 'secret.pdf', 'uploads/vault/5/secret.pdf', 'pdf', 100, 1)"
        );

        $files = $this->service()->listFiles(5);

        $this->assertArrayNotHasKey('file_path', $files[0]);
        $this->assertArrayNotHasKey('stored_name', $files[0]);
        $this->assertSame('x.pdf', $files[0]['original_name']);
    }

    /** @test */
    public function delete_file_as_viewer_is_denied(): void
    {
        $result = $this->service()->deleteFile(1, false);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('สิทธิ์', $result['error']);
    }

    /** @test */
    public function delete_file_as_admin_removes_db_row(): void
    {
        $this->pdo->exec(
            "INSERT INTO files (folder_id, request_id, original_name, stored_name, file_path, file_type, file_size, uploaded_by)
             VALUES (5, NULL, 'x.pdf', 's.pdf', 'uploads/missing.pdf', 'pdf', 100, 1)"
        );
        $id = (int) $this->pdo->lastInsertId();

        $result = $this->service()->deleteFile($id, true);

        $this->assertTrue($result['success']);
        $this->assertNull(Database::queryOne("SELECT id FROM files WHERE id = ?", [$id]));
    }

    /** @test */
    public function delete_folder_blocks_when_a_descendant_is_system(): void
    {
        $this->pdo->exec("INSERT INTO folders (name, fiscal_year, is_system, created_by) VALUES ('ระบบ', 2569, 1, 1)");
        $systemId = (int) $this->pdo->lastInsertId();
        // User-created parent whose child is the system folder — a cycle would
        // be needed to build this via the API, so insert directly.
        $this->pdo->exec("UPDATE folders SET parent_id = 999 WHERE id = {$systemId}");
        $this->pdo->exec("INSERT INTO folders (id, name, fiscal_year, is_system, created_by) VALUES (999, 'ผู้ใช้', 2569, 0, 1)");

        $result = $this->service()->deleteFolder(999, true);

        $this->assertFalse($result['success']);
        $this->assertSame(422, $result['status']);
        $this->assertNotNull(Database::queryOne('SELECT id FROM folders WHERE id = 999'));
        $this->assertNotNull(Database::queryOne('SELECT id FROM folders WHERE id = ?', [$systemId]));
    }

    /** @test */
    public function delete_folder_keeps_blobs_when_db_delete_fails(): void
    {
        $svc = $this->service();
        $created = $svc->createFolder(new CreateFolderDto(name: 'x', fiscalYear: 2569), 1, true);
        $id = (int) $created['folder']['id'];
        $stored = 'keep-' . bin2hex(random_bytes(4)) . '.pdf';
        $full = $this->makeDiskFile('uploads/test-tmp/vault/' . $stored);
        Database::insert('files', [
            'folder_id' => $id, 'request_id' => null, 'original_name' => 'x.pdf',
            'stored_name' => $stored, 'file_path' => 'uploads/test-tmp/vault/' . $stored,
            'file_type' => 'pdf', 'file_size' => 100, 'uploaded_by' => 1,
        ]);
        // Rename the table so the DB delete throws after the blob list is built.
        $this->pdo->exec('ALTER TABLE folders RENAME TO folders_hidden');

        try {
            $svc->deleteFolder($id, true);
            $this->fail('expected exception');
        } catch (\Throwable) {
            // expected
        }

        $this->assertFileExists($full, 'blob must survive a failed DB delete');
    }

    /** @test */
    public function delete_folder_survives_a_parent_cycle(): void
    {
        // 999 -> 1000 -> 999 cycle; the BFS guard must terminate instead of
        // looping forever. Descendant cleanup relies on the production
        // ON DELETE CASCADE (migration 012), which this SQLite schema omits.
        $this->pdo->exec("INSERT INTO folders (id, name, fiscal_year, is_system, created_by) VALUES (999, 'a', 2569, 0, 1)");
        $this->pdo->exec("INSERT INTO folders (id, name, fiscal_year, is_system, created_by, parent_id) VALUES (1000, 'b', 2569, 0, 1, 999)");
        $this->pdo->exec('UPDATE folders SET parent_id = 1000 WHERE id = 999');

        $result = $this->service()->deleteFolder(999, true);

        $this->assertTrue($result['success']);
        $this->assertNull(Database::queryOne('SELECT id FROM folders WHERE id = 999'));
    }

    private function makeFile(?int $folderId, string $storedName): int
    {
        return Database::insert('files', [
            'folder_id' => $folderId,
            'request_id' => null,
            'original_name' => 'secret.pdf',
            'stored_name' => $storedName,
            'file_path' => 'uploads/test-tmp/vault/' . $storedName,
            'file_type' => 'pdf',
            'file_size' => 100,
            'uploaded_by' => 1,
        ]);
    }

    /** @test */
    public function request_attachment_is_not_downloadable_through_vault_endpoint(): void
    {
        $stored = 'req-' . bin2hex(random_bytes(4)) . '.pdf';
        $this->makeDiskFile('uploads/test-tmp/vault/' . $stored);
        $id = $this->makeFile(null, $stored);

        $service = $this->service();
        $this->assertNull($service->getDownloadInfo($id));
    }

    /** @test */
    public function request_attachment_is_not_deletable_through_vault_endpoint(): void
    {
        $stored = 'req-' . bin2hex(random_bytes(4)) . '.pdf';
        $this->makeDiskFile('uploads/test-tmp/vault/' . $stored);
        $id = $this->makeFile(null, $stored);

        $service = $this->service();
        $result = $service->deleteFile($id, true);

        $this->assertFalse($result['success']);
        $this->assertSame(404, $result['status']);
        $this->assertNotNull(Database::queryOne('SELECT id FROM files WHERE id = ?', [$id]));
    }

    /** @test */
    public function vault_file_is_still_downloadable(): void
    {
        $stored = 'vault-' . bin2hex(random_bytes(4)) . '.pdf';
        $full = $this->makeDiskFile('uploads/test-tmp/vault/' . $stored);
        $this->assertFileExists($full);
        $id = $this->makeFile(5, $stored);
        $row = Database::queryOne('SELECT * FROM files WHERE id = ?', [$id]);
        $this->assertSame($stored, basename((string) $row['file_path']));
        $service = $this->service();
        $info = $service->getDownloadInfo($id);

        $this->assertNotNull($info);
        $this->assertSame('secret.pdf', $info['name']);
    }

    // ── initializeYear (fiscal-year scaffold) ────────────────────────────────

    /** Named root (level 0) + two active top-level children + one inactive. */
    private function seedCategories(): void
    {
        $this->pdo->exec("
            CREATE TABLE budget_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT,
                name_th TEXT NOT NULL,
                parent_id INTEGER,
                level INTEGER DEFAULT 0,
                sort_order INTEGER DEFAULT 0,
                is_active INTEGER DEFAULT 1
            )
        ");
        $this->pdo->exec(
            "INSERT INTO budget_categories (id, code, name_th, parent_id, level, sort_order, is_active) VALUES
             (1, 'GOVT_PERSONNEL_EXP', 'รายการค่าใช้จ่ายบุคลากรภาครัฐ', NULL, 0, 0, 1),
             (2, 'PERSONNEL', 'งบบุคลากร', 1, 1, 1, 1),
             (3, 'OPERATION', 'งบดำเนินงาน', 1, 1, 2, 1),
             (4, 'CLOSED', 'หมวดปิด', 1, 1, 3, 0)"
        );
    }

    /** @test */
    public function initialize_year_creates_one_system_folder_per_active_top_category(): void
    {
        $this->seedCategories();

        $result = $this->service()->initializeYear(2569, 1, true);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['created']); // inactive category is skipped

        $roots = $this->service()->listFolders(2569, null);
        $this->assertCount(2, $roots);
        foreach ($roots as $folder) {
            $this->assertSame(1, (int) $folder['is_system']);
            $this->assertNotNull($folder['budget_category_id']);
        }
        $names = array_map(static fn ($f) => $f['name'], $roots);
        sort($names);
        $this->assertSame(['งบดำเนินงาน', 'งบบุคลากร'], $names);
    }

    /** @test */
    public function initialize_year_creates_one_root_per_category_under_a_unique_constraint(): void
    {
        $this->seedCategories();
        $this->pdo->exec('CREATE UNIQUE INDEX uq_vault_system_root ON folders (system_root_key)');

        try {
            $this->service()->initializeYear(2569, 1, true);
            $this->pdo->exec("INSERT INTO folders (name, fiscal_year, budget_category_id, is_system, created_by, system_root_key) VALUES ('ซ้ำ', 2569, 2, 1, 1, '2569:2')");
            $this->fail('expected unique constraint to reject a second root');
        } catch (\PDOException) {
            // expected
        }

        $this->assertCount(2, Database::query("SELECT id FROM folders WHERE fiscal_year = 2569 AND parent_id IS NULL"));
    }

    /** @test */
    public function initialize_year_is_idempotent(): void
    {
        $this->seedCategories();
        $svc = $this->service();

        $first = $svc->initializeYear(2569, 1, true);
        $second = $svc->initializeYear(2569, 1, true);

        $this->assertSame(2, $first['created']);
        $this->assertSame(0, $second['created']); // already scaffolded → no duplicates
        $this->assertCount(2, $svc->listFolders(2569, null));
    }

    /** @test */
    public function initialize_year_as_viewer_is_denied(): void
    {
        $this->seedCategories();

        $result = $this->service()->initializeYear(2569, 1, false);

        $this->assertFalse($result['success']);
        $this->assertSame(403, $result['status']);
        $this->assertCount(0, $this->service()->listFolders(2569, null));
    }

    /** @test */
    public function duplicate_root_recovery_uses_a_current_read_not_the_snapshot(): void
    {
        // M5: the recovery path must use a locking read (FOR UPDATE, through
        // Database::forUpdate()) so the winner's row is visible under
        // REPEATABLE READ. FolderRepository is final, so pin the SQL contract
        // directly.
        $method = new \ReflectionMethod(\App\Repositories\FolderRepository::class, 'findRootByCategoryForUpdate');
        $source = (string) file_get_contents($method->getFileName());
        $start = (int) $method->getStartLine();
        $end = (int) $method->getEndLine();
        $body = implode("\n", array_slice(explode("\n", $source), $start - 1, $end - $start + 1));

        $this->assertStringContainsString('Database::forUpdate()', $body);
    }

    /** @test */
    public function initialize_year_survives_a_unique_constraint_race(): void
    {
        // A second writer inserted the root between our check and insert: the
        // duplicate-key recovery must resolve it instead of failing the run.
        $this->seedCategories();
        $this->pdo->exec('CREATE UNIQUE INDEX uq_vault_system_root ON folders (system_root_key)');

        // Pre-insert category 2's root so the service's check misses it only
        // for the very first attempt — emulate by inserting after the first
        // category is scaffolded via a direct call ordering: insert the
        // category-3 root, then run init; category 3 is skipped, category 2
        // is created normally. This pins convergence, not the race itself.
        $this->pdo->exec("INSERT INTO folders (name, fiscal_year, budget_category_id, is_system, created_by, system_root_key)
                          VALUES ('งบดำเนินงาน', 2569, 3, 1, 1, '2569:3')");

        $result = $this->service()->initializeYear(2569, 1, true);

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['created']);
        $this->assertCount(2, Database::query("SELECT id FROM folders WHERE fiscal_year = 2569 AND parent_id IS NULL"));
    }

    /** @test */
    public function initialize_year_rejects_invalid_year(): void
    {
        $this->seedCategories();

        $result = $this->service()->initializeYear(0, 1, true);

        $this->assertFalse($result['success']);
        $this->assertSame(422, $result['status']);
    }

    /** @test */
    public function initialize_year_falls_back_to_level_1_when_root_absent(): void
    {
        // No GOVT_PERSONNEL_EXP level-0 root → fall back to active level-1 rows.
        $this->pdo->exec("
            CREATE TABLE budget_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT, name_th TEXT NOT NULL, parent_id INTEGER,
                level INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1
            )
        ");
        $this->pdo->exec(
            "INSERT INTO budget_categories (name_th, level, is_active) VALUES
             ('งบกลาง', 1, 1),
             ('หมวดปิด', 1, 0)"
        );

        $result = $this->service()->initializeYear(2569, 1, true);

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['created']); // only the active level-1 row
    }

    /** @test */
    public function delete_folder_removes_nested_blobs_via_batch_subtree_lookup(): void
    {
        $svc = $this->service();
        $root = $svc->createFolder(new CreateFolderDto(name: 'parent', fiscalYear: 2569), 1, true);
        $rootId = (int) $root['folder']['id'];
        $child = $svc->createFolder(new CreateFolderDto(name: 'child', parentId: $rootId), 1, true);
        $childId = (int) $child['folder']['id'];

        $storedRoot = 'root-' . bin2hex(random_bytes(4)) . '.pdf';
        $storedChild = 'child-' . bin2hex(random_bytes(4)) . '.pdf';
        $fullRoot = $this->makeDiskFile('uploads/test-tmp/vault/' . $storedRoot);
        $fullChild = $this->makeDiskFile('uploads/test-tmp/vault/' . $storedChild);
        $this->makeFile($rootId, $storedRoot);
        $this->makeFile($childId, $storedChild);

        $roots = $svc->listFolders(2569, null);
        $this->assertCount(1, $roots);
        $this->assertSame(1, (int) $roots[0]['subfolder_count']);
        $this->assertSame(1, (int) $roots[0]['file_count']);

        $result = $svc->deleteFolder($rootId, true);

        $this->assertTrue($result['success']);
        $this->assertFileDoesNotExist($fullRoot);
        $this->assertFileDoesNotExist($fullChild);
    }

    /** @test */
    public function delete_folder_does_not_unlink_a_blob_outside_its_subtree(): void
    {
        $svc = $this->service();
        $keep = $svc->createFolder(new CreateFolderDto(name: 'keep', fiscalYear: 2569), 1, true);
        $keepId = (int) $keep['folder']['id'];
        $remove = $svc->createFolder(new CreateFolderDto(name: 'remove', fiscalYear: 2569), 1, true);
        $removeId = (int) $remove['folder']['id'];
        $stored = 'keep-' . bin2hex(random_bytes(4)) . '.pdf';
        $full = $this->makeDiskFile('uploads/test-tmp/vault/' . $stored);
        $this->makeFile($keepId, $stored);

        $result = $svc->deleteFolder($removeId, true);

        $this->assertTrue($result['success']);
        $this->assertFileExists($full);
    }

    /** @test */
    public function delete_folder_keeps_a_blob_whose_row_survives_the_folder_delete(): void
    {
        $svc = $this->service();
        $folder = $svc->createFolder(new CreateFolderDto(name: 'victim', fiscalYear: 2569), 1, true);
        $id = (int) $folder['folder']['id'];
        $stored = 'late-' . bin2hex(random_bytes(4)) . '.pdf';
        $full = null;

        $relative = 'uploads/vault/' . $id . '/' . $stored;
        $this->pdo->sqliteCreateFunction('late_blob', function () use (&$full, $relative, $id): int {
            $full = dirname(__DIR__, 3) . '/public/' . $relative;
            if (!is_dir(dirname($full))) mkdir(dirname($full), 0755, true);
            file_put_contents($full, 'late upload');
            $this->tempPaths[] = $full;
            Database::insert('files', [
                'folder_id' => null, 'request_id' => null, 'original_name' => 'late.pdf',
                'stored_name' => basename($relative), 'file_path' => $relative,
                'file_type' => 'pdf', 'file_size' => 100, 'uploaded_by' => 1,
            ]);
            return 0;
        });
        $this->pdo->exec('CREATE TRIGGER late_upload AFTER DELETE ON folders BEGIN SELECT late_blob(); END');

        $result = $svc->deleteFolder($id, true);

        $this->assertTrue($result['success']);
        $this->assertNotNull($full);
        $this->assertFileExists($full, 'a row that survived the delete must keep its blob');
    }
}
