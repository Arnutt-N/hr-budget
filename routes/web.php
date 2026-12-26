<?php
/**
 * Web Routes
 * 
 * Define all application routes
 */

use App\Core\Router;
// Legacy web remnants (document vault FileController, ThaID login) are
// referenced inline by fully-qualified name below — no top-level `use` needed.
// The budget-execution reporting web routes were retired post-cutover (recover
// from the `pre-budgets-retire` tag); all other web controllers were retired in
// the Phase 6 SPA cutover (recover from the `pre-spa-cutover` tag).
use App\Api\Controllers\AuthController as ApiAuthController;
use App\Api\Controllers\ThaIdController as ApiThaIdController;
use App\Api\Controllers\BudgetRequestController as ApiBudgetRequestController;
use App\Api\Controllers\FiscalYearController as ApiFiscalYearController;
use App\Api\Controllers\PositionController as ApiPositionController;
use App\Api\Controllers\AllowanceTypeController as ApiAllowanceTypeController;
use App\Api\Controllers\SalaryScaleController as ApiSalaryScaleController;
use App\Api\Controllers\SalaryRaiseController as ApiSalaryRaiseController;
use App\Api\Controllers\PersonnelBudgetController as ApiPersonnelBudgetController;
use App\Api\Controllers\PositionAllowanceController as ApiPositionAllowanceController;
use App\Api\Controllers\VacancyRecruitmentController as ApiVacancyRecruitmentController;
use App\Api\Controllers\PersonnelBudgetPolicyController as ApiPersonnelBudgetPolicyController;
use App\Api\Controllers\PersonnelAllowanceController as ApiPersonnelAllowanceController;
use App\Api\Controllers\PersonnelAssignmentController as ApiPersonnelAssignmentController;
use App\Api\Controllers\OrganizationController as ApiOrganizationController;
use App\Api\Controllers\BudgetCategoryController as ApiBudgetCategoryController;
use App\Api\Controllers\UserController as ApiUserController;
use App\Api\Controllers\NotificationController as ApiNotificationController;
use App\Api\Controllers\FileController as ApiFileController;
use App\Api\Controllers\VaultFolderController as ApiVaultFolderController;
use App\Api\Controllers\VaultFileController as ApiVaultFileController;
use App\Api\Controllers\DivisionController as ApiDivisionController;
use App\Api\Controllers\PlanController as ApiPlanController;
use App\Api\Controllers\TargetTypeController as ApiTargetTypeController;
use App\Api\Controllers\BudgetTargetController as ApiBudgetTargetController;
use App\Api\Controllers\CapitalItemController as ApiCapitalItemController;
use App\Api\Controllers\DisbursementKpiController as ApiDisbursementKpiController;
use App\Api\Controllers\DashboardController as ApiDashboardController;
use App\Api\Controllers\BudgetExecutionController as ApiBudgetExecutionController;
use App\Api\Controllers\PlanVsActualController as ApiPlanVsActualController;
use App\Api\Controllers\KpiController as ApiKpiController;
use App\Api\Controllers\QuarterlyPlanController as ApiQuarterlyPlanController;
use App\Api\Controllers\CommitmentController as ApiCommitmentController;
use App\Api\Controllers\MtefController as ApiMtefController;
use App\Api\Controllers\StrategicController as ApiStrategicController;
use App\Api\Controllers\BudgetSnapshotController as ApiBudgetSnapshotController;
use App\Api\Controllers\FiscalCodeReportController as ApiFiscalCodeReportController;
use App\Api\Controllers\AnalyticsController as ApiAnalyticsController;
use App\Api\Controllers\DisbursementSessionController as ApiDisbursementSessionController;
use App\Api\Controllers\DisbursementRecordController as ApiDisbursementRecordController;
use App\Api\Controllers\RoleController as ApiRoleController;
use App\Api\Controllers\PermissionController as ApiPermissionController;
use App\Api\Controllers\AccessGrantController as ApiAccessGrantController;
use App\Api\Controllers\MeController as ApiMeController;
use App\Api\Controllers\ApprovalChainController as ApiApprovalChainController;
use App\Api\Responses\ApiResponse;

// ====== REST API v1 Routes ======
Router::get('/api/v1/health', function () {
    ApiResponse::ok([
        'version' => '0.1.0',
        'time'    => date('c'),
    ]);
});
Router::post('/api/v1/auth/login', [ApiAuthController::class, 'login']);
Router::post('/api/v1/auth/logout', [ApiAuthController::class, 'logout']);
Router::get('/api/v1/auth/me', [ApiAuthController::class, 'me']);

