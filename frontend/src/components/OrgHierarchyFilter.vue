<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import {
  Building2,
  ChevronDown,
  ChevronRight,
  Filter,
  RotateCcw,
  Search,
  X,
} from '@lucide/vue'
import {
  buildDivisionGroupItems,
  buildHierarchyModel,
  classifyDivisionGroup,
  divisionDirectLabel,
  emptyOrgFilterSelection,
  matchesOrgSearch,
  resolveFilterMode,
  type DivisionGroup,
  type DivisionGroupItem,
  type OrgFilterSelection,
} from '@/lib/orgHierarchyFilter'
import type { Organization } from '@/types/organization'
import type { MyPermissions } from '@/types/rbac'

const props = defineProps<{
  organizations: readonly Organization[]
  permissions?: MyPermissions
  modelValue: OrgFilterSelection
  loading?: boolean
}>()

const emit = defineEmits<{
  'update:modelValue': [value: OrgFilterSelection]
}>()

type PopoverKey = 'ministry' | 'department' | 'division' | 'overflow' | null

const MAX_VISIBLE_CHIPS = 4
const GROUP_COLLAPSE_THRESHOLD = 4

const rootEl = ref<HTMLElement | null>(null)
const ministryTriggerEl = ref<HTMLButtonElement | null>(null)
const deptTriggerEl = ref<HTMLButtonElement | null>(null)
const divTriggerEl = ref<HTMLButtonElement | null>(null)
const overflowTriggerEl = ref<HTMLButtonElement | null>(null)
const deptSearchEl = ref<HTMLInputElement | null>(null)
const divSearchEl = ref<HTMLInputElement | null>(null)

const openPopover = ref<PopoverKey>(null)
const focusedIndex = ref(-1)
const deptSearch = ref('')
const divSearch = ref('')
const groupTab = ref<'all' | DivisionGroup>('all')
const expandedGroupIds = ref<Set<number>>(new Set())

const allowedIds = computed<readonly number[] | null>(() => {
  if (!props.permissions) return null
  if (props.permissions.is_super_admin || props.permissions.has_all_orgs) return null
  return props.permissions.organization_ids
})

const model = computed(() => buildHierarchyModel(props.organizations, allowedIds.value))
const modeInfo = computed(() => resolveFilterMode(props.permissions, model.value))

const effectiveMinistryId = computed(() =>
  modeInfo.value.mode === 'department-locked'
    ? modeInfo.value.lockedMinistryId
    : props.modelValue.ministryId,
)
const effectiveDepartmentId = computed(() =>
  modeInfo.value.mode === 'department-locked'
    ? modeInfo.value.lockedDepartmentId
    : props.modelValue.departmentId,
)

const isLocked = computed(() => modeInfo.value.mode === 'department-locked')

const selectedMinistry = computed(() =>
  effectiveMinistryId.value !== null ? model.value.byId.get(effectiveMinistryId.value) ?? null : null,
)
const availableDepartments = computed(() => {
  if (effectiveMinistryId.value !== null) {
    return model.value.departmentsByMinistry.get(effectiveMinistryId.value) ?? []
  }
  return model.value.allDepartments
})
const selectedDepartment = computed(() =>
  effectiveDepartmentId.value !== null ? model.value.byId.get(effectiveDepartmentId.value) ?? null : null,
)
const availableDivisions = computed(() => {
  if (effectiveDepartmentId.value !== null) {
    return model.value.divisionsByDepartment.get(effectiveDepartmentId.value) ?? []
  }
  if (effectiveMinistryId.value !== null) {
    return availableDepartments.value.flatMap(
      (dept) => model.value.divisionsByDepartment.get(dept.id) ?? [],
    )
  }
  return model.value.allDivisions
})

const filteredDepartments = computed(() =>
  availableDepartments.value.filter((dept) => matchesOrgSearch(dept, deptSearch.value)),
)

interface DivisionEntry {
  division: Organization
  hasChildren: boolean
  items: DivisionGroupItem[]
  allItemIds: number[]
}

const allDivisionEntries = computed<DivisionEntry[]>(() =>
  availableDivisions.value.map((division) => {
    const items = buildDivisionGroupItems(division, model.value)
    return {
      division,
      hasChildren: (model.value.subUnitsByDivision.get(division.id)?.length ?? 0) > 0,
      items,
      allItemIds: items.map((item) => item.id),
    }
  }),
)

const totalSelectableCount = computed(() =>
  allDivisionEntries.value.reduce((acc, entry) => acc + entry.allItemIds.length, 0),
)

const matchingDivisionEntriesAllTabs = computed<DivisionEntry[]>(() => {
  const term = divSearch.value.trim()
  if (!term) return allDivisionEntries.value
  const out: DivisionEntry[] = []
  for (const entry of allDivisionEntries.value) {
    if (!entry.hasChildren) {
      if (matchesOrgSearch(entry.division, term)) out.push(entry)
      continue
    }
    if (matchesOrgSearch(entry.division, term)) {
      out.push(entry)
      continue
    }
    const matchedItems = entry.items.filter(
      (item) => matchesOrgSearch({ name_th: item.label, abbreviation: item.abbreviation, code: item.org.code }, term),
    )
    if (matchedItems.length > 0) {
      out.push({ ...entry, items: matchedItems })
    }
  }
  return out
})

const centralCount = computed(
  () =>
    matchingDivisionEntriesAllTabs.value.filter(
      (entry) => classifyDivisionGroup(entry.division) === 'central',
    ).length,
)
const provinceCount = computed(
  () =>
    matchingDivisionEntriesAllTabs.value.filter(
      (entry) => classifyDivisionGroup(entry.division) === 'province',
    ).length,
)
const visibleDivisionEntries = computed(() =>
  groupTab.value === 'all'
    ? matchingDivisionEntriesAllTabs.value
    : matchingDivisionEntriesAllTabs.value.filter(
        (entry) => classifyDivisionGroup(entry.division) === groupTab.value,
      ),
)

const visibleSelectableItems = computed<DivisionGroupItem[]>(() =>
  visibleDivisionEntries.value.flatMap((entry) => entry.items),
)

const selectedDivisions = computed(() =>
  props.modelValue.divisionIds
    .map((id) => {
      const org = model.value.byId.get(id)
      if (!org) return undefined
      const hasChildren = (model.value.subUnitsByDivision.get(org.id)?.length ?? 0) > 0
      return {
        id: org.id,
        label: divisionDirectLabel(org, hasChildren),
        abbreviation: org.abbreviation,
      }
    })
    .filter((item): item is { id: number; label: string; abbreviation: string | null } => item !== undefined),
)

interface ChipItem {
  key: string
  testId: string
  removeTestId: string
  label: string
  abbreviation: string | null
  ariaLabel: string
  onRemove: () => void
}

