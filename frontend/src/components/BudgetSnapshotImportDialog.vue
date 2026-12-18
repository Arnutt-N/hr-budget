<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Dialog from 'primevue/dialog'
import Button from 'primevue/button'
import Message from 'primevue/message'
import { importSnapshots, importSnapshotsRollback } from '@/api/budgetSnapshots'
import type { ImportError, ImportResult, ImportRow } from '@/types/budget-snapshot'

const visible = defineModel<boolean>('visible', { default: false })
const emit = defineEmits<{ imported: [] }>()

const rows = ref<ImportRow[]>([])
const fileName = ref('')
const parseError = ref('')
const requestError = ref('')
const errors = ref<ImportError[]>([])
const dryRun = ref<ImportResult | null>(null)
const saved = ref<ImportResult | null>(null)
const busy = ref(false)
// PR-03: sha256 of the selected file bytes. Bound to the dry-run preview —
// picking a different file (different hash) always re-runs the preview, and
// the confirm step sends the hash the server previews against.
const fileHash = ref('')
const rollingBack = ref(false)
const rollbackResult = ref<{ deleted: number; skipped: number; restored: number } | null>(null)

const validCount = computed(() => {
  if (dryRun.value && dryRun.value.errors.length === 0) return dryRun.value.valid_count
  const invalid = new Set<number>()
  for (const error of errors.value) {
    if (typeof error.index === 'number') invalid.add(error.index)
  }
  return Math.max(0, rows.value.length - invalid.size)
})
const invalidCount = computed(() => rows.value.length - validCount.value)
const canConfirm = computed(
  () =>
    rows.value.length > 0 &&
    errors.value.length === 0 &&
    requestError.value === '' &&
    dryRun.value !== null &&
    saved.value === null &&
    !busy.value,
)

function resetState(): void {
  rows.value = []
  fileName.value = ''
  parseError.value = ''
  requestError.value = ''
  errors.value = []
  dryRun.value = null
  saved.value = null
  busy.value = false
  fileHash.value = ''
  rollingBack.value = false
  rollbackResult.value = null
}

async function sha256OfFile(file: File): Promise<string> {
  // ponytail: crypto.subtle needs a secure context and File.arrayBuffer in
  // every host; fall back to '' (server hashes canonical rows anyway).
  try {
    if (typeof crypto === 'undefined' || !crypto.subtle || typeof file.arrayBuffer !== 'function') {
      return ''
    }
    const buffer = await file.arrayBuffer()
    const digest = await crypto.subtle.digest('SHA-256', buffer)
    return Array.from(new Uint8Array(digest))
      .map((byte) => byte.toString(16).padStart(2, '0'))
      .join('')
  } catch {
    return ''
  }
}

watch(visible, (open) => {
  if (!open) resetState()
})

/** Error payloads arrive either as [{index,field,message}] or {field: message}. */
function normalizeErrors(value: unknown): ImportError[] {
  if (Array.isArray(value)) {
    return value
      .map((item): ImportError | null => {
        if (typeof item === 'string') return { message: item }
        if (item !== null && typeof item === 'object') {
          const record = item as Record<string, unknown>
          return {
            index: typeof record.index === 'number' ? record.index : undefined,
            field: typeof record.field === 'string' ? record.field : undefined,
            message: String(record.message ?? 'ข้อมูลไม่ถูกต้อง'),
          }
        }
        return null
      })
      .filter((item): item is ImportError => item !== null)
  }
  if (value !== null && typeof value === 'object') {
    return Object.entries(value as Record<string, unknown>).map(([field, message]) => {
      // DTO errors are keyed "rows.{index}.{field}"; pull the row out so the
      // valid/invalid counts are right and the message names the row.
      const match = /^rows\.(\d+)\.(.+)$/.exec(field)
      return {
        index: match ? Number(match[1]) : undefined,
        field: match ? match[2] : field,
        message: String(message),
      }
    })
  }
  return []
}