// ThaID (DOPA) OAuth2 — config-gated; status is XHR-JSON, login/callback are
// browser redirects. Dormant unless THAID_* credentials are configured.
Router::get('/api/v1/auth/thaid/status',   [ApiThaIdController::class, 'status']);
Router::get('/api/v1/auth/thaid/flash',    [ApiThaIdController::class, 'flash']);
Router::get('/api/v1/auth/thaid/login',    [ApiThaIdController::class, 'login']);
Router::get('/api/v1/auth/thaid/callback', [ApiThaIdController::class, 'callback']);

// Fiscal Year CRUD
Router::get('/api/v1/fiscal-years', [ApiFiscalYearController::class, 'list']);
Router::post('/api/v1/fiscal-years', [ApiFiscalYearController::class, 'create']);
Router::get('/api/v1/fiscal-years/{id}', [ApiFiscalYearController::class, 'show']);
Router::put('/api/v1/fiscal-years/{id}', [ApiFiscalYearController::class, 'update']);
Router::delete('/api/v1/fiscal-years/{id}', [ApiFiscalYearController::class, 'delete']);
Router::post('/api/v1/fiscal-years/{id}/set-current', [ApiFiscalYearController::class, 'setCurrent']);

// Positions (Phase 9 — อัตรากำลังงบบุคลากร)
Router::get('/api/v1/positions', [ApiPositionController::class, 'list']);
Router::post('/api/v1/positions', [ApiPositionController::class, 'create']);
Router::get('/api/v1/positions/{id}', [ApiPositionController::class, 'show']);
Router::put('/api/v1/positions/{id}', [ApiPositionController::class, 'update']);
Router::delete('/api/v1/positions/{id}', [ApiPositionController::class, 'delete']);
Router::get('/api/v1/positions/{id}/versions', [ApiPositionController::class, 'listVersions']);
Router::post('/api/v1/positions/{id}/versions', [ApiPositionController::class, 'createVersion']);
Router::put('/api/v1/positions/{id}/versions/{versionId}', [ApiPositionController::class, 'updateVersion']);

// Allowance catalog + rates (Phase 9 — เงินเพิ่ม)
Router::get('/api/v1/allowance-types', [ApiAllowanceTypeController::class, 'list']);
Router::post('/api/v1/allowance-types', [ApiAllowanceTypeController::class, 'create']);
Router::get('/api/v1/allowance-types/{id}', [ApiAllowanceTypeController::class, 'show']);
Router::put('/api/v1/allowance-types/{id}', [ApiAllowanceTypeController::class, 'update']);
Router::delete('/api/v1/allowance-types/{id}', [ApiAllowanceTypeController::class, 'delete']);
Router::get('/api/v1/allowance-types/{id}/rates', [ApiAllowanceTypeController::class, 'listRates']);
Router::post('/api/v1/allowance-types/{id}/rates', [ApiAllowanceTypeController::class, 'createRate']);
Router::put('/api/v1/allowance-types/{id}/rates/{rateId}', [ApiAllowanceTypeController::class, 'updateRate']);
Router::delete('/api/v1/allowance-types/{id}/rates/{rateId}', [ApiAllowanceTypeController::class, 'deleteRate']);

// Salary scales (Phase 9 — อัตราเงินเดือนขั้นต่ำ/ขั้นสูง)
Router::get('/api/v1/salary-scales', [ApiSalaryScaleController::class, 'list']);
Router::post('/api/v1/salary-scales', [ApiSalaryScaleController::class, 'create']);
Router::put('/api/v1/salary-scales/{id}', [ApiSalaryScaleController::class, 'update']);
Router::delete('/api/v1/salary-scales/{id}', [ApiSalaryScaleController::class, 'delete']);

// Salary raise rounds + progress (Phase 9 — ตัวตัดสิน actual/estimated)
Router::get('/api/v1/salary-raise-rounds', [ApiSalaryRaiseController::class, 'listRounds']);
Router::post('/api/v1/salary-raise-rounds', [ApiSalaryRaiseController::class, 'createRound']);
Router::post('/api/v1/salary-raise-rounds/{id}/include-in-budget', [ApiSalaryRaiseController::class, 'setIncludeInBudget']);
Router::get('/api/v1/salary-raise-rounds/{id}/progress', [ApiSalaryRaiseController::class, 'listProgress']);
Router::put('/api/v1/salary-raise-rounds/{id}/progress', [ApiSalaryRaiseController::class, 'markProgress']);
Router::post('/api/v1/salary-raise-rounds/{id}/progress/seed-all', [ApiSalaryRaiseController::class, 'seedProgress']);

