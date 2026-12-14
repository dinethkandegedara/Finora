<script setup lang="ts">
import { FinBadge, FinMoneyDisplay } from '@/components/ui';
import type { UnallocatedFundsPayload } from '@/types/budgets';

defineProps<{
  data: UnallocatedFundsPayload | null;
}>();
</script>

<template>
  <div
    v-if="data"
    class="rounded-xl border p-4 transition"
    :class="
      data.is_over_allocated
        ? 'border-rose-500/40 bg-rose-500/10'
        : 'border-sky-400/25 bg-sky-500/10'
    "
  >
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
      <div>
        <div class="flex items-center gap-2">
          <i
            class="zmdi text-base"
            :class="data.is_over_allocated ? 'zmdi-alert-circle text-rose-300' : 'zmdi-balance-wallet text-sky-300'"
          />
          <h3 class="text-sm font-semibold text-white">Unallocated Liquid Funds</h3>
          <FinBadge
            :label="data.is_over_allocated ? 'Over-Allocated' : 'Available'"
            :tone="data.is_over_allocated ? 'danger' : 'income'"
          />
        </div>
        <p class="mt-1 text-xs text-white/65">
          Budgetable Liquid Cash &minus; Active Envelopes &minus; Earmarked Goals = Unallocated Funds
        </p>
      </div>

      <div class="grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
        <div class="rounded-lg bg-black/25 px-3 py-2">
          <span class="block text-white/50">Liquid Cash</span>
          <FinMoneyDisplay
            :amount="data.budgetable_liquid_cash"
            :currency-code="data.currency_code"
            color-mode="neutral"
          />
        </div>
        <div class="rounded-lg bg-black/25 px-3 py-2">
          <span class="block text-white/50">Envelopes</span>
          <FinMoneyDisplay
            :amount="data.total_envelopes_funded"
            :currency-code="data.currency_code"
            color-mode="neutral"
          />
        </div>
        <div class="rounded-lg bg-black/25 px-3 py-2">
          <span class="block text-white/50">Earmarked Goals</span>
          <FinMoneyDisplay
            :amount="data.total_earmarked_goals"
            :currency-code="data.currency_code"
            color-mode="neutral"
          />
        </div>
        <div class="rounded-lg bg-black/35 px-3 py-2">
          <span class="block text-white/60">Unallocated</span>
          <FinMoneyDisplay
            :amount="data.unallocated_funds"
            :currency-code="data.currency_code"
            :color-mode="data.is_over_allocated ? 'expense' : 'income'"
          />
        </div>
      </div>
    </div>
  </div>
</template>