const chipItems = computed<ChipItem[]>(() => {
  const selectedIds = props.modelValue.divisionIds
  if (selectedIds.length === 0) return []
  const selectedSet = new Set(selectedIds)

  const allEntries = allDivisionEntries.value
  const totalCount = totalSelectableCount.value
  const allProvinceIds = allEntries
    .filter((entry) => classifyDivisionGroup(entry.division) === 'province')
    .flatMap((entry) => entry.allItemIds)
  const allCentralIds = allEntries
    .filter((entry) => classifyDivisionGroup(entry.division) === 'central')
    .flatMap((entry) => entry.allItemIds)

  // 1. All selectable divisions selected (when list is non-trivial)
  if (
    totalCount >= GROUP_COLLAPSE_THRESHOLD &&
    allEntries.every((entry) => entry.allItemIds.every((id) => selectedSet.has(id)))
  ) {
    return [
      {
        key: 'all',
        testId: 'selected-chip-all',
        removeTestId: 'remove-chip-all',
        label: `ทุกสำนัก/กอง (${totalCount} หน่วยงาน)`,
        abbreviation: null,
        ariaLabel: 'ล้างการเลือกทุกสำนัก/กอง',
        onRemove: clearDivisions,
      },
    ]
  }

  const out: ChipItem[] = []
  const consumedIds = new Set<number>()

  // 2. Entire province group selected
  if (
    allProvinceIds.length >= GROUP_COLLAPSE_THRESHOLD &&
    allProvinceIds.every((id) => selectedSet.has(id))
  ) {
    allProvinceIds.forEach((id) => consumedIds.add(id))
    out.push({
      key: 'group-province',
      testId: 'selected-chip-group-province',
      removeTestId: 'remove-chip-group-province',
      label: `ยุติธรรมจังหวัดทั้งหมด (${allProvinceIds.length})`,
      abbreviation: null,
      ariaLabel: 'นำยุติธรรมจังหวัดทั้งหมดออก',
      onRemove: () => {
        emitSelection({
          ministryId: effectiveMinistryId.value,
          departmentId: effectiveDepartmentId.value,
          divisionIds: selectedIds.filter((id) => !allProvinceIds.includes(id)),
        })
      },
    })
  }

  // 3. Entire central group selected
  if (
    allCentralIds.length >= GROUP_COLLAPSE_THRESHOLD &&
    allCentralIds.every((id) => selectedSet.has(id))
  ) {
    allCentralIds.forEach((id) => consumedIds.add(id))
    out.push({
      key: 'group-central',
      testId: 'selected-chip-group-central',
      removeTestId: 'remove-chip-group-central',
      label: `ส่วนกลางทั้งหมด (${allCentralIds.length})`,
      abbreviation: null,
      ariaLabel: 'นำส่วนกลางทั้งหมดออก',
      onRemove: () => {
        emitSelection({
          ministryId: effectiveMinistryId.value,
          departmentId: effectiveDepartmentId.value,
          divisionIds: selectedIds.filter((id) => !allCentralIds.includes(id)),
        })
      },
    })
  }

  // 4. Parent divisions with sub-units where ALL children are selected
  const parentGroupById = new Map<number, DivisionEntry>()
  for (const entry of allEntries) {
    if (!entry.hasChildren) continue
    if (entry.allItemIds.every((id) => selectedSet.has(id) && !consumedIds.has(id))) {
      for (const id of entry.allItemIds) {
        parentGroupById.set(id, entry)
      }
    }
  }

  // 5. Emit chips in selection order
  for (const id of selectedIds) {
    if (consumedIds.has(id)) continue
    const parentEntry = parentGroupById.get(id)
    if (parentEntry) {
      parentEntry.allItemIds.forEach((cid) => consumedIds.add(cid))
      out.push({
        key: `group-${parentEntry.division.id}`,
        testId: `selected-chip-group-${parentEntry.division.id}`,
        removeTestId: `remove-chip-group-${parentEntry.division.id}`,
        label: `${parentEntry.division.name_th} (ทั้งหมด)`,
        abbreviation: parentEntry.division.abbreviation,
        ariaLabel: `นำ ${parentEntry.division.name_th} ทั้งหมดออก`,
        onRemove: () => toggleDivisionGroup(parentEntry),
      })
      continue
    }

    const org = model.value.byId.get(id)
    if (!org) continue
    consumedIds.add(id)
    const hasChildren = (model.value.subUnitsByDivision.get(org.id)?.length ?? 0) > 0
    const label = divisionDirectLabel(org, hasChildren)
    out.push({
      key: `item-${id}`,
      testId: `selected-chip-${id}`,
      removeTestId: `remove-chip-${id}`,
      label,
      abbreviation: org.abbreviation,
      ariaLabel: `นำ ${label} ออก`,
      onRemove: () => toggleDivision(id),
    })
  }

  return out
})

const visibleChips = computed(() => chipItems.value.slice(0, MAX_VISIBLE_CHIPS))
const overflowChips = computed(() => chipItems.value.slice(MAX_VISIBLE_CHIPS))

const hasActiveFilter = computed(() => {
  if (isLocked.value) return props.modelValue.divisionIds.length > 0
  return (
    props.modelValue.ministryId !== null ||
    props.modelValue.departmentId !== null ||
    props.modelValue.divisionIds.length > 0
  )
})

const divisionDisabled = computed(() => availableDivisions.value.length === 0)

const divisionHelperText = computed(() =>
  availableDivisions.value.length === 0 ? 'ไม่มีสำนัก/กองในขอบเขตนี้' : '',
)

const breadcrumbParts = computed(() => {
  const parts: Array<{ label: string; tone: 'normal' | 'strong' | 'highlight' }> = []
  parts.push({
    label: selectedMinistry.value ? selectedMinistry.value.name_th : 'ทุกกระทรวง',
    tone: selectedMinistry.value ? 'strong' : 'normal',
  })
  if (selectedDepartment.value) {
    parts.push({ label: selectedDepartment.value.name_th, tone: 'strong' })
  } else {
    parts.push({ label: 'ทุกกรม', tone: 'normal' })
  }
  if (selectedDivisions.value.length > 0) {
    parts.push({
      label: `เลือก ${selectedDivisions.value.length} สำนัก/กอง`,
      tone: 'highlight',
    })
  } else if (selectedDepartment.value && availableDivisions.value.length > 0) {
    parts.push({
      label: `ทุกสำนัก/กอง (${availableDivisions.value.length})`,
      tone: 'normal',
    })
  }
  return parts
})

function emitSelection(next: OrgFilterSelection): void {
  emit('update:modelValue', next)
}

function setPopover(target: PopoverKey): void {
  openPopover.value = target
  focusedIndex.value = -1
  if (target === 'department') {
    void nextTick(() => deptSearchEl.value?.focus())
  } else if (target === 'division') {
    void nextTick(() => divSearchEl.value?.focus())
  }
}

function togglePopover(target: Exclude<PopoverKey, null>): void {
  if (target === 'ministry' && isLocked.value) return
  if (target === 'department' && isLocked.value) return
  if (target === 'division' && divisionDisabled.value) return
  setPopover(openPopover.value === target ? null : target)
}

function selectMinistry(ministryId: number | null): void {
  emitSelection({ ministryId, departmentId: null, divisionIds: [] })
  deptSearch.value = ''
  divSearch.value = ''
  groupTab.value = 'all'
  setPopover(null)
}

function selectDepartment(departmentId: number | null): void {
  emitSelection({
    ministryId: effectiveMinistryId.value,
    departmentId,
    divisionIds: [],
  })
  divSearch.value = ''
  groupTab.value = 'all'
  setPopover(null)
}