// Personnel budget computation (Phase 9 — อัตรากำลัง *ผลิต* ยอดลง budget_line_items)
Router::post('/api/v1/personnel-budget/compute', [ApiPersonnelBudgetController::class, 'compute']);

// Position allowances (Phase 9 — สิทธิ์เงินเพิ่มระดับตำแหน่ง)
Router::get('/api/v1/positions/{id}/allowances', [ApiPositionAllowanceController::class, 'listByPosition']);
Router::post('/api/v1/positions/{id}/allowances', [ApiPositionAllowanceController::class, 'create']);
Router::put('/api/v1/positions/{id}/allowances/{allowanceId}', [ApiPositionAllowanceController::class, 'update']);
Router::delete('/api/v1/positions/{id}/allowances/{allowanceId}', [ApiPositionAllowanceController::class, 'delete']);

// Vacancy recruitment (Phase 9 — หลักฐานอัตราว่างพร้อมบรรจุ)
Router::get('/api/v1/vacancy-recruitment', [ApiVacancyRecruitmentController::class, 'list']);
Router::post('/api/v1/vacancy-recruitment', [ApiVacancyRecruitmentController::class, 'create']);
Router::put('/api/v1/vacancy-recruitment/{id}', [ApiVacancyRecruitmentController::class, 'update']);
Router::delete('/api/v1/vacancy-recruitment/{id}', [ApiVacancyRecruitmentController::class, 'delete']);

// Personnel budget policies (Phase 9 — เกณฑ์การคำนวณรายปีงบ)
Router::get('/api/v1/personnel-budget-policies', [ApiPersonnelBudgetPolicyController::class, 'list']);
Router::post('/api/v1/personnel-budget-policies', [ApiPersonnelBudgetPolicyController::class, 'create']);
Router::put('/api/v1/personnel-budget-policies/{id}', [ApiPersonnelBudgetPolicyController::class, 'update']);

// Personnel allowances (Phase 9 — การรับจริงรายคน)
Router::get('/api/v1/personnel-allowances', [ApiPersonnelAllowanceController::class, 'list']);
Router::post('/api/v1/personnel-allowances', [ApiPersonnelAllowanceController::class, 'create']);
Router::put('/api/v1/personnel-allowances/{id}', [ApiPersonnelAllowanceController::class, 'update']);
Router::delete('/api/v1/personnel-allowances/{id}', [ApiPersonnelAllowanceController::class, 'delete']);

// Personnel assignments (Phase 9 — ไปช่วยราชการ)
Router::get('/api/v1/personnel-assignments', [ApiPersonnelAssignmentController::class, 'list']);
Router::post('/api/v1/personnel-assignments', [ApiPersonnelAssignmentController::class, 'create']);
Router::put('/api/v1/personnel-assignments/{id}', [ApiPersonnelAssignmentController::class, 'update']);
Router::delete('/api/v1/personnel-assignments/{id}', [ApiPersonnelAssignmentController::class, 'delete']);

// Organization CRUD
Router::get('/api/v1/organizations', [ApiOrganizationController::class, 'list']);
Router::post('/api/v1/organizations', [ApiOrganizationController::class, 'create']);
Router::get('/api/v1/organizations/{id}', [ApiOrganizationController::class, 'show']);
Router::put('/api/v1/organizations/{id}', [ApiOrganizationController::class, 'update']);
Router::delete('/api/v1/organizations/{id}', [ApiOrganizationController::class, 'delete']);

