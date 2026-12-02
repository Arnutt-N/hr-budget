// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'
import AppLayout from '../AppLayout.vue'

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
    user: { id: 10, role: 'editor', name: 'Delegated Super' },
    logout: vi.fn(),
  }),
}))

vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({
    data: ref({
      is_super_admin: true,
      has_all: true,
      permissions: ['*'],
      org_ids: [],
    }),
  }),
}))

vi.mock('@/queries/useFiscalYears', () => ({
  useCurrentFiscalYear: () => ref(2570),
}))

describe('AppLayout RBAC sidebar gating', () => {
  test('shows admin, users, and roles links when is_super_admin is true even if legacy role is not admin', () => {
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
  })
})
