<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { FinBadge, FinButton, FinCard, FinMoneyDisplay } from '@/components/ui';
import { useGoalsStore } from '@/stores/goals';
import type { FinancialGoalItem } from '@/types/goals';

const props = defineProps<{
  goal: FinancialGoalItem;
}>();

const goalsStore = useGoalsStore();
const projection = computed(() => goalsStore.activeProjection);

const initialMonthly = computed(() =>
  Math.max(0, Math.round(Number(projection.value?.effective_monthly_pace ?? props.goal.planned_monthly_contribution ?? 0))),
);

const simulatedMonthly = ref(initialMonthly.value);
const adopting = ref(false);

watch(initialMonthly, (val) => {
  if (simulatedMonthly.value === 0 && val > 0) {
    simulatedMonthly.value = val;
  }
});

const sliderMax = computed(() => {
  const req = Number(projection.value?.required_monthly_contribution ?? 0);
  const base = Math.max(req * 2, Number(props.goal.target_amount) / 4, 1000);
  return Math.ceil(base / 100) * 100;
});

const paceTone = computed(() => {
  switch (projection.value?.pace_status) {
    case 'completed':
    case 'ahead_of_schedule':
      return 'income' as const;
    case 'on_track':
      return 'transfer' as const;
    case 'behind_schedule':
      return 'warning' as const;
    default:
      return 'expense' as const;
  }
});

async function runSimulation(): Promise<void> {
  await goalsStore.fetchProjection(props.goal.id, String(simulatedMonthly.value));
}

async function adoptPlannedMonthly(): Promise<void> {
  adopting.value = true;
  try {
    await goalsStore.adjustGoal(props.goal.id, {
      planned_monthly_contribution: String(simulatedMonthly.value),
    });
  } finally {
    adopting.value = false;
  }
}
</script>

<template>
  <FinCard
    v-if="projection"
    title="Interactive Goal Pace Simulator"
  >
    <div class="space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <span class="block text-xs text-white/55">Projected Completion Date</span>
          <span class="text-lg font-bold text-white">
            {{ projection.projected_completion_date ?? 'Stalled (Increase monthly savings)' }}
          </span>
        </div>
        <FinBadge
          :label="projection.pace_status.replace(/_/g, ' ')"
          :tone="paceTone"
        />
      </div>

      <div class="space-y-2 rounded-lg border border-white/10 bg-white/5 p-3">
        <div class="flex items-center justify-between text-xs">
          <span class="text-white/70">Simulated Monthly Contribution</span>
          <FinMoneyDisplay
            :amount="String(simulatedMonthly)"
            :currency-code="goal.currency_code"
            color-mode="income"
          />
        </div>
        <input
          v-model.number="simulatedMonthly"
          type="range"
          min="0"
          :max="sliderMax"
          step="50"
          class="w-full accent-sky-400"
          @change="runSimulation"
        >
        <div class="flex items-center justify-between text-[11px] text-white/50">
          <span>0</span>
          <span v-if="projection.required_monthly_contribution">
            Required: {{ projection.required_monthly_contribution }} {{ goal.currency_code }}/mo
          </span>
          <span>{{ sliderMax }}</span>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
        <span
          v-if="Number(projection.monthly_shortfall) > 0"
          class="text-amber-300"
        >
          Shortfall: {{ projection.monthly_shortfall }} {{ goal.currency_code }}/mo behind target date
        </span>
        <span
          v-else
          class="text-emerald-300"
        >
          On pace to meet or beat target!
        </span>

        <FinButton
          variant="secondary"
          size="sm"
          :loading="adopting"
          @click="adoptPlannedMonthly"
        >
          Adopt as Planned Monthly Contribution
        </FinButton>
      </div>
    </div>
  </FinCard>
</template>