function parseJsonRows(text: string): ImportRow[] {
  const parsed: unknown = JSON.parse(text)
  let list: unknown
  if (Array.isArray(parsed)) {
    list = parsed
  } else if (parsed !== null && typeof parsed === 'object' && Array.isArray((parsed as { rows?: unknown }).rows)) {
    list = (parsed as { rows: unknown[] }).rows
  } else {
    throw new Error('ไฟล์ JSON ต้องเป็นอาร์เรย์ของรายการ หรือ {"rows": [...]}')
  }
  if (!Array.isArray(list) || !list.every((row) => row !== null && typeof row === 'object' && !Array.isArray(row))) {
    throw new Error('แต่ละรายการในไฟล์ JSON ต้องเป็นออบเจกต์')
  }
  return list as ImportRow[]
}

/** Minimal RFC 4180 reader: quoted cells, escaped quotes, CRLF. */
function parseCsvTable(text: string): string[][] {
  const table: string[][] = []
  let row: string[] = []
  let cell = ''
  let quoted = false

  for (let i = 0; i < text.length; i++) {
    const ch = text[i]
    if (quoted) {
      if (ch === '"') {
        if (text[i + 1] === '"') {
          cell += '"'
          i++
        } else {
          quoted = false
        }
      } else {
        cell += ch
      }
      continue
    }
    if (ch === '"') {
      quoted = true
    } else if (ch === ',') {
      row.push(cell)
      cell = ''
    } else if (ch === '\n') {
      row.push(cell)
      table.push(row)
      row = []
      cell = ''
    } else if (ch !== '\r') {
      cell += ch
    }
  }
  if (cell !== '' || row.length > 0) {
    row.push(cell)
    table.push(row)
  }
  return table
}

function parseCsvRows(text: string): ImportRow[] {
  const table = parseCsvTable(text)
  if (table.length < 2) {
    throw new Error('ไฟล์ CSV ต้องมีหัวตารางและอย่างน้อย 1 รายการ')
  }
  const header = table[0].map((name) => name.replace(/^﻿/, '').trim())
  if (header.every((name) => name === '')) {
    throw new Error('ไม่พบชื่อคอลัมน์ในหัวตาราง CSV')
  }

  return table
    .slice(1)
    .filter((cells) => cells.some((value) => value.trim() !== ''))
    .map((cells) => {
      const record: ImportRow = {}
      header.forEach((key, index) => {
        if (key === '') return
        const value = (cells[index] ?? '').trim()
        // Empty cells are omitted so the server fills its own defaults.
        if (value !== '') record[key] = value
      })
      return record
    })
}

async function onFile(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return

  resetState()
  fileName.value = file.name

  try {
    fileHash.value = await sha256OfFile(file)
    const text = await file.text()
    rows.value = file.name.toLowerCase().endsWith('.json')
      ? parseJsonRows(text)
      : parseCsvRows(text)
    if (rows.value.length === 0) {
      throw new Error('ไม่พบรายการข้อมูลในไฟล์')
    }
    await runDryRun()
  } catch (e) {
    rows.value = []
    parseError.value = e instanceof Error ? e.message : 'อ่านไฟล์ไม่สำเร็จ'
  }
}

async function runDryRun(): Promise<void> {
  busy.value = true
  requestError.value = ''
  try {
    const res = await importSnapshots({ rows: rows.value, dry_run: true, content_hash: fileHash.value || undefined })
    if (res.success && res.data) {
      dryRun.value = res.data
      errors.value = normalizeErrors(res.data.errors)
    } else {
      errors.value = normalizeErrors(res.details)
      dryRun.value = errors.value.length > 0
        ? {
            valid_count: validCount.value,
            errors: errors.value,
            inserted: 0,
            updated: 0,
            dry_run: true,
            content_hash: '',
            batch_id: null,
            unchanged: false,
            diff: { new: [], changed: [], unchanged: [], unmatched: [] },
          }
        : null
      requestError.value = res.error ?? 'ตรวจสอบข้อมูลไม่สำเร็จ'
    }
  } catch (e) {
    dryRun.value = null
    requestError.value = e instanceof Error ? e.message : 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ'
  } finally {
    busy.value = false
  }
}

