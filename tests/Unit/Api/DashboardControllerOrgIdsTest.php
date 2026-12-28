<?php

declare(strict_types=1);

namespace Tests\Unit\Api;

use App\Api\Controllers\DashboardController;
use App\Api\Responses\ApiResponse;
use App\Core\Jwt;
use App\Dtos\OrgIdsParser;
use Tests\Unit\Services\BudgetSnapshotFixture;
use Tests\Unit\Services\RbacSqliteTestCase;

final class DashboardControllerOrgIdsTest extends RbacSqliteTestCase
{
    use BudgetSnapshotFixture;

    private int $dept;
    private int $divA;
    private int $divB;
    private int $subA;
    private int $otherOrg;
    private array $admin;
    private array $viewerA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createBudgetMonthlySnapshotsTable($this->pdo);
        $this->pdo->exec('CREATE TABLE budget_trackings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fiscal_year INTEGER,
            organization_id INTEGER,
            record_month INTEGER,
            allocated REAL DEFAULT 0,
            transfer REAL DEFAULT 0,
            disbursed REAL DEFAULT 0,
            pending REAL DEFAULT 0,
            po REAL DEFAULT 0
        )');

        $this->dept = $this->makeOrg(null, 1);
        $this->divA = $this->makeOrg($this->dept, 2);
        $this->divB = $this->makeOrg($this->dept, 2);
        $this->subA = $this->makeOrg($this->divA, 3);
        $this->otherOrg = $this->makeOrg(null, 2);

        $this->pdo->exec("INSERT INTO budget_trackings (fiscal_year, organization_id, record_month, allocated, transfer, disbursed, pending, po) VALUES
            (2569, {$this->divA}, 1, 100, 0, 40, 0, 0),
            (2569, {$this->subA}, 1, 25, 0, 10, 0, 0),
            (2569, {$this->divB}, 1, 200, 0, 80, 0, 0),
            (2569, {$this->otherOrg}, 1, 999, 0, 500, 0, 0)");

        $this->admin = $this->makeAdmin();
        $this->viewerA = $this->viewerFor($this->divA);
        $_GET = ['year' => '2569'];
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_AUTHORIZATION']);
        $_GET = [];
        ApiResponse::$lastBody = null;
        ApiResponse::$lastStatus = null;
        parent::tearDown();
    }

    public function testParserAcceptsSingleMultiAndDeduplicates(): void
    {
        self::assertSame(
            ['ok' => true, 'ids' => null, 'error' => null, 'field' => null],
            OrgIdsParser::parse(null, null),
        );
        self::assertSame(
            ['ok' => true, 'ids' => [19], 'error' => null, 'field' => null],
            OrgIdsParser::parse(null, '19'),
        );
        self::assertSame(
            ['ok' => true, 'ids' => [19, 8, 49], 'error' => null, 'field' => null],
            OrgIdsParser::parse('19, 8,19,49', null),
        );
    }

    public function testParserRejectsMalformedValues(): void
    {
        foreach (['abc', '0', '-1', '19,,8', '19,abc', '19,0'] as $bad) {
            $res = OrgIdsParser::parse($bad, null);
            self::assertFalse($res['ok'], "Expected invalid for {$bad}");
            self::assertSame('org_ids', $res['field']);
        }

        $singleBad = OrgIdsParser::parse(null, '0');
        self::assertFalse($singleBad['ok']);
        self::assertSame('org_id', $singleBad['field']);
    }

    public function testSummaryWithOrgIdsAggregatesSelectedDivisionsAndDescendants(): void
    {
        $this->actingAs($this->admin);
        $_GET['org_ids'] = "{$this->divA},{$this->divB}";

        $this->callSummary();

        self::assertSame(200, ApiResponse::$lastStatus);
        // divA (100) + subA (25) + divB (200) = 325; otherOrg (999) excluded
        self::assertSame(325.0, (float) ApiResponse::$lastBody['data']['allocated']);
        self::assertSame(130.0, (float) ApiResponse::$lastBody['data']['disbursed']);
    }

    public function testSummaryWithParentAndChildDoesNotDoubleCount(): void
    {
        $this->actingAs($this->admin);
        $_GET['org_ids'] = "{$this->divA},{$this->subA}";

        $this->callSummary();

        self::assertSame(200, ApiResponse::$lastStatus);
        // divA (100) + subA (25) = 125 (subA counted once)
        self::assertSame(125.0, (float) ApiResponse::$lastBody['data']['allocated']);
    }

    public function testSummaryKeepsLegacySingleOrgIdSupport(): void
    {
        $this->actingAs($this->admin);
        $_GET['org_id'] = (string) $this->divA;

        $this->callSummary();

        self::assertSame(200, ApiResponse::$lastStatus);
        self::assertSame(125.0, (float) ApiResponse::$lastBody['data']['allocated']);
    }

    public function testSummaryReturns422OnMalformedOrgIds(): void
    {
        $this->actingAs($this->admin);
        $_GET['org_ids'] = '19,-1';

        $this->callSummary();

        self::assertSame(422, ApiResponse::$lastStatus);
        self::assertArrayHasKey('org_ids', ApiResponse::$lastBody['details']);
    }

    public function testSummaryReturns403WhenAnyRequestedOrgIsOutsideScope(): void
    {
        $this->actingAs($this->viewerA);
        $_GET['org_ids'] = "{$this->divA},{$this->divB}";

        $this->callSummary();

        self::assertSame(403, ApiResponse::$lastStatus);
    }

    public function testSummaryWithExactOrgsExcludesDescendants(): void
    {
        $this->actingAs($this->admin);
        $_GET['org_id'] = (string) $this->divA;
        $_GET['exact_orgs'] = '1';

        $this->callSummary();
        self::assertSame(200, ApiResponse::$lastStatus);
        // Only divA (100), excluding subA (25)
        self::assertSame(100.0, (float) ApiResponse::$lastBody['data']['allocated']);

        $_GET['org_id'] = (string) $this->subA;
        $this->callSummary();
        self::assertSame(200, ApiResponse::$lastStatus);
        // Only subA (25)
        self::assertSame(25.0, (float) ApiResponse::$lastBody['data']['allocated']);
    }

    /** @param array<string,mixed> $user */
    private function actingAs(array $user): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . Jwt::issue((int) $user['id']);
    }

    /** @return array{id:int,role:string} */
    private function viewerFor(int $organizationId): array
    {
        $user = $this->makeUser('viewer');
        $this->grant($user['id'], 'viewer', 'organization', $organizationId);

        return $user;
    }

    private function callSummary(): void
    {
        ob_start();
        (new DashboardController())->summary(false);
        ob_end_clean();
    }
}
