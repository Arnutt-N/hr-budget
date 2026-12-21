// @vitest-environment happy-dom
import { describe, expect, test, vi } from 'vitest'
import { ref } from 'vue'
import { mount } from '@vue/test-utils'
import DocumentVaultPage from '../DocumentVaultPage.vue'

const filesError = ref<Error | null>(null)
const refetchFiles = vi.fn()
const fiscalYearReady = ref(true)

vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }) }))
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }))
vi.mock('@/composables/useDeleteConfirm', () => ({ useDeleteConfirm: () => vi.fn() }))
vi.mock('@/queries/useFiscalYears', () => ({
  useSelectedFiscalYearReady: () => ({
    current: ref(2569),
    selected: ref(2569),
    ready: fiscalYearReady,
    year: ref(2569),
  }),
}))
vi.mock('@/queries/useVault', () => ({
  useVaultCapabilities: () => ({
    data: ref({ read: true, write: true }),
    isPending: ref(false),
    isError: ref(false),
    error: ref(null),
  }),
  useVaultYears: () => ({ data: ref([{ fiscal_year: 2569 }]), isError: ref(false), error: ref(null), refetch: vi.fn() }),
  useVaultFolders: () => ({
    data: ref({ folders: [{ id: 11, name: 'โฟลเดอร์', is_system: 0, subfolder_count: 0, file_count: 1 }], breadcrumb: [] }),
    isLoading: ref(false),
    isError: ref(false),
    error: ref(null),
  }),
  useVaultFiles: () => ({
    data: ref(undefined),
    isLoading: ref(false),
    isError: filesError,
    error: filesError,
    refetch: refetchFiles,
  }),
  useCreateFolder: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useDeleteFolder: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useUploadVaultFile: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useDeleteVaultFile: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
  useInitializeVaultYear: () => ({ mutateAsync: vi.fn(), isPending: ref(false) }),
}))
vi.mock('@/api/vault', () => ({ vaultFileDownloadUrl: (id: number) => `/files/${id}` }))
vi.mock('@/components/QueryErrorState.vue', () => ({
  default: {
    props: ['error', 'retry'],
    template: '<div role="alert">{{ String(error) }}<button @click="retry()">ลองอีกครั้ง</button></div>',
  },
}))

describe('DocumentVaultPage file list failure (M7)', () => {
  test('shows a loading state instead of empty folders before the fiscal-year list settles', () => {
    fiscalYearReady.value = false
    const wrapper = mount(DocumentVaultPage, {
      global: { stubs: { Select: true, DataTable: true, Dialog: true, Tag: true } },
    })
    expect(wrapper.text()).toContain('กำลังโหลดข้อมูลปีงบประมาณ')
    expect(wrapper.text()).not.toContain('ยังไม่มีโฟลเดอร์')
  })

  test('a failed file read shows an error with retry instead of an empty folder', async () => {
    fiscalYearReady.value = true
    filesError.value = new Error('โหลดไฟล์ไม่สำเร็จ')

    const wrapper = mount(DocumentVaultPage, {
      global: { stubs: { Select: true, DataTable: true, Dialog: true, Tag: true } },
    })
    // Open the mocked folder so the files section renders. The button wraps
    // the folder name inside a span, so match the whole button text.
    const folderButton = wrapper.findAll('button').find((b) => b.text().includes('0 โฟลเดอร์'))
    expect(folderButton).toBeDefined()
    await folderButton!.trigger('click')

    const alert = wrapper.get('[role="alert"]')
    expect(alert.text()).toContain('โหลดไฟล์ไม่สำเร็จ')
    await wrapper.findAll('button').find((b) => b.text() === 'ลองอีกครั้ง')!.trigger('click')
    expect(refetchFiles).toHaveBeenCalled()
  })
})
