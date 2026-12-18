<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Middleware\AuthMiddleware;
use App\Api\Responses\ApiResponse;
use App\Dtos\BudgetSnapshotQueryDto;
use App\Dtos\ImportBudgetSnapshotDto;
use App\Services\AccessScopeResolver;
use App\Services\BudgetSnapshotService;

/**
 * Cumulative (YTD) snapshot API. Reads are org-scoped by AccessScopeResolver,
 * never by a client-supplied org id; the import needs 'disbursement.record'.
 */
final class BudgetSnapshotController
{
    public function __construct(
        private readonly BudgetSnapshotService $service = new BudgetSnapshotService(),
        private readonly AccessScopeResolver $resolver = new AccessScopeResolver(),
    ) {}

    public function dates(): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = BudgetSnapshotQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $scope = $this->resolver->resolve($user);
            $orgIds = $scope['hasAll'] ? null : $scope['orgIds'];
            ApiResponse::ok($this->service->availableDates($dto->fiscalYear, $orgIds));
        } catch (\Throwable $e) {
            error_log("[BudgetSnapshotController::dates] {$e->getMessage()}");
            ApiResponse::error('ไม่สามารถดึงรายการวันที่ปิดงวดได้', 500);
        }
    }

    public function latest(): void
    {
        $user = AuthMiddleware::require();

        try {
            $dto = BudgetSnapshotQueryDto::fromQueryString();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors);
                return;
            }

            $scope = $this->resolver->resolve($user);
            $orgIds = $scope['hasAll'] ? null : $scope['orgIds'];

            $summary = $this->service->summary($dto->fiscalYear, $orgIds, $dto->asOfDate);
            $series = $this->service->monthlySeries($dto->fiscalYear, $orgIds, $dto->asOfDate);

            ApiResponse::ok([
                'summary' => $summary,
                'monthly_series' => $series,
            ]);
        } catch (\Throwable $e) {
            error_log("[BudgetSnapshotController::latest] {$e->getMessage()}");
            ApiResponse::error('ไม่สามารถดึงข้อมูลผลเบิกจ่ายสะสมได้', 500);
        }
    }

    public function import(): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'disbursement.record')) {
            ApiResponse::forbidden('ไม่มีสิทธิ์นำเข้าข้อมูลผลเบิกจ่ายสะสม');
            return;
        }

        try {
            $dto = ImportBudgetSnapshotDto::fromRequest();
            $errors = $dto->validate();
            if ($errors !== []) {
                ApiResponse::validationFailed($errors);
                return;
            }

            // Legacy admins bypass resolve(), so derive the import scope with
            // orgIdsForPermission (which honours that bypass); a scoped grantee
            // cannot import outside their disbursement.record orgs.
            $allowedOrgIds = $this->resolver->orgIdsForPermission($user, 'disbursement.record');

            $result = $this->service->import($dto->rows, $dto->dryRun, $allowedOrgIds);
            // A dry run still returns the row-level diff alongside per-row
            // errors so the dialog can show unmatched rows before confirming;
            // a real write with errors stays a 422.
            if ($result['errors'] !== [] && !$dto->dryRun) {
                ApiResponse::validationFailed($result['errors']);
                return;
            }

            // PR-03: echo the client file hash so the dialog can prove the
            // preview it confirmed is the file the server wrote.
            $result['client_content_hash'] = $dto->contentHash;
            ApiResponse::ok($result);
        } catch (\Throwable $e) {
            error_log("[BudgetSnapshotController::import] {$e->getMessage()}");
            ApiResponse::error('นำเข้าข้อมูลผลเบิกจ่ายสะสมไม่สำเร็จ', 500);
        }
    }

    /** PR-03: roll back one imported batch; later edits are never overwritten. */
    public function rollback(): void
    {
        $user = AuthMiddleware::require();
        if (!$this->resolver->can($user, 'disbursement.record')) {
            ApiResponse::forbidden('ไม่มีสิทธิ์ย้อนชุดข้อมูลผลเบิกจ่ายสะสม');
            return;
        }

        try {
            $body = file_get_contents('php://input');
            $raw = ($body !== false && $body !== '')
                ? json_decode($body, true)
                : [];
            $batchId = is_array($raw) && is_string($raw['batch_id'] ?? null)
                ? strtolower(trim($raw['batch_id']))
                : '';
            if (preg_match('/^[0-9a-f]{64}$/', $batchId) !== 1) {
                ApiResponse::validationFailed([
                    'batch_id' => 'รหัสชุดข้อมูลไม่ถูกต้อง (ต้องเป็น content hash 64 หลัก)',
                ]);
                return;
            }

            ApiResponse::ok($this->service->rollbackBatch($batchId));
        } catch (\Throwable $e) {
            error_log("[BudgetSnapshotController::rollback] {$e->getMessage()}");
            ApiResponse::error('ย้อนชุดข้อมูลผลเบิกจ่ายสะสมไม่สำเร็จ', 500);
        }
    }
}
