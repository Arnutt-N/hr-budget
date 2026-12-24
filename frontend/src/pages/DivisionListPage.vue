<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus } from '@lucide/vue'
import { computed, nextTick, ref, watch } from 'vue'
import TreeTable, { type TreeTableExpandedKeys } from 'primevue/treetable'
import Column, { type ColumnPassThroughMethodOptions } from 'primevue/column'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import Checkbox from 'primevue/checkbox'
import Tag from 'primevue/tag'
import ToggleSwitch from 'primevue/toggleswitch'
import PageHeader from '@/components/PageHeader.vue'
import QueryErrorState from '@/components/QueryErrorState.vue'
import ListEmptyState from '@/components/ListEmptyState.vue'
import RowActions from '@/components/RowActions.vue'
import UnitFormDialog from '@/components/UnitFormDialog.vue'
import { useCloseUnitConfirm } from '@/composables/useCloseUnitConfirm'
import { useDeleteAction } from '@/composables/useDeleteAction'
import { useNotify } from '@/composables/useNotify'
import {
  ORG_TYPE_LABELS,
  buildUnitTree,
  canHaveSubUnits,
  departmentOptions,
  flattenUnitTree,
  countOpenSubUnits,
  isActiveOrganization,
  isSubUnit,
  siblingOrderUpdates,
  siblingsById,
  type UnitTreeNode,
} from '@/lib/organizationTree'
import {
  useAllOrganizations,
  useDeleteOrganization,
  useReorderOrganizations,
  useUpdateOrganization,
} from '@/queries/useOrganizations'
import type { Organization } from '@/types/organization'

const PAGE_SIZE = 25

const notify = useNotify()
const { data, isLoading, isError, error } = useAllOrganizations()
const rows = computed(() => data.value ?? [])
const updateMutation = useUpdateOrganization()
const reorderMutation = useReorderOrganizations()
const confirmUnitDelete = useDeleteAction(useDeleteOrganization(), { success: 'ลบกอง/สำนักสำเร็จ' })

// ---------- filters ----------
const departmentId = ref<number | null>(null)
const search = ref('')
const includeInactive = ref(false)
const isSearching = computed(() => search.value.trim() !== '')

const departmentGroups = computed(() =>
  departmentOptions(
    rows.value.filter(
      (org) =>
        org.org_type !== 'department' ||
        includeInactive.value ||
        org.id === departmentId.value ||
        isActiveOrganization(org),
    ),
  ),
)

watch(
  departmentGroups,
  (groups) => {
    const items = groups.flatMap((group) => group.items)
    if (items.some((item) => item.value === departmentId.value)) return
    departmentId.value = (items.find((item) => item.isActive) ?? items[0])?.value ?? null
  },
  { immediate: true },
)

const nodes = computed(() =>
  departmentId.value === null
    ? []
    : buildUnitTree(rows.value, departmentId.value, {
        search: search.value,
        includeInactive: includeInactive.value,
      }),
)

// ---------- paging and expansion ----------
const first = ref(0)
const expandedKeys = ref<TreeTableExpandedKeys>({})

watch([departmentId, search, includeInactive], () => {
  first.value = 0
})
watch(departmentId, () => {
  expandedKeys.value = {}
})
// A delete can empty the last page.
watch(nodes, (list) => {
  if (first.value >= list.length) first.value = Math.max(0, Math.ceil(list.length / PAGE_SIZE) - 1) * PAGE_SIZE
})
// Search results open by themselves. `first` is watched because TreeTable
// collapses everything on a page change.
watch([nodes, first], () => {
  if (!isSearching.value) return
  expandedKeys.value = Object.fromEntries(
    flattenUnitTree(nodes.value)
      .filter((node) => node.children.length > 0)
      .map((node) => [node.key, true]),
  )
})

const togglerPt = {
  nodeToggleButton: (options: ColumnPassThroughMethodOptions) => {
    const { node } = options.context as unknown as { node: UnitTreeNode }
    return { 'aria-label': `แสดงหรือซ่อนหน่วยย่อยของ ${node.data.name_th}` }
  },
}

