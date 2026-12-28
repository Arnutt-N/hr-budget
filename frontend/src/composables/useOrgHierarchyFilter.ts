import { computed, ref, watch, type Ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  buildHierarchyModel,
  emptyOrgFilterSelection,
  parseOrgFilterQuery,
  resolveEffectiveOrgIds,
  serializeOrgFilterQuery,
  type OrgFilterSelection,
} from '@/lib/orgHierarchyFilter'
import type { Organization } from '@/types/organization'
import type { MyPermissions } from '@/types/rbac'

/**
 * Shared state, URL query hydration/sync, and RBAC reach computation for
 * pages that render OrgHierarchyFilter.
 */
export function useOrgHierarchyFilter(
  organizations: Ref<readonly Organization[] | undefined>,
  permissions: Ref<MyPermissions | undefined>,
) {
  const route = useRoute()
  const router = useRouter()

  const filterSelection = ref<OrgFilterSelection>(emptyOrgFilterSelection())
  const hydratedFromUrl = ref(false)

  const permissionsLoaded = computed(() => permissions.value !== undefined)

  const allowedOrgIds = computed<readonly number[] | null>(() => {
    const perm = permissions.value
    if (!perm) return null
    if (perm.is_super_admin || perm.has_all_orgs) return null
    return perm.organization_ids
  })

  watch(
    [organizations, permissions],
    ([orgRows, perm]) => {
      if (hydratedFromUrl.value || !perm || !orgRows || orgRows.length === 0) return
      const model = buildHierarchyModel(orgRows, allowedOrgIds.value)
      filterSelection.value = parseOrgFilterQuery(route.query, model)
      hydratedFromUrl.value = true
    },
    { immediate: true },
  )

  function updateFilterSelection(next: OrgFilterSelection): void {
    filterSelection.value = next
    const serialized = serializeOrgFilterQuery(next)
    const nextQuery: Record<string, string | string[]> = {}
    for (const [key, value] of Object.entries(route.query)) {
      if (key === 'ministry' || key === 'dept' || key === 'orgs') continue
      if (typeof value === 'string') nextQuery[key] = value
      else if (Array.isArray(value)) {
        nextQuery[key] = value.filter((item): item is string => typeof item === 'string')
      }
    }
    Object.assign(nextQuery, serialized)
    void router.replace({ query: nextQuery })
  }

  const effectiveOrgIds = computed(() => resolveEffectiveOrgIds(filterSelection.value))
  const isExactOrgSelection = computed(() => filterSelection.value.divisionIds.length > 0)

  return {
    filterSelection,
    effectiveOrgIds,
    isExactOrgSelection,
    allowedOrgIds,
    permissionsLoaded,
    updateFilterSelection,
  }
}
