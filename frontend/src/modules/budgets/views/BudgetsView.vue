<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import {
  FinBadge,
  FinCard,
  FinEmptyState,
  FinErrorBanner,
  FinMetricStrip,
  FinMoneyDisplay,
  FinProgressBar,
  FinTabs,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { getGlossaryEntry } from '@/content/help/glossary';
import AppShell from '@/layouts/AppShell.vue';
import BudgetAllocationWorksheetTab from '@/modules/budgets/components/BudgetAllocationWorksheetTab.vue';
import BudgetEnvelopesTab from '@/modules/budgets/components/BudgetEnvelopesTab.vue';
import BudgetFormModal from '@/modules/budgets/components/BudgetFormModal.vue';
import PeriodRolloverWizardModal from '@/modules/budgets/components/PeriodRolloverWizardModal.vue';
import UnallocatedFundsBanner from '@/modules/budgets/components/UnallocatedFundsBanner.vue';
import { useAuthStore } from '@/stores/auth';
import { useBudgetsStore, type CreateBudgetPayload } from '@/stores/budgets';
import { useCategoriesStore } from '@/stores/categories';
import { useToastStore } from '@/stores/toast';
import type { BudgetVarianceAllocationRow } from '@/types/budgets';

type BudgetTab = 'variance' | 'worksheet' | 'envelopes';

const router = useRouter();
const authStore = useAuthStore();
const budgetsStore = useBudgetsStore();
const categoriesStore = useCategoriesStore();
const toastStore = useToastStore();

const activeTab = ref<BudgetTab>('variance');
const showCreateModal = ref(false);
const showRolloverModal = ref(false);

const baseCurrency = computed(
  () =>
    budgetsStore.variance?.currency_code ??
    selectedBudget.value?.currency_code ??
    authStore.user?.financial_profile?.base_currency_code ??
    'USD',
);

const selectedBudget = computed(
  () => budgetsStore.budgets.find((b) => b.id === budgetsStore.selectedBudgetId) ?? null,
);

const selectedPeriod = computed(
  () => budgetsStore.periods.find((p) => p.id === budgetsStore.selectedPeriodId) ?? null,
);

const tabs = computed(() => [
  { id: 'variance', label: 'Planned vs Actual' },
  { id: 'worksheet', label: 'Allocation Worksheet (ZBB / %)' },
  { id: 'envelopes', label: `Virtual Envelopes (${budgetsStore.envelopes.length})` },
]);

const kpiItems = computed<MetricStripItem[]>(() => {
  const sum = budgetsStore.variance?.summary;
  const cur = baseCurrency.value;
  const rolloverHelp = getGlossaryEntry('budget_rollover');
  const zbbHelp = getGlossaryEntry('zero_based_budgeting');
  return [
    {
      id: 'effective-budget',
      label: 'Effective Budget',
      value: formatDecimalMoney(sum?.total_effective_budget ?? '0', { currencyCode: cur }),
      caption:
        sum && Number(sum.total_rollover_in) !== 0
          ? `Includes ${formatDecimalMoney(sum.total_rollover_in, { currencyCode: cur })} rollover`
          : 'Planned for period',
      tone: 'neutral',
      helpTitle: rolloverHelp.term,
      helpText: rolloverHelp.shortTooltip,
      helpSlug: rolloverHelp.helpSlug,
    },
    {
      id: 'actual-spent',
      label: 'Actual Spent',
      value: formatDecimalMoney(sum?.total_actual_spent ?? '0', { currencyCode: cur }),
      caption: `${budgetsStore.variance?.days_elapsed ?? 0} of ${budgetsStore.variance?.total_days ?? 0} days elapsed`,
      tone: 'expense',
    },
    {
      id: 'remaining',
      label: 'Remaining Budget',
      value: formatDecimalMoney(sum?.total_remaining ?? '0', { currencyCode: cur }),
      caption: `${budgetsStore.variance?.days_remaining ?? 0} days left`,
      tone: sum && Number(sum.total_remaining) < 0 ? 'danger' : 'income',
      helpTitle: zbbHelp.term,
      helpText: zbbHelp.shortTooltip,
      helpSlug: zbbHelp.helpSlug,
    },
    {
      id: 'daily-safe',
      label: 'Daily Safe-to-Spend',
      value: formatDecimalMoney(sum?.daily_safe_to_spend ?? '0', { currencyCode: cur }),
      caption: 'Per remaining day',
      tone: 'transfer',
    },
  ];
});

function statusBadgeTone(status: BudgetVarianceAllocationRow['status']): 'income' | 'warning' | 'danger' {
  if (status === 'exceeded') return 'danger';
  if (status === 'warning') return 'warning';
  return 'income';
}

function drillDownCategory(categoryId: number | null): void {
  if (!categoryId || !budgetsStore.variance) return;
  void router.push({
    name: 'transactions.index',
    query: {
      category_id: String(categoryId),
      date_from: budgetsStore.variance.start_date,
      date_to: budgetsStore.variance.end_date,
    },
  });
}

async function addUnbudgetedCategory(categoryId: number): Promise<void> {
  if (!selectedPeriod.value) return;
  const existing = selectedPeriod.value.allocations.map((a) => ({
    category_id: a.category_id,
    allocation_group: a.allocation_group,
    label: a.label,
    planned_amount: a.planned_amount,
    rollover_mode_override: a.rollover_mode_override,
    alert_threshold_percent: a.alert_threshold_percent,
  }));
  existing.push({
    category_id: categoryId,
    allocation_group: 'wants',
    label: null,
    planned_amount: '0.0000',
    rollover_mode_override: null,
    alert_threshold_percent: 80,
  });
  await budgetsStore.upsertAllocations(selectedPeriod.value.id, existing);
  toastStore.push({ tone: 'success', message: 'Category added to current budget period.' });
  activeTab.value = 'worksheet';
}

async function handleCreateBudget(payload: CreateBudgetPayload): Promise<void> {
  try {
    const created = await budgetsStore.createBudget(payload);
    showCreateModal.value = false;
    toastStore.push({ tone: 'success', message: `Budget "${created.name}" created.` });
    await loadBudgetContext(created.id);
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to create budget.',
    });
  }
}

