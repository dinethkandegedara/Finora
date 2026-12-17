<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import {
  FinCard,
  FinDatePicker,
  FinDoughnutChart,
  FinEmptyState,
  FinErrorBanner,
  FinMetricStrip,
  FinMoneyDisplay,
  FinProgressBar,
  FinTabs,
  type DoughnutSlice,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { getGlossaryEntry } from '@/content/help/glossary';
import AppShell from '@/layouts/AppShell.vue';
import SharedExpensesTab from '@/modules/expenses/components/SharedExpensesTab.vue';
import SpendingLimitsAndMerchantsTab from '@/modules/expenses/components/SpendingLimitsAndMerchantsTab.vue';
import SubscriptionsTab from '@/modules/expenses/components/SubscriptionsTab.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useCategoriesStore } from '@/stores/categories';
import { useExpensesStore } from '@/stores/expenses';

type ExpenseTab = 'overview' | 'subscriptions' | 'shared' | 'limits';

const router = useRouter();
const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const categoriesStore = useCategoriesStore();
const expensesStore = useExpensesStore();

const activeTab = ref<ExpenseTab>('overview');
const now = new Date();
const dateFrom = ref(new Date(now.getFullYear(), now.getMonth(), 1).toISOString().slice(0, 10));
const dateTo = ref(new Date(now.getFullYear(), now.getMonth() + 1, 0).toISOString().slice(0, 10));

const baseCurrency = computed(
  () =>
    expensesStore.analytics?.summary.base_currency_code ??
    authStore.user?.financial_profile?.base_currency_code ??
    'USD',
);

const tabs = computed(() => [
  { id: 'overview', label: 'Overview' },
  { id: 'subscriptions', label: `Subscriptions (${expensesStore.subscriptionSummary?.active_count ?? 0})` },
  { id: 'shared', label: `Shared & Reimbursements (${expensesStore.receivablesSummary?.open_splits_count ?? 0})` },
  { id: 'limits', label: `Limits & Merchants (${expensesStore.spendingLimits.length})` },
]);

const kpiItems = computed<MetricStripItem[]>(() => {
  const sum = expensesStore.analytics?.summary;
  const sub = expensesStore.subscriptionSummary;
  const cur = baseCurrency.value;
  const splitHelp = getGlossaryEntry('shared_expense_split');
  const flowHelp = getGlossaryEntry('cash_flow');
  return [
    {
      id: 'net-personal-spend',
      label: 'Net Personal Spend',
      value: formatDecimalMoney(sum?.total_net_expense_base ?? '0.0000', { currencyCode: cur }),
      helpTitle: splitHelp.term,
      helpText: splitHelp.shortTooltip,
      helpSlug: splitHelp.helpSlug,
    },
    {
      id: 'daily-burn-rate',
      label: 'Daily Burn Rate',
      value: formatDecimalMoney(sum?.daily_burn_rate_base ?? '0.0000', { currencyCode: cur }),
      helpTitle: flowHelp.term,
      helpText: flowHelp.shortTooltip,
      helpSlug: flowHelp.helpSlug,
    },
    {
      id: 'essential-share',
      label: 'Essential Share',
      value: `${sum?.essential_share_percent ?? '0.00'}%`,
    },
    {
      id: 'sub-monthly-run-rate',
      label: 'Subscriptions / Month',
      value: formatDecimalMoney(sub?.monthly_equivalent_base ?? '0.0000', { currencyCode: cur }),
    },
  ];
});

const natureSlices = computed<DoughnutSlice[]>(() =>
  (expensesStore.analytics?.by_nature ?? [])
    .filter((n) => Number.parseFloat(n.amount_base) > 0)
    .map((n) => ({
      label: n.nature.charAt(0).toUpperCase() + n.nature.slice(1),
      value: n.amount_base,
    })),
);

const essentialPct = computed(() => {
  const raw = Number.parseFloat(expensesStore.analytics?.summary.essential_share_percent ?? '0');
  return Number.isFinite(raw) ? Math.min(100, Math.max(0, Math.round(raw))) : 0;
});

function drillDownCategory(categoryId: number): void {
  void router.push({
    name: 'transactions.index',
    query: {
      category_id: String(categoryId),
      date_from: dateFrom.value,
      date_to: dateTo.value,
    },
  });
}

async function loadOverview(): Promise<void> {
  await Promise.all([
    expensesStore.fetchAnalytics(dateFrom.value, dateTo.value),
    expensesStore.fetchSubscriptions(),
    expensesStore.fetchSharedExpenses(),
    expensesStore.fetchSpendingLimits(),
    expensesStore.fetchMerchants(),
  ]);
}

onMounted(() => {
  void Promise.all([
    accountsStore.fetchAccounts(),
    categoriesStore.fetchAllFlat(),
    loadOverview(),
  ]);
});
</script>

<template>
  <AppShell page-title="Expenses & Subscriptions">
    <div class="space-y-6">
      <FinErrorBanner
        v-if="expensesStore.error"
        :message="expensesStore.error"
        :retryable="true"
        @retry="loadOverview"
      />

      <FinMetricStrip :items="kpiItems" />

      <FinTabs
        :model-value="activeTab"
        :items="tabs"
        aria-label="Expense management sections"
        @update:model-value="activeTab = $event as ExpenseTab"
      />

      <!-- TAB 1: Overview -->
      <section
        v-if="activeTab === 'overview'"
        class="space-y-6"
      >
        <FinCard>
          <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="text-xs text-[var(--fin-text-muted)]">
              Showing <strong>Net Personal Spend</strong> (third-party reimbursable shares are isolated in Shared &amp; Reimbursements).
            </p>
            <div class="flex flex-wrap items-end gap-3">
              <FinDatePicker
                v-model="dateFrom"
                label="From"
                @update:model-value="expensesStore.fetchAnalytics(dateFrom, dateTo)"
              />
              <FinDatePicker
                v-model="dateTo"
                label="To"
                @update:model-value="expensesStore.fetchAnalytics(dateFrom, dateTo)"
              />
            </div>
          </div>
        </FinCard>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
          <FinCard title="Fixed vs Variable vs Discretionary">
            <FinEmptyState
              v-if="natureSlices.length === 0"
              title="No expenses in this period"
              description="Record expenses or subscription payments to see your fixed, variable, and discretionary breakdown."
            />
            <div
              v-else
              class="space-y-5"
            >
              <FinDoughnutChart
                :slices="natureSlices"
                :currency-code="baseCurrency"
                aria-label="Fixed vs Variable vs Discretionary spending breakdown"
              />
              <div class="space-y-1.5 border-t border-[var(--fin-border)] pt-3 text-xs">
                <div class="flex items-center justify-between">
                  <span class="text-[var(--fin-text-secondary)]">Essential vs Non-Essential</span>
                  <span class="font-mono font-semibold text-[var(--fin-text-primary)]">
                    {{ essentialPct }}% Essential
                  </span>
                </div>
                <FinProgressBar :value-pct="essentialPct" />
              </div>
            </div>
          </FinCard>

          <FinCard title="Top Expense Categories">
            <FinEmptyState
              v-if="(expensesStore.analytics?.top_categories ?? []).length === 0"
              title="No categorized spending yet"
              description="Categorized expenses will rank here with click-through to your transactions."
            />
            <div
              v-else
              class="overflow-x-auto"
            >
              <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
                <thead class="text-[var(--fin-text-secondary)]">
                  <tr>
                    <th class="px-2 py-2 font-semibold">
                      Category
                    </th>
                    <th class="px-2 py-2 text-right font-semibold">
                      Net Spend
                    </th>
                    <th class="px-2 py-2 text-right font-semibold">
                      Share
                    </th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--fin-border)]">
                  <tr
                    v-for="cat in expensesStore.analytics?.top_categories ?? []"
                    :key="cat.category_id"
                    class="cursor-pointer transition-colors hover:bg-white/[0.04]"
                    :data-testid="`top-cat-row-${cat.category_id}`"
                    @click="drillDownCategory(cat.category_id)"
                  >
                    <td class="px-2 py-2.5 font-medium text-[var(--fin-text-primary)]">
                      <i
                        :class="['zmdi me-1.5', cat.icon_key]"
                        :style="{ color: cat.color_token }"
                      />
                      {{ cat.name }}
                    </td>
                    <td class="whitespace-nowrap px-2 py-2.5 text-right font-mono">
                      <FinMoneyDisplay
                        :amount="cat.amount_base"
                        :currency-code="baseCurrency"
                        color-mode="expense"
                      />
                    </td>
                    <td class="px-2 py-2.5 text-right font-mono text-[var(--fin-text-secondary)]">
                      {{ cat.share_percent }}%
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </FinCard>
        </div>
      </section>

      <!-- TAB 2: Subscriptions -->
      <SubscriptionsTab v-else-if="activeTab === 'subscriptions'" />

      <!-- TAB 3: Shared Expenses & Reimbursements -->
      <SharedExpensesTab v-else-if="activeTab === 'shared'" />

      <!-- TAB 4: Spending Limits & Merchants -->
      <SpendingLimitsAndMerchantsTab v-else />
    </div>
  </AppShell>
</template>