// ====== RBAC: roles / permissions / access grants (Phase 1) ======
// Effective permissions + org scope of the current user (drives SPA UI).
Router::get('/api/v1/me/permissions', [ApiMeController::class, 'permissions']);
// Permission catalogue (role.manage)
Router::get('/api/v1/permissions', [ApiPermissionController::class, 'list']);
// Role management (role.manage)
Router::get('/api/v1/roles', [ApiRoleController::class, 'list']);
Router::post('/api/v1/roles', [ApiRoleController::class, 'create']);
Router::get('/api/v1/roles/{id}', [ApiRoleController::class, 'show']);
Router::put('/api/v1/roles/{id}', [ApiRoleController::class, 'update']);
Router::delete('/api/v1/roles/{id}', [ApiRoleController::class, 'delete']);
// Per-user access grants (user.manage; org_admin limited to own subtree)
Router::get('/api/v1/users/{id}/access-grants', [ApiAccessGrantController::class, 'listForUser']);
Router::post('/api/v1/users/{id}/access-grants', [ApiAccessGrantController::class, 'create']);
Router::delete('/api/v1/access-grants/{id}', [ApiAccessGrantController::class, 'delete']);

// ====== Multi-step approval chain (Phase 4): กอง → กรม → กระทรวง ======
Router::get('/api/v1/approval-levels', [ApiApprovalChainController::class, 'levels']);
Router::get('/api/v1/requests/{id}/approval', [ApiApprovalChainController::class, 'status']);
Router::post('/api/v1/requests/{id}/approval/approve', [ApiApprovalChainController::class, 'approve']);
Router::post('/api/v1/requests/{id}/approval/reject', [ApiApprovalChainController::class, 'reject']);

// Budget Category CRUD
Router::get('/api/v1/categories', [ApiBudgetCategoryController::class, 'list']);
Router::get('/api/v1/categories/tree', [ApiBudgetCategoryController::class, 'tree']);
Router::post('/api/v1/categories', [ApiBudgetCategoryController::class, 'create']);
Router::get('/api/v1/categories/{id}', [ApiBudgetCategoryController::class, 'show']);
Router::put('/api/v1/categories/{id}', [ApiBudgetCategoryController::class, 'update']);
Router::delete('/api/v1/categories/{id}', [ApiBudgetCategoryController::class, 'delete']);
// Category Items
Router::get('/api/v1/categories/{id}/items', [ApiBudgetCategoryController::class, 'listItems']);
Router::post('/api/v1/categories/{id}/items', [ApiBudgetCategoryController::class, 'createItem']);
Router::put('/api/v1/categories/{categoryId}/items/{itemId}', [ApiBudgetCategoryController::class, 'updateItem']);
Router::delete('/api/v1/categories/{categoryId}/items/{itemId}', [ApiBudgetCategoryController::class, 'deleteItem']);
Router::post('/api/v1/categories/{categoryId}/items/{itemId}/restore', [ApiBudgetCategoryController::class, 'restoreItem']);

// User Management CRUD (admin-only)
Router::get('/api/v1/users', [ApiUserController::class, 'list']);
Router::post('/api/v1/users', [ApiUserController::class, 'create']);
Router::get('/api/v1/users/{id}', [ApiUserController::class, 'show']);
Router::put('/api/v1/users/{id}', [ApiUserController::class, 'update']);
Router::delete('/api/v1/users/{id}', [ApiUserController::class, 'delete']);

// Division CRUD (admin-only)
Router::get('/api/v1/divisions', [ApiDivisionController::class, 'list']);
Router::post('/api/v1/divisions', [ApiDivisionController::class, 'create']);
Router::get('/api/v1/divisions/{id}', [ApiDivisionController::class, 'show']);
Router::put('/api/v1/divisions/{id}', [ApiDivisionController::class, 'update']);
Router::delete('/api/v1/divisions/{id}', [ApiDivisionController::class, 'delete']);

// Budget Plan CRUD (admin-only, soft delete)
Router::get('/api/v1/plans', [ApiPlanController::class, 'list']);
Router::post('/api/v1/plans', [ApiPlanController::class, 'create']);
Router::get('/api/v1/plans/{id}', [ApiPlanController::class, 'show']);
Router::put('/api/v1/plans/{id}', [ApiPlanController::class, 'update']);
Router::delete('/api/v1/plans/{id}', [ApiPlanController::class, 'delete']);

// Target Type CRUD (admin-only)
Router::get('/api/v1/target-types', [ApiTargetTypeController::class, 'list']);
Router::post('/api/v1/target-types', [ApiTargetTypeController::class, 'create']);
Router::get('/api/v1/target-types/{id}', [ApiTargetTypeController::class, 'show']);
Router::put('/api/v1/target-types/{id}', [ApiTargetTypeController::class, 'update']);
Router::delete('/api/v1/target-types/{id}', [ApiTargetTypeController::class, 'delete']);