async function loadBudgetContext(budgetId: number): Promise<void> {
  await Promise.all([
    budgetsStore.fetchPeriods(budgetId),
    budgetsStore.fetchEnvelopes(budgetId),
    budgetsStore.fetchUnallocatedFunds(),
  ]);
  if (budgetsStore.selectedPeriodId !== null) {
    await budgetsStore.fetchPeriodDetails(budgetsStore.selectedPeriodId);
  }
}

watch(
  () => budgetsStore.selectedBudgetId,
  async (newId, oldId) => {
    if (newId !== null && newId !== oldId) {
      await loadBudgetContext(newId);
    }
  },
);

watch(
  () => budgetsStore.selectedPeriodId,
  async (newPeriodId, oldPeriodId) => {
    if (newPeriodId !== null && newPeriodId !== oldPeriodId) {
      await budgetsStore.fetchPeriodDetails(newPeriodId);
    }
  },
);

onMounted(async () => {
  await Promise.all([budgetsStore.fetchBudgets(), categoriesStore.fetchTree('expense')]);
  if (budgetsStore.selectedBudgetId !== null) {
    await loadBudgetContext(budgetsStore.selectedBudgetId);
  }
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-semibold text-white">Budgets &amp; Money Allocation</h1>
          <p class="text-sm text-white/60">
            Track planned vs actual spend, assign every dollar, and manage virtual envelopes.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-if="budgetsStore.budgets.length > 0"
            v-model.number="budgetsStore.selectedBudgetId"
            aria-label="Select budget"
            class="fin-input text-xs"
          >
            <option
              v-for="b in budgetsStore.budgets"
              :key="b.id"
              :value="b.id"
            >
              {{ b.name }} ({{ b.methodology.replace('_', ' ') }})
            </option>
          </select>

          <select
            v-if="budgetsStore.periods.length > 0"
            v-model.number="budgetsStore.selectedPeriodId"
            aria-label="Select budget period"
            class="fin-input text-xs"
          >
            <option
              v-for="p in budgetsStore.periods"
              :key="p.id"
              :value="p.id"
            >
              {{ p.period_label }} ({{ p.status }})
            </option>
          </select>

          <button
            v-if="selectedPeriod && selectedPeriod.status !== 'closed'"
            type="button"
            class="fin-btn-secondary px-3.5 py-2 text-xs"
            @click="showRolloverModal = true"
          >
            <i class="zmdi zmdi-check-circle mr-1" /> Close Period &amp; Rollover
          </button>

          <button
            type="button"
            class="fin-btn-primary px-3.5 py-2 text-xs"
            @click="showCreateModal = true"
          >
            <i class="zmdi zmdi-plus mr-1" /> New Budget
          </button>
        </div>
      </div>

      <FinErrorBanner
        v-if="budgetsStore.error"
        :message="budgetsStore.error"
      />

      <FinEmptyState
        v-if="!budgetsStore.loading && budgetsStore.budgets.length === 0"
        icon="zmdi zmdi-chart-donut"
        title="No budgets created yet"
        description="Create your first budget using Category, Zero-Based, Envelope, Percentage, or Flexible methodology."
        action-label="Create Budget"
        @action="showCreateModal = true"
      />

      <template v-else-if="selectedBudget">
        <!-- Active Alerts Banner -->
        <div
          v-if="budgetsStore.alerts && budgetsStore.alerts.alerts.length > 0"
          class="rounded-xl border border-amber-400/30 bg-amber-500/10 p-4"
        >
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 text-sm font-semibold text-amber-200">
              <i class="zmdi zmdi-alert-triangle text-base" />
              <span>{{ budgetsStore.alerts.alert_counts.total }} Active Budget Alert(s)</span>
            </div>
            <div class="flex gap-2">
              <FinBadge
                v-if="budgetsStore.alerts.alert_counts.exceeded > 0"
                :label="`${budgetsStore.alerts.alert_counts.exceeded} Exceeded`"
                tone="danger"
              />
              <FinBadge
                v-if="budgetsStore.alerts.alert_counts.warning > 0"
                :label="`${budgetsStore.alerts.alert_counts.warning} Warning`"
                tone="warning"
              />
              <FinBadge
                v-if="budgetsStore.alerts.alert_counts.pace_warning > 0"
                :label="`${budgetsStore.alerts.alert_counts.pace_warning} Burn Pace`"
                tone="gold"
              />
            </div>
          </div>
          <ul class="mt-2 space-y-1 text-xs text-white/80">
            <li
              v-for="al in budgetsStore.alerts.alerts.slice(0, 4)"
              :key="`${al.allocation_id}-${al.alert_level}`"
            >
              • {{ al.message }}
            </li>
          </ul>
        </div>

        <UnallocatedFundsBanner :data="budgetsStore.unallocatedFunds" />

        <FinMetricStrip :items="kpiItems" />

        <FinTabs
          v-model="activeTab"
          :items="tabs"
        />

        <!-- TAB 1: Planned vs Actual Variance Cards -->
        <div
          v-if="activeTab === 'variance'"
          class="space-y-5"
        >
          <div
            v-if="budgetsStore.variance && budgetsStore.variance.allocations.length > 0"
            class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
          >
            <FinCard
              v-for="row in budgetsStore.variance.allocations"
              :key="row.allocation_id"
              class="cursor-pointer transition hover:border-sky-400/40"
              @click="drillDownCategory(row.category_id)"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-2.5">
                  <span
                    class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-base text-white"
                    :style="{ color: row.color_token }"
                  >
                    <i
                      class="zmdi"
                      :class="row.icon_key"
                    />
                  </span>
                  <div>
                    <h3 class="text-sm font-semibold text-white">{{ row.category_name }}</h3>
                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                      <FinBadge
                        :label="row.allocation_group"
                        tone="neutral"
                      />
                      <FinBadge
                        v-if="Number(row.rollover_in_amount) !== 0"
                        :label="`Rollover ${formatDecimalMoney(row.rollover_in_amount, { currencyCode: baseCurrency })}`"
                        tone="transfer"
                      />
                    </div>
                  </div>
                </div>
                <FinBadge
                  :label="`${row.utilization_percent}%`"
                  :tone="statusBadgeTone(row.status)"
                />
              </div>

              <div class="mt-4">
                <FinProgressBar
                  :value-pct="Number(row.utilization_percent)"
                  :show-overflow="true"
                />
              </div>

              <div class="mt-3 grid grid-cols-3 gap-2 text-xs">
                <div>
                  <span class="block text-white/50">Spent</span>
                  <FinMoneyDisplay
                    :amount="row.actual_spent"
                    :currency-code="baseCurrency"
                    color-mode="neutral"
                  />
                </div>
                <div>
                  <span class="block text-white/50">Budget</span>
                  <FinMoneyDisplay
                    :amount="row.effective_budget"
                    :currency-code="baseCurrency"
                    color-mode="neutral"
                  />
                </div>
                <div class="text-right">
                  <span class="block text-white/50">Remaining</span>
                  <FinMoneyDisplay
                    :amount="row.remaining"
                    :currency-code="baseCurrency"
                    :color-mode="Number(row.remaining) < 0 ? 'expense' : 'income'"
                  />
                </div>
              </div>
            </FinCard>
          </div>

          <FinEmptyState
            v-else
            icon="zmdi zmdi-assignment"
            title="No allocations in this period"
            description="Open the Allocation Worksheet tab to plan category budgets, ZBB targets, or percentage splits."
            action-label="Open Allocation Worksheet"
            @action="activeTab = 'worksheet'"
          />

          <!-- Unbudgeted Spending Card -->
          <FinCard
            v-if="budgetsStore.variance && budgetsStore.variance.unbudgeted_spending.length > 0"
            title="Unbudgeted Spending"
            subtitle="Expenses recorded this period in categories without an active budget allocation."
          >
            <div class="divide-y divide-white/10">
              <div
                v-for="item in budgetsStore.variance.unbudgeted_spending"
                :key="item.category_id"
                class="flex items-center justify-between py-2.5 text-sm"
              >
                <div class="flex items-center gap-2.5">
                  <i
                    class="zmdi text-base"
                    :class="item.icon_key"
                    :style="{ color: item.color_token }"
                  />
                  <span class="text-white">{{ item.category_name }}</span>
                </div>
                <div class="flex items-center gap-3">
                  <FinMoneyDisplay
                    :amount="item.actual_spent"
                    :currency-code="baseCurrency"
                    color-mode="expense"
                  />
                  <button
                    type="button"
                    class="fin-btn-secondary px-2.5 py-1 text-xs"
                    @click="addUnbudgetedCategory(item.category_id)"
                  >
                    + Add to Budget
                  </button>
                </div>
              </div>
            </div>
          </FinCard>
        </div>

        <!-- TAB 2: Allocation Worksheet (ZBB / Percentage) -->
        <BudgetAllocationWorksheetTab
          v-else-if="activeTab === 'worksheet' && selectedPeriod"
          :budget="selectedBudget"
          :period="selectedPeriod"
        />

        <!-- TAB 3: Virtual Envelopes Board -->
        <BudgetEnvelopesTab
          v-else-if="activeTab === 'envelopes'"
          :budget="selectedBudget"
        />
      </template>
    </div>

    <BudgetFormModal
      :open="showCreateModal"
      :default-currency="baseCurrency"
      @close="showCreateModal = false"
      @submit="handleCreateBudget"
    />

    <PeriodRolloverWizardModal
      :open="showRolloverModal"
      :period-id="budgetsStore.selectedPeriodId"
      @close="showRolloverModal = false"
    />
  </AppShell>
</template>
