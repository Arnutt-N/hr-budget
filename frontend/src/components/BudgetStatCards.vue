<script setup lang="ts">
import { computed } from 'vue'
import { Banknote, HandCoins, Landmark, Scale, Wallet } from '@lucide/vue'
import NetBudgetBreakdown from '@/components/NetBudgetBreakdown.vue'
import StatCard from '@/components/StatCard.vue'
import UsedBudgetBreakdown from '@/components/UsedBudgetBreakdown.vue'
import { baht, formatShare } from '@/lib/format'
import type { DashboardSummary } from '@/types/dashboard'

type BudgetMoney = Pick<
  DashboardSummary,
  | 'allocated_pba' | 'allocated' | 'act_returned' | 'transfer' | 'total_budget'
  | 'disbursed' | 'pending' | 'po' | 'total_used' | 'remaining'
> & Partial<Pick<DashboardSummary, 'moved_allocate' | 'moved_on_behalf'>>

const props = defineProps<{ money: BudgetMoney | undefined; loading: boolean }>()

const act = computed(() => props.money?.allocated_pba ?? null)
const allocatedShare = computed(() =>
  props.money && act.value !== null && act.value > 0
    ? `${formatShare(props.money.allocated, act.value)} ของ พ.ร.บ.`
    : undefined,
)
</script>

<template>
  <div class="grid grid-cols-1 gap-4 sm:grid-cols-2" :class="money && act === null ? 'xl:grid-cols-4' : 'xl:grid-cols-5'">
    <template v-if="loading">
      <div v-for="n in 5" :key="n" class="h-36 animate-pulse rounded-xl border border-dark-border bg-dark-card" />
    </template>
    <template v-else-if="money">
      <StatCard v-if="act !== null" label="งบตาม พ.ร.บ." :value="baht.format(act)" accent="sky" hero :icon="Landmark" />
      <StatCard
        label="งบที่ได้รับจัดสรร"
        :value="baht.format(money.allocated)"
        accent="violet"
        :hero="act === null"
        :icon="HandCoins"
        :sub="allocatedShare"
      />
      <StatCard label="งบสุทธิ" :value="baht.format(money.total_budget)" accent="cyan" :icon="Scale">
        <template #details>
          <NetBudgetBreakdown
            :allocated-pba="act"
            :allocated-received="money.allocated"
            :act-returned="money.act_returned"
            :transfer="money.transfer"
            :total-budget="money.total_budget"
            :moved-allocate="money.moved_allocate"
            :moved-on-behalf="money.moved_on_behalf"
          />
        </template>
      </StatCard>
      <StatCard
        label="ใช้ไปแล้ว"
        :value="baht.format(money.total_used)"
        accent="emerald"
        :icon="Banknote"
        :progress="{ label: 'อัตราการใช้จ่าย', part: money.total_used, whole: money.total_budget }"
      >
        <template #details>
          <UsedBudgetBreakdown
            :disbursed="money.disbursed"
            :pending="money.pending"
            :po="money.po"
            :total-used="money.total_used"
            :total-budget="money.total_budget"
          />
        </template>
      </StatCard>
      <StatCard
        label="คงเหลือ"
        :value="baht.format(money.remaining)"
        :accent="money.remaining < 0 ? 'rose' : 'amber'"
        :icon="Wallet"
        :danger="money.remaining < 0"
        :sub="money.remaining < 0 ? 'คงเหลือติดลบ (เกินวงเงินที่ได้รับ)' : undefined"
      />
    </template>
  </div>
</template>