async function confirmImport(): Promise<void> {
  if (!canConfirm.value) return
  busy.value = true
  requestError.value = ''
  try {
    const res = await importSnapshots({ rows: rows.value, dry_run: false, content_hash: fileHash.value || undefined })
    if (!res.success || !res.data) {
      const details = normalizeErrors(res.details)
      if (details.length > 0) errors.value = details
      requestError.value = res.error ?? 'บันทึกข้อมูลไม่สำเร็จ'
      return
    }
    saved.value = res.data
    dryRun.value = null
    emit('imported')
  } catch (e) {
    requestError.value = e instanceof Error ? e.message : 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ'
  } finally {
    busy.value = false
  }
}

async function rollbackSaved(): Promise<void> {
  const batchId = saved.value?.batch_id
  if (!batchId || rollingBack.value) return
  rollingBack.value = true
  requestError.value = ''
  try {
    const res = await importSnapshotsRollback(batchId)
    if (res.success && res.data) {
      rollbackResult.value = res.data
      emit('imported')
    } else {
      requestError.value = res.error ?? 'ย้อนชุดไม่สำเร็จ'
    }
  } catch (e) {
    requestError.value = e instanceof Error ? e.message : 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ'
  } finally {
    rollingBack.value = false
  }
}
</script>

<template>
  <Dialog v-model:visible="visible" header="นำเข้าผลเบิกจ่ายสะสม" modal class="w-full max-w-3xl">
    <div class="space-y-4">
      <p class="text-sm text-dark-muted">
        เลือกไฟล์ JSON (อาร์เรย์ของรายการ หรือ {"rows": [...]}) หรือ CSV
        ที่มีหัวตารางตรงกับชื่อฟิลด์ของรายการนำเข้า ระบบจะตรวจสอบข้อมูลก่อนบันทึกจริง
      </p>

      <div>
        <input
          type="file"
          accept=".json,.csv"
          aria-label="เลือกไฟล์ JSON หรือ CSV"
          :disabled="busy"
          class="block w-full cursor-pointer rounded-lg border border-dark-border bg-dark-bg px-3 py-2 text-sm text-dark-muted file:mr-3 file:rounded-md file:border-0 file:bg-sky-600 file:px-3 file:py-1.5 file:text-sm file:text-white"
          @change="onFile"
        />
        <p v-if="fileName" class="mt-1 text-xs text-dark-muted">ไฟล์: {{ fileName }}</p>
      </div>

      <Message v-if="parseError" severity="error" :closable="false">{{ parseError }}</Message>
      <Message v-if="requestError" severity="error" :closable="false">{{ requestError }}</Message>

      <div v-if="dryRun || saved" class="rounded-lg border border-dark-border bg-dark-bg px-4 py-3 text-sm">
        <p class="font-medium text-white">ตรวจพบ {{ validCount }} รายการถูกต้อง</p>
        <p class="text-dark-muted">
          ทั้งหมด {{ rows.length }} รายการ · ถูกต้อง {{ validCount }} · ไม่ถูกต้อง {{ invalidCount }}
        </p>
        <p v-if="saved" class="mt-1 text-emerald-400">
          บันทึกสำเร็จ: เพิ่ม {{ saved.inserted }} รายการ, อัปเดต {{ saved.updated }} รายการ
        </p>
        <p v-if="saved?.unchanged" class="mt-1 text-sky-400">
          ไฟล์นี้เคยนำเข้าแล้วด้วยค่าเดิม ระบบข้ามการบันทึกซ้ำ (ยอดไม่เปลี่ยนแปลง)
        </p>
        <p v-if="dryRun?.unchanged && !saved" class="mt-1 text-sky-400">
          ค่าทั้งหมดในไฟล์ตรงกับข้อมูลปัจจุบัน การยืนยันจะไม่เปลี่ยนยอดเดิม
        </p>

        <div v-if="dryRun && !saved && dryRun.diff" class="mt-3 space-y-2">
          <p class="font-medium text-white">ผลต่างก่อนยืนยัน</p>
          <p class="text-dark-muted">
            แถวใหม่ {{ dryRun.diff.new.length }} · แถวที่ค่าเปลี่ยน {{ dryRun.diff.changed.length }} ·
            แถวที่เหมือนเดิม {{ dryRun.diff.unchanged.length }} · แถวที่จับคู่ไม่ได้ {{ dryRun.diff.unmatched.length }}
          </p>

          <div v-if="dryRun.diff.new.length > 0">
            <p class="text-xs font-medium text-emerald-300">แถวใหม่</p>
            <ul class="max-h-40 space-y-1 overflow-y-auto text-xs text-dark-muted">
              <li v-for="row in dryRun.diff.new" :key="`new-${row.index}`">
                แถวที่ {{ row.index + 1 }} · หน่วยงาน {{ row.organization_id ?? '-' }} ·
                {{ row.snapshot_date }} ({{ row.snapshot_scope }})
              </li>
            </ul>
          </div>

          <div v-if="dryRun.diff.changed.length > 0">
            <p class="text-xs font-medium text-amber-300">แถวที่ค่าเปลี่ยน</p>
            <ul class="max-h-40 space-y-1 overflow-y-auto text-xs text-dark-muted">
              <li v-for="row in dryRun.diff.changed" :key="`changed-${row.index}`">
                แถวที่ {{ row.index + 1 }} · หน่วยงาน {{ row.organization_id ?? '-' }} ·
                {{ row.snapshot_date }} ({{ row.snapshot_scope }})
                <span v-for="(change, field) in row.changes" :key="field" class="block text-amber-200">
                  {{ field }}: {{ change.from }} → {{ change.to }}
                </span>
              </li>
            </ul>
          </div>

          <div v-if="dryRun.diff.unchanged.length > 0">
            <p class="text-xs font-medium text-sky-300">แถวที่เหมือนเดิม</p>
            <ul class="max-h-40 space-y-1 overflow-y-auto text-xs text-dark-muted">
              <li v-for="row in dryRun.diff.unchanged" :key="`unchanged-${row.index}`">
                แถวที่ {{ row.index + 1 }} · หน่วยงาน {{ row.organization_id ?? '-' }} ·
                {{ row.snapshot_date }} ({{ row.snapshot_scope }})
              </li>
            </ul>
          </div>

          <div v-if="dryRun.diff.unmatched.length > 0">
            <p class="text-xs font-medium text-red-300">แถวที่จับคู่ไม่ได้</p>
            <ul class="max-h-40 space-y-1 overflow-y-auto text-xs text-red-200">
              <li v-for="row in dryRun.diff.unmatched" :key="`unmatched-${row.index}`">
                แถวที่ {{ row.index + 1 }} · หน่วยงาน {{ row.organization_id ?? '-' }} · {{ row.snapshot_date }}
                <span v-for="(message, field) in row.errors" :key="field" class="block">
                  {{ field }} — {{ message }}
                </span>
              </li>
            </ul>
          </div>
        </div>
        <div v-if="saved?.batch_id" class="mt-3 flex items-center gap-3">
          <Button
            label="ย้อนชุดนี้"
            severity="secondary"
            text
            :disabled="rollingBack || rollbackResult !== null"
            :loading="rollingBack"
            @click="rollbackSaved"
          />
          <span v-if="rollbackResult" class="text-amber-300">
            ย้อนชุดแล้ว: ลบ {{ rollbackResult.deleted }} รายการ, คืนค่าเดิม {{ rollbackResult.restored }} รายการ,
            คงค่าใหม่ที่แก้ภายหลัง {{ rollbackResult.skipped }} รายการ
          </span>
        </div>
      </div>

      <div v-if="errors.length > 0" class="rounded-lg border border-red-900 bg-red-950/40 px-4 py-3">
        <p class="mb-2 text-sm font-medium text-red-300">รายการที่ไม่ผ่านการตรวจสอบ</p>
        <ul class="max-h-56 space-y-1 overflow-y-auto text-sm text-red-200">
          <li v-for="(error, i) in errors" :key="`${error.index}-${error.field}-${i}`">
            <span v-if="typeof error.index === 'number'">แถวที่ {{ error.index + 1 }} · </span>
            <span v-if="error.field">{{ error.field }} — </span>{{ error.message }}
          </li>
        </ul>
      </div>
    </div>

    <template #footer>
      <div class="flex justify-end gap-2">
        <Button label="ปิด" severity="secondary" text @click="visible = false" />
        <Button
          label="ยืนยันบันทึก"
          :disabled="!canConfirm"
          :loading="busy"
          @click="confirmImport"
        />
      </div>
    </template>
  </Dialog>
</template>
