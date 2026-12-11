<?php
declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Core\Database;
use App\Repositories\ApprovalChainRepository;
use App\Services\ApprovalChainService;
use App\Services\NotificationService;

/**
 * Multi-step approval chain: advancement, finalization, rejection, and the
 * wrong-level / out-of-scope guards. Runs on the SQLite fixture.
 */
class ApprovalChainServiceTest extends ApprovalSqliteTestCase
{
    private ApprovalChainService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ApprovalChainService();
        $role = Database::queryOne("SELECT id FROM roles WHERE code = 'approver_division'");
        $perm = Database::queryOne("SELECT id FROM permissions WHERE code = 'request.reject'");
        if ($role !== null && $perm !== null) {
            $this->pdo->exec(
                "INSERT OR IGNORE INTO role_permissions (role_id, permission_id) VALUES ({$role['id']}, {$perm['id']})"
            );
        }
    }

    /** Approver of a given level over an org. */
    private function approver(string $roleCode, int $orgId): array
    {
        $u = $this->makeUser('editor');
        $this->grant($u['id'], $roleCode, 'organization', $orgId);
        return $u;
    }

    /** @test */
    public function division_approval_advances_to_department(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);
        $actor = $this->approver('approver_division', $org);

        $res = $this->service->act($actor, $req, 'approve', null);

        $this->assertTrue($res['ok']);
        $this->assertSame('pending', $res['status']);
        $this->assertSame(2, $res['level']);
    }

    /** @test */
    public function full_chain_finalizes_as_approved(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);

        $r1 = $this->service->act($this->approver('approver_division', $org), $req, 'approve', null);
        $r2 = $this->service->act($this->approver('approver_department', $org), $req, 'approve', null);
        $r3 = $this->service->act($this->approver('approver_ministry', $org), $req, 'approve', null);

        $this->assertSame(2, $r1['level']);
        $this->assertSame(3, $r2['level']);
        $this->assertTrue($r3['ok']);
        $this->assertSame('approved', $r3['status']);
        $this->assertNull($r3['level']);
    }

    /** @test */
    public function final_approval_persists_timestamp_and_notifies_owner(): void
    {
        $owner = $this->makeUser('viewer');
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1, createdBy: $owner['id']);

        $this->service->act($this->approver('approver_division', $org), $req, 'approve', null);
        $this->service->act($this->approver('approver_department', $org), $req, 'approve', null);
        $this->service->act($this->approver('approver_ministry', $org), $req, 'approve', null);

        $row = Database::queryOne('SELECT approved_at, rejected_at FROM budget_requests WHERE id = ?', [$req]);
        $this->assertNotNull($row['approved_at']);
        $this->assertNull($row['rejected_at']);

        $note = Database::queryOne(
            "SELECT * FROM notifications WHERE user_id = ? AND type = 'approved'",
            [$owner['id']]
        );
        $this->assertNotNull($note, 'owner must be notified on final approval');
    }

    /** @test */
    public function rejection_persists_reason_and_notifies_owner(): void
    {
        $owner = $this->makeUser('viewer');
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1, createdBy: $owner['id']);
        $actor = $this->approver('approver_division', $org);

        $this->service->act($actor, $req, 'reject', 'งบไม่เพียงพอ');

        $row = Database::queryOne('SELECT rejected_at, rejected_reason FROM budget_requests WHERE id = ?', [$req]);
        $this->assertNotNull($row['rejected_at']);
        $this->assertSame('งบไม่เพียงพอ', $row['rejected_reason']);

        $note = Database::queryOne(
            "SELECT * FROM notifications WHERE user_id = ? AND type = 'rejected'",
            [$owner['id']]
        );
        $this->assertNotNull($note, 'owner must be notified on rejection');
    }

    /** @test */
    public function rejection_stops_the_chain(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);
        $actor = $this->approver('approver_division', $org);

        $res = $this->service->act($actor, $req, 'reject', 'งบไม่เพียงพอ');

        $this->assertTrue($res['ok']);
        $this->assertSame('rejected', $res['status']);
        $this->assertNull($res['level']);
    }

    /** @test */
    public function wrong_level_role_is_forbidden(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1); // needs approver_division
        $actor = $this->approver('approver_department', $org); // wrong level

        $res = $this->service->act($actor, $req, 'approve', null);

        $this->assertFalse($res['ok']);
        $this->assertSame('forbidden_wrong_level_role', $res['error']);
    }

    /** @test */
    public function out_of_scope_org_is_forbidden(): void
    {
        $org = $this->makeOrg(null, 0);
        $otherOrg = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);
        $actor = $this->approver('approver_division', $otherOrg); // scoped elsewhere

        $res = $this->service->act($actor, $req, 'approve', null);

        $this->assertFalse($res['ok']);
        $this->assertSame('forbidden_out_of_scope', $res['error']);
    }

    /** @test */
    public function super_admin_can_act_at_any_level(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 2); // at department level
        $admin = $this->makeAdmin();

        $res = $this->service->act($admin, $req, 'approve', null);

        $this->assertTrue($res['ok']);
        $this->assertSame(3, $res['level']); // advanced to ministry
    }

    /** @test */
    public function role_in_one_org_and_viewer_in_another_cannot_approve(): void
    {
        $orgA = $this->makeOrg(null, 0);
        $orgB = $this->makeOrg(null, 0);
        $req = $this->makeRequest($orgB, 'pending', 1);
        $actor = $this->makeUser('editor');
        $this->grant($actor['id'], 'approver_division', 'organization', $orgA);
        $this->grant($actor['id'], 'viewer', 'organization', $orgB);

        $res = $this->service->act($actor, $req, 'approve', null);

        $this->assertFalse($res['ok']);
        $this->assertSame('forbidden_out_of_scope', $res['error']);
    }

    /** @test */
    public function approver_grant_in_request_org_can_approve(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);
        $actor = $this->approver('approver_division', $org);
        $this->grant($actor['id'], 'viewer', 'all', null);

        $res = $this->service->act($actor, $req, 'approve', null);

        $this->assertTrue($res['ok']);
    }

    /** @test */
    public function cannot_act_on_non_pending_request(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'approved', null);
        $actor = $this->approver('approver_division', $org);

        $res = $this->service->act($actor, $req, 'approve', null);

        $this->assertFalse($res['ok']);
        $this->assertContains($res['error'], ['not_in_chain', 'not_pending']);
    }

    /** @test */
    public function statusForUser_denies_out_of_scope_non_owner(): void
    {
        $org = $this->makeOrg(null, 0);
        $otherOrg = $this->makeOrg(null, 0);
        $this->makeUser('viewer'); // id=1 (matches makeRequest created_by=1)
        $req = $this->makeRequest($org, 'pending', 1);
        $outsider = $this->makeUser('viewer'); // id=2
        $this->grant($outsider['id'], 'viewer', 'organization', $otherOrg);

        $res = $this->service->statusForUser($outsider, $req);

        $this->assertFalse($res['ok']);
        $this->assertSame('forbidden_out_of_scope', $res['error']);
    }

    /** @test */
    public function statusForUser_allows_org_scoped_viewer(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);
        $viewer = $this->makeUser('viewer');
        $this->grant($viewer['id'], 'viewer', 'organization', $org);

        $res = $this->service->statusForUser($viewer, $req);

        $this->assertTrue($res['ok']);
        $this->assertSame('pending', $res['data']['request_status']);
        $this->assertSame(1, $res['data']['current_level']);
    }

    /** @test */
    public function conditional_update_loses_when_row_already_advanced(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);

        $this->service->act($this->approver('approver_division', $org), $req, 'approve', null);

        $repo = new ApprovalChainRepository();
        $applied = $repo->updateRequestAtLevel($req, 1, ['current_level' => 2]);

        $this->assertFalse($applied, 'stale conditional update must not apply');
        $row = Database::queryOne('SELECT * FROM budget_requests WHERE id = ?', [$req]);
        $this->assertSame(2, (int) $row['current_level']);
        $this->assertCount(1, $this->service->status($req)['history']);
    }

    /** @test */
    public function conditional_update_applies_at_matching_level(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);

        $repo = new ApprovalChainRepository();
        $applied = $repo->updateRequestAtLevel($req, 1, ['current_level' => 2]);

        $this->assertTrue($applied);
        $row = Database::queryOne('SELECT * FROM budget_requests WHERE id = ?', [$req]);
        $this->assertSame(2, (int) $row['current_level']);
    }

    /** @test */
    public function cannot_self_approve_own_request(): void
    {
        $org = $this->makeOrg(null, 0);
        $actor = $this->approver('approver_division', $org);
        $req = $this->makeRequest($org, 'pending', 1, createdBy: $actor['id']);

        $res = $this->service->act($actor, $req, 'approve', null);

        $this->assertFalse($res['ok']);
        $this->assertSame('forbidden_self_approve', $res['error']);
    }

    /** @test */
    public function inactive_middle_level_is_skipped_instead_of_stranding_the_chain(): void
    {
        // Gap: level 2 (department) is disabled; division must hand off
        // straight to ministry (M3).
        $this->pdo->exec("UPDATE approval_levels SET is_active = 0 WHERE level = 2");
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);

        $res = $this->service->act($this->approver('approver_division', $org), $req, 'approve', null);

        $this->assertTrue($res['ok']);
        $this->assertSame(3, $res['level'], 'must skip the inactive level');

        // Final approval at ministry closes the chain.
        $final = $this->service->act($this->approver('approver_ministry', $org), $req, 'approve', null);
        $this->assertTrue($final['ok']);
        $this->assertSame('approved', $final['status']);
    }

    /** @test */
    public function inactive_first_level_moves_submission_to_the_first_active_level(): void
    {
        $this->pdo->exec("UPDATE approval_levels SET is_active = 0 WHERE level = 1");

        $this->assertSame(2, $this->service->firstActiveLevel());
        $repo = new ApprovalChainRepository();
        $this->assertSame(3, $repo->nextLevelAfter(2));
        $this->assertNull($repo->nextLevelAfter(3));
    }

    /** @test */
    public function eligible_approvers_match_role_and_org_subtree(): void
    {
        $root = $this->makeOrg(null, 0);
        $child = $this->makeOrg($root, 1);
        $other = $this->makeOrg(null, 0);

        $rootApprover = $this->approver('approver_division', $root);
        $otherApprover = $this->approver('approver_division', $other); // elsewhere
        $allApprover = $this->makeUser('editor');
        $this->grant($allApprover['id'], 'approver_division', 'all', null);

        $eligible = $this->service->eligibleApproversAt(1, $child);

        $this->assertContains($rootApprover['id'], $eligible, 'ancestor-scoped approver covers the child org');
        $this->assertContains($allApprover['id'], $eligible);
        $this->assertNotContains($otherApprover['id'], $eligible);
    }

    /** @test */
    public function advancing_notifies_the_next_levels_eligible_approvers(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);
        $departmentApprover = $this->approver('approver_department', $org);

        $this->service->act($this->approver('approver_division', $org), $req, 'approve', null);

        $note = Database::queryOne(
            "SELECT * FROM notifications WHERE user_id = ? AND type = 'approval_request'",
            [$departmentApprover['id']]
        );
        $this->assertNotNull($note, 'the next level must be notified when the chain advances (M3)');
    }

    /**
     * @test
     * F4: the decision commits first, so one recipient's delivery failure must
     * not fail the request nor stop the other recipients' notifications, and
     * the committed advance stays visible.
     */
    public function one_recipient_failure_does_not_fail_or_stop_the_advance(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);
        $first = $this->approver('approver_department', $org);
        $second = $this->approver('approver_department', $org);
        $repo = new StubFailingNotificationRepository([$first['id']]);
        $service = new ApprovalChainService(notifications: new NotificationService($repo));

        $res = $service->act($this->approver('approver_division', $org), $req, 'approve', null);

        $this->assertTrue($res['ok'], 'a delivery failure must not turn a committed advance into a failure');
        $this->assertSame(2, $res['level']);
        $this->assertSame(2, (int) Database::queryOne('SELECT current_level FROM budget_requests WHERE id = ?', [$req])['current_level']);
        $this->assertContains($second['id'], $repo->delivered, 'the other recipient still gets notified');
    }

    /**
     * @test
     * F4: recipient lookup runs outside the commit boundary; when it throws,
     * the decision is still committed and the call still reports success.
     */
    public function recipient_lookup_failure_after_commit_does_not_fail_the_advance(): void
    {
        $org = $this->makeOrg(null, 0);
        $req = $this->makeRequest($org, 'pending', 1);
        $repo = new class extends ApprovalChainRepository {
            public function grantsForRoleCode(string $roleCode): array
            {
                throw new \RuntimeException('recipient lookup failed');
            }
        };
        $service = new ApprovalChainService(repo: $repo);

        $res = $service->act($this->approver('approver_division', $org), $req, 'approve', null);

        $this->assertTrue($res['ok'], 'a lookup failure after commit must not fail the advance');
        $this->assertSame(2, (int) Database::queryOne('SELECT current_level FROM budget_requests WHERE id = ?', [$req])['current_level']);
    }
}
