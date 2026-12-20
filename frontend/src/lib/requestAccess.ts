import type { User } from '@/types/api'
import type { BudgetRequest } from '@/types/budget-request'

const EDITABLE_STATUSES: BudgetRequest['request_status'][] = ['draft', 'saved']

/** Statuses `BudgetRequestService::update` accepts. */
export function isEditableStatus(status: BudgetRequest['request_status']): boolean {
  return EDITABLE_STATUSES.includes(status)
}

/**
 * Whether this user may open the edit form for this request.
 *
 * Mirrors the owner, admin and status checks of `BudgetRequestService::update`.
 * The org-level `request.create` reach stays a server-side check.
 */
export function canEditRequest(
  req: Pick<BudgetRequest, 'created_by' | 'request_status'> | null | undefined,
  user: Pick<User, 'id' | 'role'> | null | undefined,
): boolean {
  if (!req || !user) return false
  return isEditableStatus(req.request_status) && (req.created_by === user.id || user.role === 'admin')
}