// Budget Target CRUD (admin-only)
Router::get('/api/v1/targets', [ApiBudgetTargetController::class, 'list']);
Router::post('/api/v1/targets', [ApiBudgetTargetController::class, 'create']);
Router::get('/api/v1/targets/{id}', [ApiBudgetTargetController::class, 'show']);
Router::put('/api/v1/targets/{id}', [ApiBudgetTargetController::class, 'update']);
Router::delete('/api/v1/targets/{id}', [ApiBudgetTargetController::class, 'delete']);

// Dashboard (read-only, any authenticated user)
Router::get('/api/v1/dashboard/summary', [ApiDashboardController::class, 'summary']);
Router::get('/api/v1/dashboard/chart-data', [ApiDashboardController::class, 'chartData']);
Router::get('/api/v1/dashboard/expense-types', [ApiDashboardController::class, 'expenseTypes']);
Router::get('/api/v1/dashboard/disbursement-kpi', [ApiDashboardController::class, 'disbursementKpi']);

// Budget items a fiscal year counts as capital spending (admin setting)
Router::get('/api/v1/capital-items', [ApiCapitalItemController::class, 'show']);
Router::put('/api/v1/capital-items', [ApiCapitalItemController::class, 'update']);

// Quarter targets and budget base of the disbursement KPI (admin setting)
Router::get('/api/v1/disbursement-kpi', [ApiDisbursementKpiController::class, 'show']);
Router::put('/api/v1/disbursement-kpi', [ApiDisbursementKpiController::class, 'update']);

// Budget Execution reporting (read-only, any authenticated user)
Router::get('/api/v1/budget-execution/years', [ApiBudgetExecutionController::class, 'years']);
Router::get('/api/v1/budget-execution/export', [ApiBudgetExecutionController::class, 'export']);
Router::put('/api/v1/budget-execution/default-view', [ApiBudgetExecutionController::class, 'updateDefaultView']);
Router::get('/api/v1/budget-execution', [ApiBudgetExecutionController::class, 'report']);

// Plan vs Actual reporting (read-only, org-scoped per the caller's RBAC grants)
Router::get('/api/v1/plan-vs-actual/summary', [ApiPlanVsActualController::class, 'summary']);
Router::get('/api/v1/plan-vs-actual/hierarchy', [ApiPlanVsActualController::class, 'hierarchy']);
Router::get('/api/v1/plan-vs-actual/export', [ApiPlanVsActualController::class, 'export']);

// KPI module (kpi.view / kpi.manage / kpi.record_actual, multi-owner org scope)
Router::get('/api/v1/kpi/sources', [ApiKpiController::class, 'sources']);
Router::get('/api/v1/kpi/definitions', [ApiKpiController::class, 'listDefinitions']);
Router::post('/api/v1/kpi/definitions', [ApiKpiController::class, 'createDefinition']);
Router::get('/api/v1/kpi/definitions/{id}', [ApiKpiController::class, 'showDefinition']);
Router::put('/api/v1/kpi/definitions/{id}', [ApiKpiController::class, 'updateDefinition']);
Router::delete('/api/v1/kpi/definitions/{id}', [ApiKpiController::class, 'deleteDefinition']);
Router::get('/api/v1/kpi/targets', [ApiKpiController::class, 'listTargets']);
Router::post('/api/v1/kpi/targets', [ApiKpiController::class, 'createTarget']);
Router::get('/api/v1/kpi/targets/{id}', [ApiKpiController::class, 'showTarget']);
Router::put('/api/v1/kpi/targets/{id}', [ApiKpiController::class, 'updateTarget']);
Router::delete('/api/v1/kpi/targets/{id}', [ApiKpiController::class, 'deleteTarget']);
Router::get('/api/v1/kpi/actuals', [ApiKpiController::class, 'listActuals']);
Router::post('/api/v1/kpi/actuals', [ApiKpiController::class, 'createActual']);
Router::put('/api/v1/kpi/actuals/{id}/verify', [ApiKpiController::class, 'verifyActual']);
Router::get('/api/v1/kpi/dashboard', [ApiKpiController::class, 'dashboard']);

// Quarterly spending plans (reads org-scoped; writes need budget.edit)
Router::get('/api/v1/quarterly-plans/vs-actual', [ApiQuarterlyPlanController::class, 'vsActual']);
Router::get('/api/v1/quarterly-plans', [ApiQuarterlyPlanController::class, 'list']);
Router::post('/api/v1/quarterly-plans', [ApiQuarterlyPlanController::class, 'create']);
Router::put('/api/v1/quarterly-plans/{id}', [ApiQuarterlyPlanController::class, 'update']);
Router::delete('/api/v1/quarterly-plans/{id}', [ApiQuarterlyPlanController::class, 'delete']);