// ---------- ordering ----------
const siblings = computed(() => siblingsById(nodes.value))

function canMove(org: Organization, direction: -1 | 1): boolean {
  // A search hides siblings, so "one step" would be meaningless.
  if (isSearching.value || updateMutation.isPending.value || reorderMutation.isPending.value) return false
  const group = siblings.value.get(org.id) ?? []
  const index = group.findIndex((row) => row.id === org.id)
  return index >= 0 && group[index + direction] !== undefined
}

async function moveUnit(org: Organization, direction: -1 | 1): Promise<void> {
  const updates = siblingOrderUpdates(siblings.value.get(org.id) ?? [], org.id, direction)
  if (updates.length === 0) return
  await notify.run(reorderMutation.mutateAsync(updates), {
    success: 'จัดลำดับกอง/สำนักสำเร็จ',
    error: 'จัดลำดับไม่สำเร็จ',
  })
}

// ---------- status and delete ----------
const togglingId = ref<number | null>(null)
const revertingId = ref<number | null>(null)
const confirmCloseUnit = useCloseUnitConfirm()

async function setActive(id: number, active: boolean, success: string): Promise<void> {
  togglingId.value = id
  await notify.run(updateMutation.mutateAsync({ id, data: { is_active: active } }), {
    success,
    error: 'เปลี่ยนสถานะไม่สำเร็จ',
  })
  togglingId.value = null
}

async function toggleActive(org: Organization, nextActive: boolean): Promise<void> {
  if (nextActive) return setActive(org.id, true, 'เปิดใช้งานหน่วยงานแล้ว')
  // ToggleSwitch has already flipped itself and only follows its prop when the
  // prop changes, so send off and then on again until the close is confirmed.
  revertingId.value = org.id
  await nextTick()
  revertingId.value = null

  const openSubUnits = countOpenSubUnits(rows.value, org.id)
  const success = openSubUnits ? 'ปิดใช้งานหน่วยงานและหน่วยย่อยทั้งหมดแล้ว' : 'ปิดใช้งานหน่วยงานแล้ว'
  confirmCloseUnit(org.name_th, openSubUnits, () => setActive(org.id, false, success))
}

function onDelete(org: Organization): void {
  const kind = isSubUnit(org) ? 'หน่วยย่อย' : 'กอง/สำนัก'
  confirmUnitDelete(`ยืนยันลบ${kind} "${org.name_th}"?`, org.id)
}

// ---------- create/edit dialog ----------
const showDialog = ref(false)
const editingUnit = ref<Organization | null>(null)
const newParentId = ref<number | null>(null)

function openCreate(parentId: number | null): void {
  if (parentId === null) return
  editingUnit.value = null
  newParentId.value = parentId
  showDialog.value = true
}

function openEdit(org: Organization): void {
  editingUnit.value = org
  showDialog.value = true
}

// Open the parent so a new or moved sub-unit is in view.
function onSaved(parentId: number): void {
  expandedKeys.value = { ...expandedKeys.value, [String(parentId)]: true }
}
</script>

