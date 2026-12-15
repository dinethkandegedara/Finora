<script setup lang="ts">
import { computed } from 'vue';
import { FinBadge, FinCard, FinMoneyDisplay, FinProgressBar } from '@/components/ui';
import { useGoalsStore } from '@/stores/goals';

const goalsStore = useGoalsStore();
const readiness = computed(() => goalsStore.emergencyReadiness);

const tierLabel = computed(() => {
  switch (readiness.value?.readiness_tier) {
    case 'strong':
      return 'Strong (6m+)';
    case 'solid':
      return 'Solid (3–6m)';
    case 'building':
      return 'Building (1–3m)';
    default:
      return 'Critical (< 1m)';
  }
});

const tierTone = computed(() => {
  switch (readiness.value?.readiness_tier) {
    case 'strong':
      return 'income' as const;
    case 'solid':
      return 'transfer' as const;
    case 'building':
      return 'warning' as const;
    default:
      return 'expense' as const;
  }
});

const runwayPct = computed(() => {
  const m = Number(readiness.value?.months_covered ?? 0);
  return Math.min(100, Math.round((m / 12) * 100));
});
</script>

<template>
  <FinCard
    v-if="readiness"
    title="Emergency Fund Readiness &amp; Runway"
  >
    <div
      v-if="readiness.requires_manual_baseline"
      class="rounded-lg border border-amber-400/30 bg-amber-500/10 p-3 text-xs text-amber-200"
    >
      <i class="zmdi zmdi-info-outline mr-1.5" />
      Log essential living expenses or create a starter Emergency Fund goal to calculate your exact survival runway in months.
    </div>

    <div
      v-else
      class="space-y-4"
    >
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <span class="block text-xs text-white/55">Essential Living Runway</span>
          <span class="text-2xl font-bold text-white">{{ readiness.months_covered }} Months</span>
        </div>
        <FinBadge
          :label="tierLabel"
          :tone="tierTone"
        />
      </div>

      <div class="space-y-1.5">
        <FinProgressBar :value-pct="runwayPct" />
        <div class="flex justify-between text-[11px] text-white/50">
          <span>0m</span>
          <span>3m Starter</span>
          <span>6m Recommended</span>
          <span>12m Strong</span>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-3 border-t border-white/10 pt-3 text-xs sm:grid-cols-3">
        <div>
          <span class="block text-white/50">Emergency Balance</span>
          <FinMoneyDisplay
            :amount="readiness.emergency_fund_balance_base"
            :currency-code="readiness.base_currency_code"
            color-mode="income"
          />
        </div>
        <div>
          <span class="block text-white/50">Avg Monthly Essential Burn</span>
          <FinMoneyDisplay
            :amount="readiness.average_monthly_essential_expenses_base"
            :currency-code="readiness.base_currency_code"
            color-mode="neutral"
          />
        </div>
        <div>
          <span class="block text-white/50">Gap to 6-Month Target</span>
          <FinMoneyDisplay
            :amount="readiness.gap_to_6_months_base"
            :currency-code="readiness.base_currency_code"
            :color-mode="Number(readiness.gap_to_6_months_base) > 0 ? 'expense' : 'income'"
          />
        </div>
      </div>
    </div>
  </FinCard>
</template>
