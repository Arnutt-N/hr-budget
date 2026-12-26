import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { buildDocumentTitle } from '@/lib/routeTitle'
import { useAuthStore } from '@/stores/auth'
import { queryClient } from '@/lib/queryClient'
import { myPermissionsQueryOptions } from '@/queries/usePermissions'
import { vaultCapabilitiesQueryOptions } from '@/queries/useVault'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    requiresAdmin?: boolean
    permission?: string
    title?: string
  }
}

const routes: RouteRecordRaw[] = [
  {
    path: '/login',
    name: 'login',
    component: () => import('@/pages/LoginPage.vue'),
    meta: { requiresAuth: false },
  },
  {
    path: '/',
    component: () => import('@/layouts/AppLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      { path: '', redirect: '/dashboard' },
      {
        path: 'dashboard',
        name: 'dashboard',
        component: () => import('@/pages/DashboardPage.vue'),
        meta: { title: 'ภาพรวม (Dashboard)' },
      },
      {
        path: 'requests/create',
        name: 'request-create',
        component: () => import('@/pages/RequestCreatePage.vue'),
        meta: { title: 'สร้างคำของบประมาณ' },
      },
      {
        path: 'requests/:id/edit',
        name: 'request-edit',
        component: () => import('@/pages/RequestEditPage.vue'),
        meta: { title: 'แก้ไขคำของบประมาณ' },
      },
      {
        path: 'requests/:id',
        name: 'request-detail',
        component: () => import('@/pages/RequestDetailPage.vue'),
        meta: { title: 'รายละเอียดคำของบประมาณ' },
      },
      {
        path: 'requests',
        name: 'requests',
        component: () => import('@/pages/RequestListPage.vue'),
        meta: { title: 'คำของบประมาณ' },
      },
      // Disbursement tracking (authed staff — NOT admin-only)
      {
        path: 'disbursements/wizard',
        name: 'disbursement-wizard',
        component: () => import('@/pages/DisbursementWizardPage.vue'),
        meta: { title: 'บันทึกการเบิกจ่าย' },
      },
      {
        path: 'disbursements',
        name: 'disbursements',
        component: () => import('@/pages/DisbursementListPage.vue'),
        meta: { title: 'บันทึกการเบิกจ่าย' },
      },
      // Budget execution report (authed staff — read-only overview + export)
      {
        path: 'budget-execution',
        name: 'budget-execution',
        component: () => import('@/pages/BudgetExecutionPage.vue'),
        meta: { title: 'ผลการเบิกจ่ายงบประมาณ' },
      },
      // Fiscal-code report (report.view — allocation rows org-scoped server-side)
      {
        path: 'fiscal-code-reports',
        name: 'fiscal-code-reports',
        component: () => import('@/pages/FiscalCodeReportPage.vue'),
        meta: { title: 'รหัสงบประมาณ', permission: 'report.view' },
      },
      // Analytics: comparison / forecast vs actual / request vs approved
      // (authed staff — read-only, org-scoped by the backend)
      {
        path: 'analytics',
        name: 'analytics',
        component: () => import('@/pages/AnalyticsPage.vue'),
        meta: { title: 'รายงานวิเคราะห์' },
      },
      {
        path: 'notifications',
        name: 'notifications',
        component: () => import('@/pages/NotificationListPage.vue'),
        meta: { title: 'การแจ้งเตือน' },
      },
      {
        path: 'vault',
        name: 'vault',
        component: () => import('@/pages/DocumentVaultPage.vue'),
        meta: { title: 'คลังเอกสาร' },
      },
      // Plan-vs-actual bridge report (report.view — RBAC org scope server-side)
      {
        path: 'plan-vs-actual',
        name: 'plan-vs-actual',
        component: () => import('@/pages/PlanVsActualPage.vue'),
        meta: { title: 'แผนงบประมาณเทียบผลเบิกจ่าย', permission: 'report.view' },
      },
      // PR 3D budget-document pages (report.view — RBAC org scope server-side)
      {
        path: 'quarterly-plans',
        name: 'quarterly-plans',
        component: () => import('@/pages/QuarterlyPlanPage.vue'),
        meta: { title: 'แผนการใช้จ่ายรายไตรมาส', permission: 'report.view' },
      },
      {
        path: 'commitments',
        name: 'commitments',
        component: () => import('@/pages/CommitmentsPage.vue'),
        meta: { title: 'รายการผูกพันข้ามปี', permission: 'report.view' },
      },
      {
        path: 'mtef',
        name: 'mtef',
        component: () => import('@/pages/MtefOverviewPage.vue'),
        meta: { title: 'ประมาณการรายจ่ายล่วงหน้า (MTEF)', permission: 'report.view' },
      },
      // KPI dashboard (kpi.view — multi-owner org scope enforced by KpiService)
      {
        path: 'kpi',
        name: 'kpi',
        component: () => import('@/pages/KpiDashboardPage.vue'),
        meta: { title: 'ตัวชี้วัดและผลสัมฤทธิ์ (KPI)', permission: 'kpi.view' },
      },
      {
        path: 'kpi/manage',
        name: 'kpi-manage',
        component: () => import('@/pages/KpiManagePage.vue'),
        meta: { title: 'จัดการตัวชี้วัด (KPI)', permission: 'kpi.manage' },
      },
      // Admin pages
      {
        path: 'fiscal-years',
        name: 'fiscal-years',
        component: () => import('@/pages/FiscalYearListPage.vue'),
        meta: { requiresAdmin: true, title: 'จัดการปีงบประมาณ' },
      },
      {
        path: 'organizations',
        name: 'organizations',
        component: () => import('@/pages/OrganizationListPage.vue'),
        meta: { requiresAdmin: true, title: 'จัดการหน่วยงาน' },
      },
      {
        path: 'categories',
        name: 'categories',
        component: () => import('@/pages/CategoryListPage.vue'),
        meta: { requiresAdmin: true, title: 'จัดการประเภทรายจ่าย' },
      },
      {
        path: 'users',
        name: 'users',
        component: () => import('@/pages/UserListPage.vue'),
        meta: { permission: 'user.manage', title: 'จัดการผู้ใช้' },
      },
      {
        path: 'users/:id/access-grants',
        name: 'user-access-grants',
        component: () => import('@/pages/UserAccessGrantsPage.vue'),
        meta: { permission: 'user.manage', title: 'สิทธิ์การเข้าถึงของผู้ใช้' },
      },
      {
        path: 'roles',
        name: 'roles',
        component: () => import('@/pages/RoleListPage.vue'),
        meta: { permission: 'role.manage', title: 'บทบาทและสิทธิ์' },
      },
      {
        path: 'divisions',
        name: 'divisions',
        component: () => import('@/pages/DivisionListPage.vue'),
        meta: { requiresAdmin: true, title: 'จัดการสำนัก/กอง' },
      },
      {
        path: 'capital-items',
        name: 'capital-items',
        component: () => import('@/pages/CapitalItemPage.vue'),
        meta: { requiresAdmin: true, title: 'รายจ่ายประจำ/ลงทุนรายปี' },
      },
      {
        path: 'disbursement-kpi',
        name: 'disbursement-kpi',
        component: () => import('@/pages/DisbursementKpiPage.vue'),
        meta: { requiresAdmin: true, title: 'เป้าหมายการเบิกจ่ายรายปี' },
      },
      {
        path: 'plans',
        name: 'plans',
        component: () => import('@/pages/PlanListPage.vue'),
        meta: { requiresAdmin: true, title: 'จัดการแผนงาน/ผลผลิต' },
      },
      {
        path: 'target-types',
        name: 'target-types',
        component: () => import('@/pages/TargetTypeListPage.vue'),
        meta: { requiresAdmin: true, title: 'จัดการประเภทเป้าหมาย' },
      },
      {
        path: 'targets',
        name: 'targets',
        component: () => import('@/pages/TargetListPage.vue'),
        meta: { requiresAdmin: true, title: 'จัดการเป้าหมายงบประมาณ' },
      },
      // Phase 9 — อัตรากำลังและงบบุคลากร
      {
        path: 'positions',
        name: 'positions',
        component: () => import('@/pages/PositionListPage.vue'),
        meta: { requiresAdmin: true, title: 'อัตรากำลัง' },
      },
      {
        path: 'allowance-types',
        name: 'allowance-types',
        component: () => import('@/pages/AllowanceTypeListPage.vue'),
        meta: { requiresAdmin: true, title: 'แคตตาล็อกเงินเพิ่ม' },
      },
      {
        path: 'salary-scales',
        name: 'salary-scales',
        component: () => import('@/pages/SalaryScaleListPage.vue'),
        meta: { requiresAdmin: true, title: 'อัตราเงินเดือนขั้นต่ำ–ขั้นสูง' },
      },
      {
        path: 'salary-raise-rounds',
        name: 'salary-raise-rounds',
        component: () => import('@/pages/SalaryRaisePage.vue'),
        meta: { requiresAdmin: true, title: 'รอบเลื่อนเงินเดือน' },
      },
      {
        path: 'personnel-budget-policies',
        name: 'personnel-budget-policies',
        component: () => import('@/pages/PersonnelBudgetPolicyPage.vue'),
        meta: { requiresAdmin: true, title: 'นโยบายงบบุคลากร' },
      },
      {
        path: 'vacancy-recruitment',
        name: 'vacancy-recruitment',
        component: () => import('@/pages/VacancyRecruitmentPage.vue'),
        meta: { requiresAdmin: true, title: 'อัตราว่างพร้อมบรรจุ' },
      },
      {
        path: 'personnel-allowances',
        name: 'personnel-allowances',
        component: () => import('@/pages/PersonnelAllowancePage.vue'),
        meta: { requiresAdmin: true, title: 'การรับจริงเงินเพิ่ม' },
      },
      {
        path: 'personnel-assignments',
        name: 'personnel-assignments',
        component: () => import('@/pages/PersonnelAssignmentPage.vue'),
        meta: { requiresAdmin: true, title: 'ไปช่วยราชการ' },
      },
      {
        path: 'compute-budget',
        name: 'compute-budget',
        component: () => import('@/pages/ComputeBudgetPage.vue'),
        meta: { requiresAdmin: true, title: 'คำนวณงบบุคลากร' },
      },
    ],
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    redirect: '/',
  },
]