function toggleDivision(id: number): void {
  const current = props.modelValue.divisionIds
  const exists = current.includes(id)
  const divisionIds = exists ? current.filter((item) => item !== id) : [...current, id]
  emitSelection({
    ministryId: effectiveMinistryId.value,
    departmentId: effectiveDepartmentId.value,
    divisionIds,
  })
}

function groupSelectedCount(entry: DivisionEntry): number {
  return entry.allItemIds.filter((id) => props.modelValue.divisionIds.includes(id)).length
}

function groupCheckState(entry: DivisionEntry): 'none' | 'some' | 'all' {
  const selectedCount = groupSelectedCount(entry)
  if (selectedCount === 0) return 'none'
  return selectedCount === entry.allItemIds.length ? 'all' : 'some'
}

function isGroupExpanded(entry: DivisionEntry): boolean {
  if (divSearch.value.trim() !== '') return true
  return expandedGroupIds.value.has(entry.division.id)
}

function toggleGroupExpanded(divisionId: number): void {
  const next = new Set(expandedGroupIds.value)
  if (next.has(divisionId)) {
    next.delete(divisionId)
  } else {
    next.add(divisionId)
  }
  expandedGroupIds.value = next
}

type DivisionKeyboardRow =
  | { kind: 'leaf'; id: number; key: string }
  | { kind: 'group'; entry: DivisionEntry; key: string }

const visibleDivisionRows = computed<DivisionKeyboardRow[]>(() => {
  const rows: DivisionKeyboardRow[] = []
  for (const entry of visibleDivisionEntries.value) {
    if (!entry.hasChildren) {
      rows.push({ kind: 'leaf', id: entry.division.id, key: `leaf-${entry.division.id}` })
      continue
    }
    rows.push({ kind: 'group', entry, key: `group-${entry.division.id}` })
    if (isGroupExpanded(entry)) {
      for (const item of entry.items) {
        rows.push({ kind: 'leaf', id: item.id, key: `leaf-${item.id}` })
      }
    }
  }
  return rows
})

const divisionRowIndexMap = computed(() => {
  const map = new Map<string, number>()
  visibleDivisionRows.value.forEach((row, index) => {
    map.set(row.key, index)
  })
  return map
})

function divisionRowIndex(key: string): number {
  return divisionRowIndexMap.value.get(key) ?? -1
}

watch(
  () => overflowChips.value.length,
  (len) => {
    if (len === 0 && openPopover.value === 'overflow') {
      setPopover(null)
    }
  },
)

function toggleDivisionGroup(entry: DivisionEntry): void {
  const state = groupCheckState(entry)
  const current = props.modelValue.divisionIds
  const divisionIds =
    state === 'all'
      ? current.filter((id) => !entry.allItemIds.includes(id))
      : [...current, ...entry.allItemIds.filter((id) => !current.includes(id))]
  emitSelection({
    ministryId: effectiveMinistryId.value,
    departmentId: effectiveDepartmentId.value,
    divisionIds,
  })
}

function selectAllVisible(): void {
  const merged = [...props.modelValue.divisionIds]
  for (const item of visibleSelectableItems.value) {
    if (!merged.includes(item.id)) merged.push(item.id)
  }
  emitSelection({
    ministryId: effectiveMinistryId.value,
    departmentId: effectiveDepartmentId.value,
    divisionIds: merged,
  })
}

function clearDivisions(): void {
  emitSelection({
    ministryId: effectiveMinistryId.value,
    departmentId: effectiveDepartmentId.value,
    divisionIds: [],
  })
}

function resetAll(): void {
  deptSearch.value = ''
  divSearch.value = ''
  groupTab.value = 'all'
  expandedGroupIds.value = new Set()
  setPopover(null)
  if (isLocked.value) {
    emitSelection({
      ministryId: modeInfo.value.lockedMinistryId,
      departmentId: modeInfo.value.lockedDepartmentId,
      divisionIds: [],
    })
  } else {
    emitSelection(emptyOrgFilterSelection())
  }
}

function onDocumentClick(event: MouseEvent): void {
  if (!openPopover.value || !rootEl.value) return
  if (!rootEl.value.contains(event.target as Node)) {
    setPopover(null)
  }
}

function getOptionCount(): number {
  if (openPopover.value === 'ministry') return 1 + model.value.ministries.length
  if (openPopover.value === 'department') {
    return (deptSearch.value.trim() ? 0 : 1) + filteredDepartments.value.length
  }
  if (openPopover.value === 'division') return visibleDivisionRows.value.length
  return 0
}

function activateOptionAt(index: number): void {
  if (index < 0) return
  if (openPopover.value === 'ministry') {
    if (index === 0) selectMinistry(null)
    else {
      const target = model.value.ministries[index - 1]
      if (target) selectMinistry(target.id)
    }
    return
  }
  if (openPopover.value === 'department') {
    const showAll = !deptSearch.value.trim()
    if (showAll && index === 0) {
      selectDepartment(null)
    } else {
      const dept = filteredDepartments.value[showAll ? index - 1 : index]
      if (dept) selectDepartment(dept.id)
    }
    return
  }
  if (openPopover.value === 'division') {
    const row = visibleDivisionRows.value[index]
    if (!row) return
    if (row.kind === 'group') toggleDivisionGroup(row.entry)
    else toggleDivision(row.id)
  }
}

function onKeydown(event: KeyboardEvent): void {
  if (!openPopover.value) return
  if (event.key === 'Escape') {
    const previous = openPopover.value
    setPopover(null)
    if (previous === 'ministry') ministryTriggerEl.value?.focus()
    else if (previous === 'department') deptTriggerEl.value?.focus()
    else if (previous === 'division') divTriggerEl.value?.focus()
    else if (previous === 'overflow') overflowTriggerEl.value?.focus()
    return
  }
  if (openPopover.value === 'overflow') return

  const count = getOptionCount()
  if (count === 0) return

  if (event.key === 'ArrowDown') {
    event.preventDefault()
    focusedIndex.value = (focusedIndex.value + 1) % count
  } else if (event.key === 'ArrowUp') {
    event.preventDefault()
    focusedIndex.value = focusedIndex.value <= 0 ? count - 1 : focusedIndex.value - 1
  } else if (
    openPopover.value === 'division' &&
    focusedIndex.value >= 0 &&
    (event.key === 'ArrowRight' || event.key === 'ArrowLeft') &&
    (document.activeElement?.tagName !== 'INPUT' || (document.activeElement as HTMLInputElement).value === '')
  ) {
    const row = visibleDivisionRows.value[focusedIndex.value]
    if (row?.kind === 'group') {
      const expanded = isGroupExpanded(row.entry)
      if (event.key === 'ArrowRight' && !expanded) {
        event.preventDefault()
        toggleGroupExpanded(row.entry.division.id)
      } else if (event.key === 'ArrowLeft' && expanded) {
        event.preventDefault()
        toggleGroupExpanded(row.entry.division.id)
      }
    }
  } else if (
    (event.key === 'Enter' ||
      (event.key === ' ' && (document.activeElement?.tagName ?? '') !== 'INPUT')) &&
    focusedIndex.value >= 0
  ) {
    event.preventDefault()
    activateOptionAt(focusedIndex.value)
  }
}