<template>
  <div>
    <PageHeader title="กอง/สำนัก">
      <Button label="เพิ่มกอง/สำนัก" :disabled="departmentId === null" @click="openCreate(departmentId)">
        <template #icon><Plus aria-hidden="true" class="h-4 w-4 shrink-0" /></template>
      </Button>
    </PageHeader>

    <QueryErrorState v-if="isError" :error="error" />

    <template v-else>
      <div class="mb-4 flex flex-wrap items-center gap-3">
        <Select
          v-model="departmentId"
          :options="departmentGroups"
          option-label="label"
          option-value="value"
          option-group-label="label"
          option-group-children="items"
          aria-label="เลือกกรม"
          placeholder="-- เลือกกรม --"
          class="w-full sm:w-80"
        />
        <InputText
          v-model="search"
          type="search"
          aria-label="ค้นหาหน่วยงาน"
          placeholder="ค้นหาชื่อ รหัส ชื่อย่อ"
          class="w-full sm:w-64"
        />
        <label class="flex items-center gap-2 text-sm">
          <Checkbox v-model="includeInactive" binary input-id="unit-include-inactive" />
          แสดงที่ปิดใช้งาน
        </label>
      </div>

      <div class="table-scroll">
        <TreeTable
          v-model:expanded-keys="expandedKeys"
          v-model:first="first"
          :value="nodes"
          :loading="isLoading"
          paginator
          :rows="PAGE_SIZE"
          size="small"
          class="overflow-hidden rounded-lg border border-dark-border shadow"
        >
          <template #empty>
            <ListEmptyState :message="isSearching ? 'ไม่พบหน่วยงานที่ค้นหา' : 'ยังไม่มีข้อมูลกอง/สำนัก'" />
          </template>

          <Column header="ชื่อ" expander :pt="togglerPt" style="min-width: 15rem">
            <template #body="{ node }">
              <span class="min-w-0">
                <span class="font-medium">{{ node.data.name_th }}</span>
                <span v-if="node.data.abbreviation" class="ml-1 text-sm text-dark-muted">({{ node.data.abbreviation }})</span>
              </span>
            </template>
          </Column>
          <Column header="รหัส">
            <template #body="{ node }">
              <span class="whitespace-nowrap font-mono text-sm">{{ node.data.code }}</span>
            </template>
          </Column>
          <Column header="ประเภท">
            <template #body="{ node }">
              <span class="whitespace-nowrap">{{ ORG_TYPE_LABELS[node.data.org_type] ?? node.data.org_type ?? '-' }}</span>
            </template>
          </Column>
          <Column header="ลำดับ">
            <template #body="{ node }">
              <div class="inline-flex items-center gap-1">
                <span class="w-8 text-center font-mono text-sm">{{ node.data.sort_order ?? 0 }}</span>
                <Button
                  text
                  rounded
                  size="small"
                  :aria-label="`เลื่อน ${node.data.name_th} ขึ้น`"
                  :disabled="!canMove(node.data, -1)"
                  @click="moveUnit(node.data, -1)"
                >
                  <template #icon><ArrowUp aria-hidden="true" class="h-3.5 w-3.5" /></template>
                </Button>
                <Button
                  text
                  rounded
                  size="small"
                  :aria-label="`เลื่อน ${node.data.name_th} ลง`"
                  :disabled="!canMove(node.data, 1)"
                  @click="moveUnit(node.data, 1)"
                >
                  <template #icon><ArrowDown aria-hidden="true" class="h-3.5 w-3.5" /></template>
                </Button>
              </div>
            </template>
          </Column>
          <Column header="สถานะ">
            <template #body="{ node }">
              <div class="inline-flex items-center gap-2">
                <ToggleSwitch
                  :model-value="revertingId !== node.data.id && isActiveOrganization(node.data)"
                  :disabled="togglingId === node.data.id"
                  :aria-label="`สลับสถานะ ${node.data.name_th}`"
                  @update:model-value="(val: boolean) => toggleActive(node.data, val)"
                />
                <Tag
                  :value="isActiveOrganization(node.data) ? 'ใช้งาน' : 'ไม่ใช้งาน'"
                  :severity="isActiveOrganization(node.data) ? 'success' : 'secondary'"
                  class="whitespace-nowrap"
                />
              </div>
            </template>
          </Column>
          <Column header="จัดการ" class="text-right">
            <template #body="{ node }">
              <RowActions class="whitespace-nowrap" @edit="openEdit(node.data)" @delete="onDelete(node.data)">
                <template #before>
                  <Button
                    v-if="canHaveSubUnits(node.data)"
                    label="เพิ่มหน่วยย่อย"
                    size="small"
                    text
                    @click="openCreate(node.data.id)"
                  />
                </template>
              </RowActions>
            </template>
          </Column>
        </TreeTable>
      </div>
    </template>

    <UnitFormDialog
      v-model:visible="showDialog"
      :rows="rows"
      :department-id="departmentId"
      :unit="editingUnit"
      :parent-id="newParentId"
      @saved="onSaved"
    />
  </div>
</template>
