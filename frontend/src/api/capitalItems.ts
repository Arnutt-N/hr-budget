import { apiFetch } from '@/composables/useApi'
import type { ApiResponse } from '@/types/api'
import type { CapitalItemSettings, SaveCapitalItems } from '@/types/capital-item'

export async function fetchCapitalItems(year: number): Promise<ApiResponse<CapitalItemSettings>> {
  return apiFetch<CapitalItemSettings>(`/capital-items?fiscal_year=${year}`)
}

export async function saveCapitalItems(data: SaveCapitalItems): Promise<ApiResponse<CapitalItemSettings>> {
  return apiFetch<CapitalItemSettings>('/capital-items', { method: 'PUT', body: JSON.stringify(data) })
}
