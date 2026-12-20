// @vitest-environment happy-dom
import { describe, expect, test, vi, beforeEach, afterEach } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'
import AppLayout from '../AppLayout.vue'

let mockUser = { id: 1, role: 'admin', name: 'Super Admin' }
let mockPerms = {
  is_super_admin: true,
  has_all: true,
  permissions: ['*'],
  org_ids: [] as number[],
}

vi.mock('vue-router', () => ({
  useRouter: () => ({ replace: vi.fn() }),
  useRoute: () => ({ path: '/dashboard', meta: { title: 'Dashboard' } }),
  RouterLink: {
    props: ['to'],
    template: '<a :href="to"><slot /></a>',
  },
}))

vi.mock('@/stores/auth', () => ({
  useAuthStore: () => ({
    get user() {
      return mockUser
    },
    logout: vi.fn(),
  }),
}))

vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({
    data: ref(mockPerms),
  }),
}))

vi.mock('@/queries/useFiscalYears', () => ({
  useCurrentFiscalYear: () => ref(2570),
}))

vi.mock('@/composables/useAppConfirm', () => ({
  useAppConfirm: () => vi.fn(),
}))

vi.mock('@/queries/useVault', () => ({
  useVaultCapabilities: () => ({ data: ref({ read: true, write: true }) }),
}))

describe('AppLayout RBAC sidebar gating', () => {
  beforeEach(() => {
    mockUser = { id: 1, role: 'admin', name: 'Super Admin' }
    mockPerms = { is_super_admin: true, has_all: true, permissions: ['*'], org_ids: [] }
  })

  test('shows admin, users, and roles links for super_admin', () => {
    const wrapper = mount(AppLayout, {
      global: {
        stubs: {
          Toast: true,
          ConfirmDialog: true,
          NotificationBell: true,
          'router-view': true,
        },
      },
    })

    const hrefs = wrapper.findAll('a').map((a) => a.attributes('href'))
    expect(hrefs).toContain('/fiscal-years')
    expect(hrefs).toContain('/users')
    expect(hrefs).toContain('/roles')
    expect(hrefs).toContain('/fiscal-code-reports')
  })

  test('shows only delegated user management for org_admin without admin links', () => {
    mockUser = { id: 2, role: 'editor', name: 'Org Admin' }
    mockPerms = { is_super_admin: false, has_all: false, permissions: ['user.manage'], org_ids: [10] }

    const wrapper = mount(AppLayout, {
      global: {
        stubs: {
          Toast: true,
          ConfirmDialog: true,
          NotificationBell: true,
          'router-view': true,
        },
      },
    })

    const hrefs = wrapper.findAll('a').map((a) => a.attributes('href'))
    expect(hrefs).toContain('/users')
    expect(hrefs).not.toContain('/fiscal-years')
    expect(hrefs).not.toContain('/roles')
    expect(hrefs).not.toContain('/fiscal-code-reports')
  })

  test('shows the fiscal-code report link to a user holding report.view', () => {
    mockUser = { id: 3, role: 'viewer', name: 'Reporter' }
    mockPerms = { is_super_admin: false, has_all: false, permissions: ['report.view'], org_ids: [] }

    const wrapper = mount(AppLayout, {
      global: {
        stubs: {
          Toast: true,
          ConfirmDialog: true,
          NotificationBell: true,
          'router-view': true,
        },
      },
    })

    const hrefs = wrapper.findAll('a').map((a) => a.attributes('href'))
    expect(hrefs).toContain('/fiscal-code-reports')
  })
})

describe('AppLayout mobile drawer focus', () => {
  function stubMatchMedia(matches: boolean): void {
    vi.stubGlobal('matchMedia', (query: string) => ({
      matches,
      media: query,
      onchange: null,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      addListener: vi.fn(),
      removeListener: vi.fn(),
      dispatchEvent: vi.fn(),
    }))
  }

  function mountLayout() {
    return mount(AppLayout, {
      global: {
        stubs: {
          Toast: true,
          ConfirmDialog: true,
          NotificationBell: true,
          'router-view': true,
        },
      },
    })
  }

  beforeEach(() => {
    mockUser = { id: 1, role: 'admin', name: 'Super Admin' }
    mockPerms = { is_super_admin: true, has_all: true, permissions: ['*'], org_ids: [] }
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  test('marks the closed drawer inert below the lg breakpoint', () => {
    stubMatchMedia(false)
    const wrapper = mountLayout()

    expect(wrapper.get('#app-sidebar').attributes('inert')).toBeDefined()
  })

  test('drops inert while the drawer is open', async () => {
    stubMatchMedia(false)
    const wrapper = mountLayout()

    await wrapper.get('button[aria-label="เปิดเมนู"]').trigger('click')

    expect(wrapper.get('#app-sidebar').attributes('inert')).toBeUndefined()
  })

  test('keeps the sidebar interactive on lg and up', () => {
    stubMatchMedia(true)
    const wrapper = mountLayout()

    expect(wrapper.get('#app-sidebar').attributes('inert')).toBeUndefined()
  })

  test('keeps the sidebar interactive when matchMedia is unavailable', () => {
    vi.stubGlobal('matchMedia', undefined)
    const wrapper = mountLayout()

    expect(wrapper.get('#app-sidebar').attributes('inert')).toBeUndefined()
  })
})
