import { useDeleteConfirm } from '@/composables/useDeleteConfirm'
import { useNotify } from '@/composables/useNotify'

interface DeleteMutation<TVariables> {
  mutateAsync: (variables: TVariables) => Promise<unknown>
}

interface DeleteActionOptions {
  success: string
  header?: string
  onDeleted?: () => void
}

export function useDeleteAction<TVariables>(
  mutation: DeleteMutation<TVariables>,
  { success, header, onDeleted }: DeleteActionOptions,
): (message: string, variables: TVariables) => void {
  const confirmDelete = useDeleteConfirm()
  const notify = useNotify()
  return (message, variables) =>
    confirmDelete({
      header,
      message,
      accept: async () => {
        if (await notify.run(mutation.mutateAsync(variables), { success, error: 'ลบไม่สำเร็จ' })) onDeleted?.()
      },
    })
}