// Multi-year commitments (reads org-scoped; writes need budget.edit)
Router::get('/api/v1/commitments/summary', [ApiCommitmentController::class, 'summary']);
Router::get('/api/v1/commitments', [ApiCommitmentController::class, 'list']);
Router::post('/api/v1/commitments', [ApiCommitmentController::class, 'create']);
Router::get('/api/v1/commitments/{id}', [ApiCommitmentController::class, 'show']);
Router::put('/api/v1/commitments/{id}', [ApiCommitmentController::class, 'update']);
Router::delete('/api/v1/commitments/{id}', [ApiCommitmentController::class, 'delete']);

// MTEF projections and outside-budget funds (read-only, org-scoped)
Router::get('/api/v1/mtef/summary', [ApiMtefController::class, 'summary']);
Router::get('/api/v1/mtef/by-agency', [ApiMtefController::class, 'byAgency']);
Router::get('/api/v1/non-budgetary-funds', [ApiMtefController::class, 'nonBudgetaryFunds']);

// Strategic linkage and expenditure nature (read-only, org-scoped)
Router::get('/api/v1/strategic-links', [ApiStrategicController::class, 'strategicLinks']);
Router::get('/api/v1/reports/expenditure-nature', [ApiStrategicController::class, 'expenditureNature']);

// Cumulative (YTD) budget snapshots (reads org-scoped; import needs disbursement.record)
Router::get('/api/v1/budget-snapshots/dates', [ApiBudgetSnapshotController::class, 'dates']);
Router::get('/api/v1/budget-snapshots/latest', [ApiBudgetSnapshotController::class, 'latest']);
Router::post('/api/v1/budget-snapshots/import', [ApiBudgetSnapshotController::class, 'import']);
Router::post('/api/v1/budget-snapshots/rollback', [ApiBudgetSnapshotController::class, 'rollback']);

Router::get('/api/v1/reports/fiscal-codes/years', [ApiFiscalCodeReportController::class, 'years']);
Router::get('/api/v1/reports/fiscal-codes/by-expense-category', [ApiFiscalCodeReportController::class, 'byExpenseCategory']);
Router::get('/api/v1/reports/fiscal-codes/by-activity', [ApiFiscalCodeReportController::class, 'byActivity']);
Router::get('/api/v1/reports/fiscal-codes/by-parent-rollup', [ApiFiscalCodeReportController::class, 'byParentRollup']);
Router::get('/api/v1/reports/fiscal-codes/by-agency', [ApiFiscalCodeReportController::class, 'byAgency']);

// Analytics reporting (read-only, org-scoped per the caller's RBAC grants)
Router::get('/api/v1/analytics/comparison', [ApiAnalyticsController::class, 'comparison']);
Router::get('/api/v1/analytics/forecast', [ApiAnalyticsController::class, 'forecast']);
Router::get('/api/v1/analytics/request-vs-approved', [ApiAnalyticsController::class, 'requestVsApproved']);

// Budget Request CRUD + Approval
Router::get('/api/v1/requests', [ApiBudgetRequestController::class, 'list']);
Router::post('/api/v1/requests', [ApiBudgetRequestController::class, 'create']);
Router::get('/api/v1/requests/{id}', [ApiBudgetRequestController::class, 'show']);
Router::put('/api/v1/requests/{id}', [ApiBudgetRequestController::class, 'update']);
Router::delete('/api/v1/requests/{id}', [ApiBudgetRequestController::class, 'delete']);
Router::post('/api/v1/requests/{id}/submit', [ApiBudgetRequestController::class, 'submit']);
Router::post('/api/v1/requests/{id}/approve', [ApiBudgetRequestController::class, 'approve']);
Router::post('/api/v1/requests/{id}/reject', [ApiBudgetRequestController::class, 'reject']);

// Notifications — static routes before parameterized
Router::get('/api/v1/notifications', [ApiNotificationController::class, 'list']);
Router::get('/api/v1/notifications/unread-count', [ApiNotificationController::class, 'unreadCount']);
Router::post('/api/v1/notifications/read-all', [ApiNotificationController::class, 'markAllRead']);
Router::post('/api/v1/notifications/{id}/read', [ApiNotificationController::class, 'markRead']);

