import { apiFetch } from '@/composables/useApi'
import type { ApiResponse } from '@/types/api'
import type { Organization, CreateOrganization, UpdateOrganization } from '@/types/organization'

export async function fetchOrganizations(page = 1, perPage = 100, orgTypes: readonly string[] = []): Promise<ApiResponse<Organization[]>> {
  const typeFilter = orgTypes.length > 0 ? `&org_types=${orgTypes.map(encodeURIComponent).join(',')}` : ''
  return apiFetch<Organization[]>(`/organizations?page=${page}&per_page=${perPage}${typeFilter}`)
}

export async function fetchOrganizationById(id: number): Promise<ApiResponse<Organization>> {
  return apiFetch<Organization>(`/organizations/${id}`)
}

export async function createOrganization(data: CreateOrganization): Promise<ApiResponse<Organization>> {
  return apiFetch<Organization>('/organizations', { method: 'POST', body: JSON.stringify(data) })
}

export async function updateOrganization(id: number, data: UpdateOrganization): Promise<ApiResponse<Organization>> {
  return apiFetch<Organization>(`/organizations/${id}`, { method: 'PUT', body: JSON.stringify(data) })
}

export async function deleteOrganization(id: number): Promise<ApiResponse<void>> {
  return apiFetch<void>(`/organizations/${id}`, { method: 'DELETE' })
}
