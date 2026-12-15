<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinEmptyState,
  FinErrorBanner,
  FinMetricStrip,
  FinMoneyDisplay,
  FinProgressBar,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import EmergencyFundReadinessCard from '@/modules/goals/components/EmergencyFundReadinessCard.vue';
import GoalFormModal from '@/modules/goals/components/GoalFormModal.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useGoalsStore } from '@/stores/goals';
import { useLiabilitiesStore } from '@/stores/liabilities';
import type { GoalStatus } from '@/types/goals';

const router = useRouter();
const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const goalsStore = useGoalsStore();
const liabilitiesStore = useLiabilitiesStore();

const showCreateModal = ref(false);
const statusFilter = ref<'all' | GoalStatus>('all');

const baseCurrency = computed(
  () => authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const filteredGoals = computed(() => {
  const list = statusFilter.value === 'all'
    ? goalsStore.goals.filter((g) => g.status !== 'cancelled')
    : goalsStore.goals.filter((g) => g.status === statusFilter.value);
  return [...list].sort((a, b) => a.priority - b.priority);
});

const kpiItems = computed<MetricStripItem[]>(() => {
  const active = goalsStore.goals.filter((g) => g.status === 'active' || g.status === 'completed');
  let totalSaved = 0;
  let totalTarget = 0;
  for (const g of active) {
    totalSaved += Number(g.current_amount);
    totalTarget += Number(g.target_amount);
  }
  const pct = totalTarget > 0 ? Math.min(100, (totalSaved / totalTarget) * 100).toFixed(1) : '0.0';
  const cur = baseCurrency.value;

  return [
    {
      id: 'goals-saved',
      label: 'Total Goal Savings',
      value: formatDecimalMoney(totalSaved.toFixed(2), { currencyCode: cur }),
      caption: 'Earmarked across funding accounts',
      tone: 'income',
    },
    {
      id: 'goals-target',
      label: 'Combined Goal Target',
      value: formatDecimalMoney(totalTarget.toFixed(2), { currencyCode: cur }),
      caption: `${active.length} active/completed goal(s)`,
      tone: 'transfer',
    },
    {
      id: 'goals-pct',
      label: 'Overall Completion',
      value: `${pct}%`,
      caption: 'Weighted across all goals',
      tone: 'neutral',
    },
  ];
});

function goalPercent(current: string, target: string): number {
  const t = Number(target);
  if (t <= 0) return 0;
  return Math.min(100, Math.round((Number(current) / t) * 100));
}

function openDetail(id: number): void {
  void router.push({ name: 'goals.detail', params: { id: String(id) } });
}

onMounted(async () => {
  await Promise.all([
    goalsStore.fetchGoals(),
    goalsStore.fetchEmergencyReadiness(),
    accountsStore.fetchAccounts(),
    liabilitiesStore.fetchLiabilities(),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-semibold text-white">Savings &amp; Financial Goals</h1>
          <p class="text-sm text-white/60">
            Earmark savings across accounts, build your Emergency Fund, and track Debt-Free milestones.
          </p>
        </div>

        <FinButton
          variant="primary"
          @click="showCreateModal = true"
        >
          <i class="zmdi zmdi-plus mr-1" /> New Goal
        </FinButton>
      </div>

      <FinErrorBanner
        v-if="goalsStore.error"
        :message="goalsStore.error"
      />

      <EmergencyFundReadinessCard />

      <FinMetricStrip :items="kpiItems" />

      <div class="flex flex-wrap gap-2">
        <button
          v-for="st in (['all', 'active', 'completed', 'paused'] as const)"
          :key="st"
          type="button"
          class="rounded-full border px-3 py-1 text-xs font-medium capitalize transition"
          :class="
            statusFilter === st
              ? 'border-sky-400 bg-sky-500/20 text-sky-200'
              : 'border-white/15 bg-white/5 text-white/70 hover:bg-white/10'
          "
          @click="statusFilter = st"
        >
          {{ st }}
        </button>
      </div>

      <div
        v-if="filteredGoals.length > 0"
        class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
      >
        <FinCard
          v-for="goal in filteredGoals"
          :key="goal.id"
          class="cursor-pointer transition hover:border-sky-400/40"
          @click="openDetail(goal.id)"
        >
          <div class="flex items-start justify-between gap-2">
            <div>
              <h3 class="text-sm font-semibold text-white">{{ goal.name }}</h3>
              <p class="mt-0.5 text-xs capitalize text-white/55">
                {{ goal.goal_type.replace(/_/g, ' ') }} &middot; Priority #{{ goal.priority }}
              </p>
            </div>
            <FinBadge
              :label="goal.status"
              :tone="goal.status === 'completed' ? 'income' : goal.status === 'paused' ? 'warning' : 'transfer'"
            />
          </div>

          <div class="mt-4 space-y-2">
            <div class="flex items-baseline justify-between text-xs">
              <FinMoneyDisplay
                :amount="goal.current_amount"
                :currency-code="goal.currency_code"
                color-mode="income"
              />
              <span class="text-white/55">
                of
                <FinMoneyDisplay
                  :amount="goal.target_amount"
                  :currency-code="goal.currency_code"
                  color-mode="neutral"
                />
              </span>
            </div>

            <FinProgressBar :value-pct="goalPercent(goal.current_amount, goal.target_amount)" />

            <div class="flex items-center justify-between text-[11px] text-white/55">
              <span>{{ goalPercent(goal.current_amount, goal.target_amount) }}% complete</span>
              <span v-if="goal.target_date">Target: {{ goal.target_date }}</span>
            </div>
          </div>
        </FinCard>
      </div>

      <FinEmptyState
        v-else-if="!goalsStore.loading"
        icon="zmdi zmdi-flag"
        title="No financial goals yet"
        description="Start with an Emergency Fund, a purchase goal, or a Debt-Free payoff target."
        action-label="Create First Goal"
        @action="showCreateModal = true"
      />
    </div>

    <GoalFormModal
      :open="showCreateModal"
      :default-currency="baseCurrency"
      @close="showCreateModal = false"
      @created="goalsStore.fetchEmergencyReadiness()"
    />
  </AppShell>
</template>