onMounted(() => {
  document.addEventListener('click', onDocumentClick)
  document.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('click', onDocumentClick)
  document.removeEventListener('keydown', onKeydown)
})

function deptOptionIndex(idx: number): number {
  return deptSearch.value.trim() ? idx : idx + 1
}
</script>

<template>
  <!-- Single-org read-only scope banner -->
  <section
    v-if="!loading && modeInfo.mode === 'single-org' && modeInfo.singleOrg"
    class="flex flex-wrap items-center gap-3 rounded-xl border border-dark-border bg-dark-card px-4 py-3 text-sm"
    aria-label="ขอบเขตหน่วยงาน"
  >
    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 text-sky-400">
      <Building2 aria-hidden="true" class="h-4 w-4" />
    </span>
    <div class="min-w-0 flex-1">
      <p class="text-xs text-dark-muted">ขอบเขตหน่วยงานของคุณ</p>
      <p class="truncate font-medium text-white">
        {{ modeInfo.singleOrg.name_th }}
        <span v-if="modeInfo.singleOrg.abbreviation" class="font-normal text-dark-muted">
          ({{ modeInfo.singleOrg.abbreviation }})
        </span>
      </p>
    </div>
  </section>

  <!-- Loading skeleton -->
  <section
    v-else-if="loading"
    class="h-28 animate-pulse rounded-xl border border-dark-border bg-dark-card"
    aria-hidden="true"
  />

  <!-- Full / Department-locked 3-level hierarchy filter -->
  <section
    v-else
    ref="rootEl"
    class="relative z-30 flex flex-col gap-3.5 rounded-xl border border-dark-border bg-dark-card p-4 shadow-sm sm:px-5"
    aria-label="ตัวกรองหน่วยงาน"
  >
    <!-- Header row: title + breadcrumb + reset -->
    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex min-w-0 flex-wrap items-center gap-2">
        <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-white">
          <Filter aria-hidden="true" class="h-3.5 w-3.5 text-sky-400" />
          ตัวกรองหน่วยงาน
        </span>
        <nav
          class="inline-flex max-w-full flex-wrap items-center gap-1 rounded-lg border border-dark-border bg-dark-bg px-2.5 py-1 text-xs text-dark-muted sm:rounded-full"
          aria-label="ขอบเขตหน่วยงานปัจจุบัน"
          aria-live="polite"
        >
          <template v-for="(part, idx) in breadcrumbParts" :key="`${part.label}-${idx}`">
            <ChevronRight v-if="idx > 0" aria-hidden="true" class="h-3 w-3 shrink-0 text-slate-500" />
            <span
              :class="
                part.tone === 'highlight'
                  ? 'font-semibold text-sky-400'
                  : part.tone === 'strong'
                    ? 'font-medium text-slate-100'
                    : 'text-dark-muted'
              "
            >
              {{ part.label }}
            </span>
          </template>
        </nav>
      </div>

      <button
        type="button"
        class="inline-flex min-h-[1.875rem] items-center justify-center gap-1.5 self-start rounded-lg border border-dark-border bg-transparent px-2.5 py-1 text-xs font-medium text-dark-muted transition hover:border-slate-500 hover:bg-slate-800 hover:text-white disabled:cursor-not-allowed disabled:opacity-45 sm:self-auto"
        :disabled="!hasActiveFilter"
        data-test="reset-org-filter"
        @click="resetAll"
      >
        <RotateCcw aria-hidden="true" class="h-3.5 w-3.5" />
        ล้างตัวกรอง
      </button>
    </div>

    <!-- 3-step cascading controls -->
    <div class="grid grid-cols-1 gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)_minmax(0,1.55fr)] md:items-start">
      <!-- Level 1: Ministry -->
      <div class="relative flex min-w-0 flex-col gap-1.5">
        <div class="flex items-center gap-1.5 text-xs font-medium text-dark-muted">
          <span>กระทรวง</span>
          <span v-if="isLocked" class="ml-auto text-[0.6875rem] text-slate-500">ล็อกตามสิทธิ์</span>
        </div>

        <button
          ref="ministryTriggerEl"
          type="button"
          class="flex min-h-[2.625rem] w-full items-center justify-between gap-2 rounded-lg border bg-dark-bg px-3 py-2 text-left text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 disabled:cursor-not-allowed disabled:opacity-55"
          :class="
            openPopover === 'ministry'
              ? 'border-sky-400 ring-2 ring-sky-400/20'
              : 'border-dark-border hover:border-slate-500'
          "
          role="combobox"
          aria-haspopup="listbox"
          :aria-expanded="openPopover === 'ministry'"
          aria-controls="org-filter-ministry-list"
          aria-label="เลือกระดับกระทรวง"
          :disabled="isLocked"
          data-test="trigger-ministry"
          @click="togglePopover('ministry')"
        >
          <span class="flex min-w-0 flex-1 items-center gap-1.5">
            <span
              class="truncate"
              :class="selectedMinistry ? 'font-medium text-slate-100' : 'font-normal text-dark-muted'"
            >
              {{ selectedMinistry ? selectedMinistry.name_th : 'ทุกกระทรวง' }}
            </span>
            <span v-if="selectedMinistry?.abbreviation" class="shrink-0 text-xs text-dark-muted">
              ({{ selectedMinistry.abbreviation }})
            </span>
          </span>
          <ChevronDown
            aria-hidden="true"
            class="h-4 w-4 shrink-0 text-dark-muted transition-transform"
            :class="{ 'rotate-180 text-sky-400': openPopover === 'ministry' }"
          />
        </button>

        <div
          v-if="openPopover === 'ministry'"
          class="absolute left-0 right-0 top-[calc(100%+0.375rem)] z-50 flex flex-col overflow-hidden rounded-xl border border-dark-border bg-slate-900 shadow-2xl ring-1 ring-white/[0.06]"
          @click.stop
        >
          <ul
            id="org-filter-ministry-list"
            role="listbox"
            aria-label="รายการกระทรวง"
            class="flex max-h-64 flex-col gap-0.5 overflow-y-auto p-1.5"
          >
            <li
              role="option"
              :aria-selected="effectiveMinistryId === null"
              class="group flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-sm transition duration-150 ease-out motion-reduce:transition-none"
              :class="[
                effectiveMinistryId === null
                  ? 'bg-sky-500/12 text-white hover:bg-sky-500/16'
                  : 'text-slate-200 hover:bg-slate-800/80',
                focusedIndex === 0 ? 'bg-slate-800 ring-1 ring-inset ring-sky-400/50' : '',
              ]"
              @click="selectMinistry(null)"
            >
              <span aria-hidden="true" class="inline-flex size-4 shrink-0 items-center justify-center">
                <span
                  class="rounded-full transition-opacity duration-150 ease-out motion-reduce:transition-none"
                  :class="
                    effectiveMinistryId === null
                      ? 'size-2 bg-sky-400'
                      : 'size-1.5 bg-slate-500/0 group-hover:bg-slate-500/45'
                  "
                />
              </span>
              <span class="min-w-0 flex-1 truncate font-medium">ทุกกระทรวง</span>
            </li>
            <li
              v-for="(min, idx) in model.ministries"
              :key="min.id"
              role="option"
              :aria-selected="effectiveMinistryId === min.id"
              class="group flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-sm transition duration-150 ease-out motion-reduce:transition-none"
              :class="[
                effectiveMinistryId === min.id
                  ? 'bg-sky-500/12 text-white hover:bg-sky-500/16'
                  : 'text-slate-200 hover:bg-slate-800/80',
                focusedIndex === idx + 1 ? 'bg-slate-800 ring-1 ring-inset ring-sky-400/50' : '',
              ]"
              @click="selectMinistry(min.id)"
            >
              <span aria-hidden="true" class="inline-flex size-4 shrink-0 items-center justify-center">
                <span
                  class="rounded-full transition-opacity duration-150 ease-out motion-reduce:transition-none"
                  :class="
                    effectiveMinistryId === min.id
                      ? 'size-2 bg-sky-400'
                      : 'size-1.5 bg-slate-500/0 group-hover:bg-slate-500/45'
                  "
                />
              </span>
              <span class="min-w-0 flex-1 truncate font-medium">{{ min.name_th }}</span>
              <span
                v-if="min.abbreviation"
                class="shrink-0 text-[0.6875rem]"
                :class="effectiveMinistryId === min.id ? 'text-sky-300/80' : 'text-slate-500'"
              >
                {{ min.abbreviation }}
              </span>
            </li>
          </ul>
        </div>
      </div>

      <!-- Level 2: Department -->
      <div class="relative flex min-w-0 flex-col gap-1.5">
        <div class="flex items-center gap-1.5 text-xs font-medium text-dark-muted">
          <span>กรม</span>
          <span class="ml-auto text-[0.6875rem] text-slate-500">
            {{ isLocked ? 'ล็อกตามสิทธิ์' : `${availableDepartments.length} กรม` }}
          </span>
        </div>

        <button
          ref="deptTriggerEl"
          type="button"
          class="flex min-h-[2.625rem] w-full items-center justify-between gap-2 rounded-lg border bg-dark-bg px-3 py-2 text-left text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 disabled:cursor-not-allowed disabled:opacity-55"
          :class="
            openPopover === 'department'
              ? 'border-sky-400 ring-2 ring-sky-400/20'
              : 'border-dark-border hover:border-slate-500'
          "
          role="combobox"
          aria-haspopup="listbox"
          :aria-expanded="openPopover === 'department'"
          aria-controls="org-filter-dept-list"
          aria-label="เลือกระดับกรม"
          :disabled="isLocked"
          data-test="trigger-department"
          @click="togglePopover('department')"
        >
          <span class="flex min-w-0 flex-1 items-center gap-1.5">
            <span
              class="truncate"
              :class="selectedDepartment ? 'font-medium text-slate-100' : 'font-normal text-dark-muted'"
            >
              {{
                selectedDepartment
                  ? selectedDepartment.name_th
                  : 'ทุกกรม'
              }}
            </span>
            <span v-if="selectedDepartment?.abbreviation" class="shrink-0 text-xs text-dark-muted">
              ({{ selectedDepartment.abbreviation }})
            </span>
          </span>
          <ChevronDown
            aria-hidden="true"
            class="h-4 w-4 shrink-0 text-dark-muted transition-transform"
            :class="{ 'rotate-180 text-sky-400': openPopover === 'department' }"
          />
        </button>

        <div
          v-if="openPopover === 'department'"
          class="absolute left-0 right-0 top-[calc(100%+0.375rem)] z-50 flex flex-col overflow-hidden rounded-xl border border-dark-border bg-slate-900 shadow-2xl ring-1 ring-white/[0.06]"
          @click.stop
        >
          <div class="border-b border-dark-border p-2.5">
            <div class="relative flex items-center">
              <Search aria-hidden="true" class="pointer-events-none absolute left-2.5 size-3.5 text-dark-muted" />
              <input
                ref="deptSearchEl"
                v-model="deptSearch"
                type="text"
                class="h-9 w-full rounded-lg border border-dark-border bg-dark-bg pl-8 pr-8 text-xs text-slate-100 placeholder:text-slate-500 focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-400/20"
                placeholder="ค้นหาชื่อกรม หรือชื่อย่อ"
                aria-label="ค้นหากรม"
                data-test="search-department"
                @input="focusedIndex = -1"
              />
              <button
                v-if="deptSearch"
                type="button"
                class="absolute right-1.5 inline-flex size-6 items-center justify-center rounded-md text-dark-muted transition duration-150 hover:bg-slate-800 hover:text-white motion-reduce:transition-none"
                aria-label="ล้างคำค้นหากรม"
                @click="deptSearch = ''; deptSearchEl?.focus()"
              >
                <X aria-hidden="true" class="size-3.5" />
              </button>
            </div>
          </div>

          <ul
            id="org-filter-dept-list"
            role="listbox"
            aria-label="รายการกรม"
            class="flex max-h-64 flex-col gap-0.5 overflow-y-auto p-1.5"
          >
            <li
              v-if="!deptSearch.trim()"
              role="option"
              :aria-selected="effectiveDepartmentId === null"
              class="group flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 text-sm transition duration-150 ease-out motion-reduce:transition-none"
              :class="[
                effectiveDepartmentId === null
                  ? 'bg-sky-500/12 text-white hover:bg-sky-500/16'
                  : 'text-slate-200 hover:bg-slate-800/80',
                focusedIndex === 0 ? 'bg-slate-800 ring-1 ring-inset ring-sky-400/50' : '',
              ]"
              @click="selectDepartment(null)"
            >
              <span aria-hidden="true" class="inline-flex size-4 shrink-0 items-center justify-center">
                <span
                  class="rounded-full transition-opacity duration-150 ease-out motion-reduce:transition-none"
                  :class="
                    effectiveDepartmentId === null
                      ? 'size-2 bg-sky-400'
                      : 'size-1.5 bg-slate-500/0 group-hover:bg-slate-500/45'
                  "
                />
              </span>
              <span class="min-w-0 flex-1 truncate font-medium">ทุกกรมในขอบเขต</span>
              <span class="shrink-0 text-[0.6875rem] tabular-nums text-dark-muted">
                {{ availableDepartments.length }} กรม
              </span>
            </li>

            <li
              v-for="(dept, idx) in filteredDepartments"
              :key="dept.id"
              role="option"
              :aria-selected="effectiveDepartmentId === dept.id"
              class="group flex cursor-pointer items-center gap-2 rounded-lg px-2 py-2 transition duration-150 ease-out motion-reduce:transition-none"
              :class="[
                effectiveDepartmentId === dept.id
                  ? 'bg-sky-500/12 text-white hover:bg-sky-500/16'
                  : 'text-slate-200 hover:bg-slate-800/80',
                focusedIndex === deptOptionIndex(idx) ? 'bg-slate-800 ring-1 ring-inset ring-sky-400/50' : '',
              ]"
              @click="selectDepartment(dept.id)"
            >
              <span aria-hidden="true" class="inline-flex size-4 shrink-0 items-center justify-center">
                <span
                  class="rounded-full transition-opacity duration-150 ease-out motion-reduce:transition-none"
                  :class="
                    effectiveDepartmentId === dept.id
                      ? 'size-2 bg-sky-400'
                      : 'size-1.5 bg-slate-500/0 group-hover:bg-slate-500/45'
                  "
                />
              </span>
              <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ dept.name_th }}</span>
              <span
                v-if="dept.abbreviation"
                class="shrink-0 text-[0.6875rem]"
                :class="effectiveDepartmentId === dept.id ? 'text-sky-300/80' : 'text-slate-500'"
              >
                {{ dept.abbreviation }}
              </span>
            </li>

            <li v-if="filteredDepartments.length === 0" class="flex flex-col items-center gap-2 px-3 py-6 text-center text-xs text-dark-muted">
              <span>ไม่พบกรมที่ตรงกับคำค้นหา</span>
              <button
                type="button"
                class="font-medium text-sky-400 hover:underline"
                @click="deptSearch = ''; deptSearchEl?.focus()"
              >
                ล้างคำค้นหา
              </button>
            </li>
          </ul>
        </div>
      </div>

      <!-- Level 3: Division (Multi-select + Color Dots + Checkboxes + Search + Tabs) -->
      <div class="relative flex min-w-0 flex-col gap-1.5">
        <div class="flex items-center gap-1.5 text-xs font-medium text-dark-muted">
          <span>สำนัก/กอง</span>
          <span class="ml-auto text-[0.6875rem] text-slate-500">เลือกได้หลายรายการ</span>
        </div>

        <button
          ref="divTriggerEl"
          type="button"
          class="flex min-h-[2.625rem] w-full items-center justify-between gap-2 rounded-lg border bg-dark-bg px-3 py-2 text-left text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 disabled:cursor-not-allowed disabled:opacity-55"
          :class="
            openPopover === 'division'
              ? 'border-sky-400 ring-2 ring-sky-400/20'
              : 'border-dark-border hover:border-slate-500'
          "
          role="combobox"
          aria-haspopup="listbox"
          :aria-expanded="openPopover === 'division'"
          aria-controls="org-filter-division-list"
          aria-label="เลือกสำนักหรือกอง (เลือกได้หลายรายการ)"
          :disabled="divisionDisabled"
          data-test="trigger-division"
          @click="togglePopover('division')"
        >
          <span class="flex min-w-0 flex-1 items-center gap-2">
            <template v-if="divisionDisabled">
              <span class="truncate font-normal text-dark-muted">ไม่มีสำนัก/กอง</span>
            </template>
            <template v-else-if="selectedDivisions.length === 0">
              <span class="truncate font-normal text-dark-muted">
                ทุกสำนัก/กอง ({{ availableDivisions.length }} หน่วยงาน)
              </span>
            </template>
            <template v-else-if="selectedDivisions.length === 1">
              <span class="truncate font-medium text-slate-100">{{ selectedDivisions[0].label }}</span>
              <span v-if="selectedDivisions[0].abbreviation" class="shrink-0 text-xs text-dark-muted">
                ({{ selectedDivisions[0].abbreviation }})
              </span>
            </template>
            <template v-else>
              <span
                class="inline-flex h-5 min-w-[1.25rem] shrink-0 items-center justify-center rounded-full bg-sky-500/20 px-1.5 text-[0.6875rem] font-semibold text-sky-300"
              >
                {{ selectedDivisions.length }}
              </span>
              <span class="truncate font-medium text-slate-100">สำนัก/กองที่เลือก</span>
              <span class="shrink-0 text-xs text-dark-muted">จาก {{ totalSelectableCount }}</span>
            </template>
          </span>
          <ChevronDown
            aria-hidden="true"
            class="h-4 w-4 shrink-0 text-dark-muted transition-transform"
            :class="{ 'rotate-180 text-sky-400': openPopover === 'division' }"
          />
        </button>

        <p v-if="divisionHelperText" class="text-[0.71875rem] text-slate-500">
          {{ divisionHelperText }}
        </p>

        <!-- Division Multi-select Popover -->
        <div
          v-if="openPopover === 'division'"
          class="absolute left-0 right-0 top-[calc(100%+0.375rem)] z-50 flex flex-col overflow-hidden rounded-xl border border-dark-border bg-slate-900 shadow-2xl ring-1 ring-white/[0.06] md:left-auto md:w-[27.5rem] md:max-w-[calc(100vw-3rem)]"
          data-test="popover-division"
          @click.stop
        >
          <!-- Search -->
          <div class="p-2.5 pb-2">
            <div class="relative flex items-center">
              <Search aria-hidden="true" class="pointer-events-none absolute left-2.5 size-3.5 text-dark-muted" />
              <input
                ref="divSearchEl"
                v-model="divSearch"
                type="text"
                class="h-9 w-full rounded-lg border border-dark-border bg-dark-bg pl-8 pr-8 text-xs text-slate-100 placeholder:text-slate-500 focus:border-sky-400 focus:outline-none focus:ring-2 focus:ring-sky-400/20"
                placeholder="ค้นหาชื่อสำนัก/กอง หรือชื่อย่อ (เช่น บค., เชียงใหม่)"
                aria-label="ค้นหาสำนัก/กอง"
                data-test="search-division"
                @input="focusedIndex = -1"
              />
              <button
                v-if="divSearch"
                type="button"
                class="absolute right-1.5 inline-flex size-6 items-center justify-center rounded-md text-dark-muted transition duration-150 hover:bg-slate-800 hover:text-white motion-reduce:transition-none"
                aria-label="ล้างคำค้นหาสำนัก/กอง"
                data-test="clear-search-division"
                @click="divSearch = ''; divSearchEl?.focus()"
              >
                <X aria-hidden="true" class="size-3.5" />
              </button>
            </div>
          </div>

          <!-- Segmented Group Tabs -->
          <div class="px-2.5 pb-1.5">
            <div
              class="grid grid-cols-3 gap-0.5 rounded-lg bg-dark-bg p-0.5"
              role="tablist"
              aria-label="กรองกลุ่มหน่วยงาน"
            >
              <button
                v-for="tab in [
                  { key: 'all' as const, label: 'ทั้งหมด', count: matchingDivisionEntriesAllTabs.length },
                  { key: 'central' as const, label: 'ส่วนกลาง', count: centralCount },
                  { key: 'province' as const, label: 'ยุติธรรมจังหวัด', count: provinceCount },
                ]"
                :key="tab.key"
                type="button"
                role="tab"
                :aria-selected="groupTab === tab.key"
                class="inline-flex min-w-0 items-center justify-center gap-1 whitespace-nowrap rounded-md px-1.5 py-1 text-[0.71875rem] font-medium transition duration-150 ease-out motion-reduce:transition-none"
                :class="
                  groupTab === tab.key
                    ? 'bg-slate-800 text-white shadow-sm'
                    : 'text-dark-muted hover:text-slate-200'
                "
                :data-test="`tab-${tab.key}`"
                @click="groupTab = tab.key; focusedIndex = -1"
              >
                <span class="truncate">{{ tab.label }}</span>
                <span
                  class="shrink-0 text-[0.65625rem] tabular-nums"
                  :class="groupTab === tab.key ? 'text-sky-400' : 'text-slate-500'"
                >
                  {{ tab.count }}
                </span>
              </button>
            </div>
          </div>

          <!-- Action Bar -->
          <div class="flex items-center justify-between gap-2 border-y border-dark-border/80 bg-dark-bg/30 px-3 py-1.5 text-xs">
            <div class="inline-flex items-center gap-3">
              <button
                type="button"
                class="font-medium text-sky-400 transition duration-150 hover:text-sky-300 hover:underline disabled:opacity-40 motion-reduce:transition-none"
                :disabled="visibleSelectableItems.length === 0"
                data-test="select-visible-divisions"
                @click="selectAllVisible"
              >
                เลือกทั้งหมดที่แสดง
              </button>
              <button
                type="button"
                class="font-medium text-dark-muted transition duration-150 hover:text-slate-100 hover:underline disabled:opacity-40 motion-reduce:transition-none"
                :disabled="selectedDivisions.length === 0"
                data-test="clear-divisions"
                @click="clearDivisions"
              >
                ล้างที่เลือก
              </button>
            </div>
            <span class="text-[0.71875rem] tabular-nums text-dark-muted">
              {{
                selectedDivisions.length > 0
                  ? `เลือกแล้ว ${selectedDivisions.length} / ${totalSelectableCount}`
                  : 'แสดงทั้งหมด (ยังไม่กรอง)'
              }}
            </span>
          </div>

          <!-- Listbox -->
          <ul
            id="org-filter-division-list"
            role="listbox"
            aria-multiselectable="true"
            aria-label="รายการสำนัก/กอง"
            class="flex max-h-72 flex-col gap-0.5 overflow-y-auto p-1.5"
          >
            <template v-for="entry in visibleDivisionEntries" :key="entry.division.id">
              <!-- Flat division without sub-units -->
              <li
                v-if="!entry.hasChildren"
                role="option"
                :aria-selected="props.modelValue.divisionIds.includes(entry.division.id)"
                class="group flex cursor-pointer select-none items-center gap-2 rounded-lg px-2 py-1.5 transition duration-150 ease-out motion-reduce:transition-none"
                :class="[
                  props.modelValue.divisionIds.includes(entry.division.id)
                    ? 'bg-sky-500/12 text-white hover:bg-sky-500/16'
                    : 'text-slate-200 hover:bg-slate-800/80',
                  focusedIndex === divisionRowIndex(`leaf-${entry.division.id}`)
                    ? 'bg-slate-800 ring-1 ring-inset ring-sky-400/50'
                    : '',
                ]"
                :data-test="`division-option-${entry.division.id}`"
                @click="toggleDivision(entry.division.id)"
              >
                <span aria-hidden="true" class="inline-flex size-4 shrink-0 items-center justify-center">
                  <span
                    class="rounded-full transition-opacity duration-150 ease-out motion-reduce:transition-none"
                    :class="
                      props.modelValue.divisionIds.includes(entry.division.id)
                        ? 'size-2 bg-sky-400'
                        : 'size-1.5 bg-slate-500/0 group-hover:bg-slate-500/45'
                    "
                  />
                </span>
                <span
                  class="min-w-0 flex-1 truncate text-[0.8125rem]"
                  :class="props.modelValue.divisionIds.includes(entry.division.id) ? 'font-medium text-white' : 'font-normal text-slate-200'"
                >
                  {{ entry.division.name_th }}
                </span>
                <span
                  v-if="entry.division.abbreviation"
                  class="shrink-0 text-[0.6875rem]"
                  :class="props.modelValue.divisionIds.includes(entry.division.id) ? 'text-sky-300/80' : 'text-slate-500'"
                >
                  {{ entry.division.abbreviation }}
                </span>
              </li>

              <!-- Parent division WITH collapsible level-3 sub-units -->
              <template v-else>
                <li
                  role="option"
                  :aria-selected="groupCheckState(entry) === 'all'"
                  class="group flex cursor-pointer select-none items-center gap-2 rounded-lg px-2 py-1.5 transition duration-150 ease-out motion-reduce:transition-none"
                  :class="[
                    groupCheckState(entry) !== 'none'
                      ? 'bg-sky-500/10 text-white hover:bg-sky-500/15'
                      : 'text-slate-100 hover:bg-slate-800/80',
                    focusedIndex === divisionRowIndex(`group-${entry.division.id}`)
                      ? 'bg-slate-800 ring-1 ring-inset ring-sky-400/50'
                      : '',
                  ]"
                  :data-test="`division-group-${entry.division.id}`"
                  @click="toggleDivisionGroup(entry)"
                >
                  <span aria-hidden="true" class="inline-flex size-4 shrink-0 items-center justify-center">
                    <span
                      class="rounded-full transition-opacity duration-150 ease-out motion-reduce:transition-none"
                      :class="
                        groupCheckState(entry) === 'all'
                          ? 'size-2 bg-sky-400'
                          : groupCheckState(entry) === 'some'
                            ? 'size-2 border-[1.5px] border-sky-400 bg-transparent'
                            : 'size-1.5 bg-slate-500/0 group-hover:bg-slate-500/45'
                      "
                    />
                  </span>
                  <span class="min-w-0 flex-1 truncate text-[0.8125rem] font-medium">
                    {{ entry.division.name_th }}
                  </span>
                  <span
                    v-if="entry.division.abbreviation"
                    class="shrink-0 text-[0.6875rem] text-slate-500"
                  >
                    {{ entry.division.abbreviation }}
                  </span>
                  <button
                    type="button"
                    class="inline-flex shrink-0 items-center justify-center gap-0.5 rounded-md px-1.5 py-1 text-[0.6875rem] leading-none tabular-nums transition duration-150 ease-out hover:bg-slate-700/80 motion-reduce:transition-none"
                    :class="
                      groupSelectedCount(entry) > 0 && groupSelectedCount(entry) < entry.allItemIds.length
                        ? 'text-sky-400'
                        : 'text-dark-muted hover:text-slate-100'
                    "
                    :aria-expanded="isGroupExpanded(entry)"
                    :aria-label="
                      isGroupExpanded(entry)
                        ? `ซ่อนหน่วยย่อยของ ${entry.division.name_th}`
                        : `แสดงหน่วยย่อยของ ${entry.division.name_th}`
                    "
                    :data-test="`toggle-group-${entry.division.id}`"
                    @click.stop="toggleGroupExpanded(entry.division.id)"
                  >
                    <span class="translate-y-[0.5px] leading-none">
                      {{
                        groupSelectedCount(entry) > 0 && groupSelectedCount(entry) < entry.allItemIds.length
                          ? `${groupSelectedCount(entry)}/${entry.allItemIds.length}`
                          : `${entry.allItemIds.length}`
                      }}
                    </span>
                    <ChevronRight
                      aria-hidden="true"
                      class="size-3 shrink-0 transition-transform duration-150 ease-out motion-reduce:transition-none"
                      :class="{ 'rotate-90 text-sky-400': isGroupExpanded(entry) }"
                    />
                  </button>
                </li>

                <li v-if="isGroupExpanded(entry)" role="presentation" class="list-none">
                  <ul class="ml-4 flex flex-col gap-0.5 border-l border-slate-700/70 py-0.5 pl-2">
                    <li
                      v-for="item in entry.items"
                      :key="item.id"
                      role="option"
                      :aria-selected="props.modelValue.divisionIds.includes(item.id)"
                      class="group flex cursor-pointer select-none items-center gap-2 rounded-lg px-2 py-1.5 transition duration-150 ease-out motion-reduce:transition-none"
                      :class="[
                        props.modelValue.divisionIds.includes(item.id)
                          ? 'bg-sky-500/12 text-white hover:bg-sky-500/16'
                          : 'text-slate-300 hover:bg-slate-800/80 hover:text-slate-100',
                        focusedIndex === divisionRowIndex(`leaf-${item.id}`)
                          ? 'bg-slate-800 ring-1 ring-inset ring-sky-400/50'
                          : '',
                      ]"
                      :data-test="`division-option-${item.id}`"
                      @click="toggleDivision(item.id)"
                    >
                      <span aria-hidden="true" class="inline-flex size-4 shrink-0 items-center justify-center">
                        <span
                          class="rounded-full transition-opacity duration-150 ease-out motion-reduce:transition-none"
                          :class="
                            props.modelValue.divisionIds.includes(item.id)
                              ? 'size-2 bg-sky-400'
                              : 'size-1.5 bg-slate-500/0 group-hover:bg-slate-500/45'
                          "
                        />
                      </span>
                      <span
                        class="min-w-0 flex-1 truncate text-[0.8125rem]"
                        :class="props.modelValue.divisionIds.includes(item.id) ? 'font-medium text-white' : 'font-normal'"
                      >
                        {{ item.label }}
                      </span>
                    </li>
                  </ul>
                </li>
              </template>
            </template>

            <li
              v-if="visibleDivisionEntries.length === 0"
              class="flex flex-col items-center gap-2 px-3 py-7 text-center text-xs text-dark-muted"
            >
              <Search aria-hidden="true" class="size-5 text-slate-500" />
              <span>ไม่พบสำนัก/กองที่ตรงกับคำค้นหา</span>
              <button
                type="button"
                class="font-medium text-sky-400 hover:underline"
                @click="divSearch = ''; divSearchEl?.focus()"
              >
                ล้างคำค้นหา
              </button>
            </li>
          </ul>

          <!-- Footer -->
          <div class="flex items-center justify-between gap-3 border-t border-dark-border/80 bg-dark-bg/40 px-3 py-2">
            <span class="text-[0.6875rem] tabular-nums text-slate-500">
              {{ selectedDivisions.length > 0 ? `เลือก ${selectedDivisions.length} รายการ` : 'Esc เพื่อปิด' }}
            </span>
            <button
              type="button"
              class="rounded-lg bg-primary-600 px-3.5 py-1.5 text-xs font-medium text-white transition duration-150 ease-out hover:bg-primary-700 motion-reduce:transition-none"
              @click="setPopover(null)"
            >
              {{ selectedDivisions.length > 0 ? `เสร็จสิ้น (${selectedDivisions.length})` : 'เสร็จสิ้น' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Selected Chips Row (max 4 visible + smart group collapse + overflow popover) -->
    <div
      v-if="chipItems.length > 0"
      class="flex flex-wrap items-center gap-2 border-t border-dark-border pt-3"
      data-test="selected-chips-row"
    >
      <span class="text-xs font-medium text-dark-muted">กำลังเลือก:</span>
      <span
        v-for="chip in visibleChips"
        :key="chip.key"
        class="inline-flex max-w-full items-center gap-1.5 rounded-full border border-sky-500/25 bg-sky-500/10 py-0.5 pl-2 pr-1 text-xs text-slate-100"
        :data-test="chip.testId"
      >
        <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-sky-400" />
        <span class="max-w-[15rem] truncate font-medium">{{ chip.label }}</span>
        <span v-if="chip.abbreviation" class="shrink-0 text-dark-muted">({{ chip.abbreviation }})</span>
        <button
          type="button"
          class="inline-flex size-5 shrink-0 items-center justify-center rounded-full text-dark-muted transition duration-150 hover:bg-rose-500/20 hover:text-rose-400 motion-reduce:transition-none"
          :aria-label="chip.ariaLabel"
          :data-test="chip.removeTestId"
          @click="chip.onRemove()"
        >
          <X aria-hidden="true" class="size-3" />
        </button>
      </span>

      <div v-if="overflowChips.length > 0" class="relative">
        <button
          ref="overflowTriggerEl"
          type="button"
          class="inline-flex items-center gap-1 rounded-full border border-dark-border bg-dark-bg px-2.5 py-0.5 text-xs font-medium tabular-nums text-sky-400 transition duration-150 ease-out hover:border-sky-400/50 hover:bg-slate-800 hover:text-sky-300 motion-reduce:transition-none"
          :aria-expanded="openPopover === 'overflow'"
          aria-controls="org-filter-chips-overflow"
          data-test="chips-overflow-trigger"
          @click.stop="togglePopover('overflow')"
        >
          +อีก {{ overflowChips.length }} รายการ
        </button>

        <div
          v-if="openPopover === 'overflow'"
          id="org-filter-chips-overflow"
          class="absolute left-0 top-[calc(100%+0.375rem)] z-50 flex w-72 max-w-[calc(100vw-3rem)] flex-col overflow-hidden rounded-xl border border-dark-border bg-slate-900 shadow-2xl ring-1 ring-white/[0.06]"
          data-test="chips-overflow-popover"
          @click.stop
        >
          <div class="flex items-center justify-between gap-2 border-b border-dark-border/80 bg-dark-bg/40 px-3 py-2 text-xs">
            <span class="font-medium tabular-nums text-slate-200">
              รายการเพิ่มเติม ({{ overflowChips.length }})
            </span>
            <button
              type="button"
              class="font-medium text-dark-muted transition duration-150 hover:text-rose-400 motion-reduce:transition-none"
              @click="clearDivisions(); setPopover(null)"
            >
              ล้างทั้งหมด
            </button>
          </div>
          <ul class="flex max-h-56 flex-col gap-0.5 overflow-y-auto p-1.5">
            <li
              v-for="chip in overflowChips"
              :key="chip.key"
              class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-xs text-slate-200 transition duration-150 hover:bg-slate-800/80 motion-reduce:transition-none"
              :data-test="chip.testId"
            >
              <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-sky-400" />
              <span class="min-w-0 flex-1 truncate font-medium">{{ chip.label }}</span>
              <span v-if="chip.abbreviation" class="shrink-0 text-[0.6875rem] text-slate-500">
                {{ chip.abbreviation }}
              </span>
              <button
                type="button"
                class="inline-flex size-5 shrink-0 items-center justify-center rounded-full text-dark-muted transition duration-150 hover:bg-rose-500/20 hover:text-rose-400 motion-reduce:transition-none"
                :aria-label="chip.ariaLabel"
                :data-test="chip.removeTestId"
                @click="chip.onRemove()"
              >
                <X aria-hidden="true" class="size-3" />
              </button>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </section>
</template>