// File Attachments
Router::post('/api/v1/requests/{id}/files', [ApiFileController::class, 'upload']);
Router::get('/api/v1/requests/{id}/files', [ApiFileController::class, 'list']);
Router::get('/api/v1/files/{id}/download', [ApiFileController::class, 'download']);
Router::delete('/api/v1/files/{id}', [ApiFileController::class, 'delete']);

// Document Vault — static / more-specific routes BEFORE parameterized {id}
Router::get('/api/v1/vault/capabilities', [ApiVaultFolderController::class, 'capabilities']);
Router::get('/api/v1/vault/years', [ApiVaultFolderController::class, 'years']);
Router::post('/api/v1/vault/years', [ApiVaultFolderController::class, 'initialize']);
Router::get('/api/v1/vault/folders/tree', [ApiVaultFolderController::class, 'tree']);
Router::get('/api/v1/vault/folders', [ApiVaultFolderController::class, 'listFolders']);
Router::post('/api/v1/vault/folders', [ApiVaultFolderController::class, 'create']);
Router::get('/api/v1/vault/folders/{id}/files', [ApiVaultFolderController::class, 'listFiles']);
Router::post('/api/v1/vault/folders/{id}/files', [ApiVaultFolderController::class, 'upload']);
Router::delete('/api/v1/vault/folders/{id}', [ApiVaultFolderController::class, 'delete']);
Router::get('/api/v1/vault/files/{id}/download', [ApiVaultFileController::class, 'download']);
Router::delete('/api/v1/vault/files/{id}', [ApiVaultFileController::class, 'delete']);

// Disbursement Tracking — static + more-specific routes before parameterized {id}
Router::get('/api/v1/expense-structure', [ApiDisbursementRecordController::class, 'expenseStructure']);
Router::get('/api/v1/disbursement-sessions', [ApiDisbursementSessionController::class, 'list']);
Router::post('/api/v1/disbursement-sessions', [ApiDisbursementSessionController::class, 'create']);
Router::get('/api/v1/disbursement-sessions/{id}/activities', [ApiDisbursementSessionController::class, 'activities']);
Router::get('/api/v1/disbursement-sessions/{id}', [ApiDisbursementSessionController::class, 'show']);
Router::delete('/api/v1/disbursement-sessions/{id}', [ApiDisbursementSessionController::class, 'delete']);
Router::post('/api/v1/disbursement-records', [ApiDisbursementRecordController::class, 'create']);
Router::get('/api/v1/disbursement-records/{id}', [ApiDisbursementRecordController::class, 'show']);
Router::put('/api/v1/disbursement-records/{id}', [ApiDisbursementRecordController::class, 'update']);

// ====== Legacy web remnants — post-cutover (Phase 6) ======
// Everything the Vue SPA replaces (auth login, dashboard, budget-request, admin
// CRUD, tracking/disbursement) was retired in the Phase 6 cutover (recover from
// the `pre-spa-cutover` tag). Budget-execution reporting and the document vault
// were retired afterwards once the SPA reached parity (recover from
// `pre-budgets-retire` / `pre-files-retire`). The only server-rendered web
// surface left is the ThaID login alias; every other path falls through to the
// SPA shell via Router::notFound().

// ThaID login — superseded by the SPA-facing /api/v1/auth/thaid/* flow.
// Kept as a backward-compatible 302 alias to the new entry point.
Router::get('/thaid/login', fn() => Router::redirect('/api/v1/auth/thaid/login'));

// Logout — ThaID still mints a PHP session, so keep a way to clear it. NOT web
// login, which stays retired. POST-only: a GET logout is cross-site forgeable,
// and a link prefetch must never end the session. Revokes the JWT and clears
// its cookie as well as the PHP session.
$logout = function () {
    $token = (string) ($_COOKIE[\App\Api\Middleware\AuthMiddleware::COOKIE_NAME] ?? '');
    if ($token !== '') {
        $payload = \App\Core\Jwt::verify($token);
        if ($payload !== null && isset($payload['jti'])) {
            \App\Core\Jwt::revoke(
                (string) $payload['jti'],
                (int) ($payload['exp'] ?? time() + 3600)
            );
        }
    }
    \App\Core\AuthCookie::clear();
    \App\Core\Auth::logout();
    Router::redirect('/');
};
Router::post('/logout', $logout);