const router = createRouter({
  // BASE_URL mirrors Vite `base`: '/' for the default/dev build, the
  // subdirectory (e.g. '/hr_budget/public/app/') for the deploy build.
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  // Cookie auth: JS cannot read the token, so on first navigation we ask
  // /auth/me whether a session exists. bootstrap() is a no-op afterwards.
  if (!auth.initialized) {
    await auth.bootstrap()
  }

  const requiresAuth = to.matched.some((r) => r.meta.requiresAuth)

  if (requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  if (to.name === 'login' && auth.isAuthenticated) {
    return { name: 'dashboard' }
  }

  if (to.meta.requiresAdmin && auth.user?.role !== 'admin') {
    return { name: 'dashboard' }
  }

  if (to.name === 'vault') {
    try {
      const capabilities = await queryClient.fetchQuery(vaultCapabilitiesQueryOptions)
      if (capabilities.read !== true) return { name: 'dashboard' }
    } catch {
      return { name: 'dashboard' }
    }
  }

  // Delegated RBAC: an org_admin holding user.manage / role.manage may open
  // those pages even without the legacy global admin role.
  if (to.meta.permission && auth.user?.role !== 'admin') {
    let allowed = false
    try {
      const me = await queryClient.ensureQueryData(myPermissionsQueryOptions)
      allowed = me.is_super_admin || me.permissions.includes(to.meta.permission)
    } catch {
      allowed = false
    }
    if (!allowed) {
      return { name: 'dashboard' }
    }
  }
})

const FALLBACK_TITLE = document.title

function scrollFocusMain(): void {
  const main = document.getElementById('main')
  if (!main) return
  main.scrollTop = 0
  window.scrollTo(0, 0)
  main.focus({ preventScroll: true })
}

router.afterEach((to) => {
  const meta = to.meta.title
  document.title = buildDocumentTitle(typeof meta === 'string' ? meta : undefined, FALLBACK_TITLE)
  scrollFocusMain()
})

export default router
