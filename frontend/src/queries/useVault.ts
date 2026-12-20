import { useQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRef } from 'vue'
import {
  fetchYears,
  fetchVaultCapabilities,
  fetchFolders,
  fetchFiles,
  createFolder,
  deleteFolder,
  uploadVaultFile,
  deleteVaultFile,
  initializeVaultYear,
  type CreateFolderPayload,
} from '@/api/vault'
import { requireData, requireOk } from '@/composables/useApi'

const FOLDERS_KEY = ['vault', 'folders'] as const
const FILES_KEY = ['vault', 'files'] as const

export const vaultCapabilitiesQueryOptions = {
  queryKey: ['vault', 'capabilities'],
  staleTime: 0,
  refetchOnWindowFocus: true,
  queryFn: async () => requireData(await fetchVaultCapabilities(), 'โหลดสิทธิ์คลังเอกสารไม่สำเร็จ'),
}

export function useVaultCapabilities() {
  return useQuery(vaultCapabilitiesQueryOptions)
}

export function useVaultYears(canRead: MaybeRef<boolean>) {
  return useQuery({
    queryKey: ['vault', 'years'],
    enabled: () => toValue(canRead),
    queryFn: async () => {
      const res = await fetchYears()
      return requireData(res, 'โหลดปีงบประมาณไม่สำเร็จ')
    },
  })
}

/** Folders (roots when parentId is null, children otherwise) + breadcrumb. */
export function useVaultFolders(year: MaybeRef<number | undefined>, parentId: MaybeRef<number | null>, canRead: MaybeRef<boolean>) {
  return useQuery({
    queryKey: computed(() => ['vault', 'folders', toValue(year), toValue(parentId)]),
    queryFn: async () => {
      const res = await fetchFolders(toValue(year) as number, toValue(parentId))
      return requireData(res, 'โหลดโฟลเดอร์ไม่สำเร็จ')
    },
    enabled: () => toValue(canRead) && (toValue(year) ?? 0) > 0,
  })
}

/** Files in the current folder. Disabled at the root (parentId null). */
export function useVaultFiles(folderId: MaybeRef<number | null>, canRead: MaybeRef<boolean>) {
  return useQuery({
    queryKey: computed(() => ['vault', 'files', toValue(folderId)]),
    queryFn: async () => {
      const id = toValue(folderId)
      if (id === null) return []
      const res = await fetchFiles(id)
      return requireData(res, 'โหลดไฟล์ไม่สำเร็จ')
    },
    enabled: () => toValue(canRead) && toValue(folderId) !== null,
  })
}

export function useCreateFolder() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (payload: CreateFolderPayload) => {
      const res = await createFolder(payload)
      requireOk(res, 'สร้างโฟลเดอร์ไม่สำเร็จ')
      return res.data
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: FOLDERS_KEY })
      void qc.invalidateQueries({ queryKey: ['vault', 'years'] })
    },
  })
}

export function useInitializeVaultYear() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (year: number) => {
      const res = await initializeVaultYear(year)
      return requireData(res, 'สร้างโครงสร้างโฟลเดอร์ไม่สำเร็จ')
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: FOLDERS_KEY })
      void qc.invalidateQueries({ queryKey: ['vault', 'years'] })
    },
  })
}

export function useDeleteFolder() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteFolder(id)
      requireOk(res, 'ลบโฟลเดอร์ไม่สำเร็จ')
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: FILES_KEY })
      void qc.invalidateQueries({ queryKey: FOLDERS_KEY })
      void qc.invalidateQueries({ queryKey: ['vault', 'years'] })
    },
  })
}

export function useUploadVaultFile() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (vars: { folderId: number; file: File }) => {
      const res = await uploadVaultFile(vars.folderId, vars.file)
      return requireData(res, 'อัปโหลดไม่สำเร็จ')
    },
    onSuccess: (_data, vars) => {
      void qc.invalidateQueries({ queryKey: [...FILES_KEY, vars.folderId] })
      void qc.invalidateQueries({ queryKey: FOLDERS_KEY })
    },
  })
}

export function useDeleteVaultFile() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => {
      const res = await deleteVaultFile(id)
      requireOk(res, 'ลบไฟล์ไม่สำเร็จ')
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: FILES_KEY })
      void qc.invalidateQueries({ queryKey: FOLDERS_KEY })
    },
  })
}
