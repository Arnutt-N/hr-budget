// @vitest-environment happy-dom
import { ref } from 'vue'
import { mount } from '@vue/test-utils'
import PrimeVue from 'primevue/config'
import { beforeEach, describe, expect, test, vi } from 'vitest'
import AppLayout from '../AppLayout.vue'

const confirmAction = vi.fn()
const logout = vi.fn()
const replace = vi.fn()

vi.mock('vue-router', () => ({
  useRoute: () => ({ meta: { title: 'Dashboard' }, path: '/dashboard' }),
  useRouter: () => ({ replace }),
  RouterLink: { template: '<a><slot /></a>' },
  RouterView: { template: '<div />' },
}))

vi.mock('@/composables/useAppConfirm', () => ({
  PRIMARY_CONFIRM_GROUP: 'primary',
  useAppConfirm: () => confirmAction,
}))

vi.mock('@/stores/auth', () => ({
  useAuthStore: () => ({
    user: { name: 'Admin', role: 'admin', permissions: [] },
    logout,
  }),
}))

vi.mock('@/queries/useFiscalYears', () => ({
  useCurrentFiscalYear: () => ref(2569),
}))

vi.mock('@/queries/usePermissions', () => ({
  useMyPermissions: () => ({ can: () => true }),
}))

vi.mock('@/queries/useVault', () => ({
  useVaultCapabilities: () => ({ data: ref({ read: true }) }),
}))

describe('AppLayout logout confirmation', () => {
  beforeEach(() => {
    confirmAction.mockReset()
    logout.mockReset()
    logout.mockResolvedValue(undefined)
    replace.mockReset()
    replace.mockResolvedValue(undefined)
  })

  test('asks confirmation before logging out and logs out on accept', async () => {
    const wrapper = mount(AppLayout, {
      global: {
        plugins: [PrimeVue],
        stubs: {
          Toast: true,
          AppConfirmDialog: true,
          NotificationBell: true,
        },
      },
    })

    const logoutBtn = wrapper.findAll('button').find((b) => b.text().includes('ออกจากระบบ'))
    expect(logoutBtn).toBeDefined()

    await logoutBtn!.trigger('click')

    expect(confirmAction).toHaveBeenCalledTimes(1)
    expect(logout).not.toHaveBeenCalled()

    const opts = confirmAction.mock.calls[0][0]
    expect(opts.tone).toBe('danger')
    expect(opts.header).toBe('ยืนยันการออกจากระบบ')

    await opts.accept()
    expect(logout).toHaveBeenCalledTimes(1)
    expect(replace).toHaveBeenCalledWith({ name: 'login' })
  })
})
