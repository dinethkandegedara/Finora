<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinBarChart, { type BarChartSeries } from '@/components/ui/FinBarChart.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinDoughnutChart, { type DoughnutSlice } from '@/components/ui/FinDoughnutChart.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinMetricStrip from '@/components/ui/FinMetricStrip.vue';
import FinSelect from '@/components/ui/FinSelect.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import { useReportsStore } from '@/stores/reports';

const store = useReportsStore();
const selectedPreset = ref('this_month');

const periodOptions = [
  { value: 'this_month', label: 'This Month' },
  { value: 'last_month', label: 'Last Month' },
  { value: 'this_quarter', label: 'This Quarter' },
  { value: 'this_financial_year', label: 'This Financial Year' },
];

const currency = computed(() => store.incomeStatement?.meta.currency_code ?? 'USD');

const kpiItems = computed(() => {
  const nw = store.netWorthStatement?.current;
  const inc = store.incomeStatement?.summary;
  const ratios = store.financialRatios;

  return [
    {
      id: 'net-worth',
      label: 'Total Net Worth',
      value: formatDecimalMoney(nw?.net_worth ?? '0', { currencyCode: currency.value }),
      caption: `Liquid: ${formatDecimalMoney(nw?.liquid_net_worth ?? '0', { currencyCode: currency.value })}`,
    },
    {
      id: 'monthly-income',
      label: 'Period Income',
      value: formatDecimalMoney(inc?.total_income ?? '0', { currencyCode: currency.value }),
      caption: `Savings Rate: ${inc?.savings_rate_pct ?? '0.00'}%`,
    },
    {
      id: 'monthly-expenses',
      label: 'Period Expenses',
      value: formatDecimalMoney(inc?.total_expenses ?? '0', { currencyCode: currency.value }),
      caption: `Surplus: ${formatDecimalMoney(inc?.net_surplus ?? '0', { currencyCode: currency.value })}`,
    },
    {
      id: 'health-score',
      label: 'Financial Health Score',
      value: `${ratios?.health_score ?? 0} / 100`,
      caption: `Band: ${(ratios?.health_band ?? 'stable').toUpperCase()}`,
    },
  ];
});

const trendLabels = computed<string[]>(() =>
  (store.comparativeTrends?.monthly_series ?? []).map((m) => m.month),
);

const trendSeries = computed<BarChartSeries[]>(() => [
  {
    label: 'Income',
    values: (store.comparativeTrends?.monthly_series ?? []).map((m) => m.income),
    color: '#10b981',
  },
  {
    label: 'Expenses',
    values: (store.comparativeTrends?.monthly_series ?? []).map((m) => m.expenses),
    color: '#f43f5e',
  },
]);

const expenseSlices = computed<DoughnutSlice[]>(() =>
  (store.incomeStatement?.expenses_by_category ?? []).slice(0, 6).map((row) => ({
    label: row.category_name,
    value: row.total,
  })),
);

async function loadDashboard(): Promise<void> {
  await store.fetchDashboardBundle(selectedPreset.value);
}

onMounted(() => {
  void loadDashboard();
});
</script>

<template>
  <AppShell>
    <div class="space-y-5">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-[var(--fin-text-primary)]">
            Executive Financial Dashboard
          </h1>
          <p class="text-xs text-[var(--fin-text-secondary)]">
            Live net worth, cash flow, expense breakdown, and financial health ratios.
          </p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
          <div class="w-44">
            <FinSelect
              v-model="selectedPreset"
              label="Period"
              :options="periodOptions"
              @update:model-value="loadDashboard"
            />
          </div>
          <RouterLink
            to="/reports"
            class="inline-flex h-10 items-center rounded-lg border border-sky-400/40 bg-sky-500/20 px-3 text-xs font-medium text-[var(--fin-text-primary)] hover:bg-sky-500/30"
          >
            Reports Center
          </RouterLink>
          <RouterLink
            to="/documents"
            class="inline-flex h-10 items-center rounded-lg border border-[var(--fin-border)] bg-[var(--fin-bg-surface)] px-3 text-xs font-medium text-[var(--fin-text-primary)] hover:bg-[var(--fin-bg-input)]"
          >
            Document Vault
          </RouterLink>
        </div>
      </div>

      <FinErrorBanner
        v-if="store.error"
        :message="store.error"
        @retry="loadDashboard"
      />

      <FinSkeleton
        v-if="store.loading && !store.incomeStatement"
        :lines="6"
      />

      <template v-else>
        <FinMetricStrip :items="kpiItems" />

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
          <div class="lg:col-span-2">
            <FinCard title="12-Month Income vs. Expenses Trend">
              <FinBarChart
                v-if="trendLabels.length > 0"
                :labels="trendLabels"
                :series="trendSeries"
                :currency-code="currency"
                :height-px="250"
              />
              <p
                v-else
                class="py-8 text-center text-xs text-[var(--fin-text-muted)]"
              >
                Post income and expense transactions to populate your 12-month cash-flow chart.
              </p>
            </FinCard>
          </div>

          <FinCard title="Financial Health Ratios">
            <div class="grid grid-cols-2 gap-3 text-xs">
              <div class="rounded-lg border border-[var(--fin-border)] bg-[var(--fin-bg-input)] p-3">
                <div class="text-[var(--fin-text-secondary)]">
                  Savings Rate
                </div>
                <div class="mt-1 font-mono text-lg font-semibold tabular-nums text-[var(--fin-income,#10b981)]">
                  {{ store.financialRatios?.ratios.savings_rate_pct ?? '0.00' }}%
                </div>
              </div>
              <div class="rounded-lg border border-[var(--fin-border)] bg-[var(--fin-bg-input)] p-3">
                <div class="text-[var(--fin-text-secondary)]">
                  Debt-to-Asset
                </div>
                <div class="mt-1 font-mono text-lg font-semibold tabular-nums text-[var(--fin-warning,#f59e0b)]">
                  {{ store.financialRatios?.ratios.debt_to_asset_ratio_pct ?? '0.00' }}%
                </div>
              </div>
              <div class="rounded-lg border border-[var(--fin-border)] bg-[var(--fin-bg-input)] p-3">
                <div class="text-[var(--fin-text-secondary)]">
                  Liquid Runway
                </div>
                <div class="mt-1 font-mono text-lg font-semibold tabular-nums text-[var(--fin-accent,#0ea5e9)]">
                  {{ store.financialRatios?.ratios.liquid_runway_months ?? '0.00' }} mo
                </div>
              </div>
              <div class="rounded-lg border border-[var(--fin-border)] bg-[var(--fin-bg-input)] p-3">
                <div class="text-[var(--fin-text-secondary)]">
                  Fixed Obligations
                </div>
                <div class="mt-1 font-mono text-lg font-semibold tabular-nums text-[var(--fin-text-primary)]">
                  {{ store.financialRatios?.ratios.fixed_obligation_ratio_pct ?? '0.00' }}%
                </div>
              </div>
            </div>
          </FinCard>
        </div>

        <FinCard title="Top Expense Categories">
          <div
            v-if="expenseSlices.length > 0"
            class="grid grid-cols-1 items-center gap-4 lg:grid-cols-2"
          >
            <FinDoughnutChart
              :slices="expenseSlices"
              :currency-code="currency"
              :height-px="220"
            />
            <ul class="space-y-2 text-xs">
              <li
                v-for="row in store.incomeStatement?.expenses_by_category.slice(0, 6)"
                :key="row.category_name"
                class="flex items-center justify-between rounded-lg border border-[var(--fin-border)] bg-[var(--fin-bg-input)] px-3 py-2"
              >
                <span class="font-medium text-[var(--fin-text-primary)]">{{ row.category_name }}</span>
                <div class="flex items-center gap-2">
                  <FinBadge
                    tone="neutral"
                    :label="`${row.share_pct}%`"
                  />
                  <span class="font-mono tabular-nums text-[var(--fin-text-primary)]">
                    {{ formatDecimalMoney(row.total, { currencyCode: currency }) }}
                  </span>
                </div>
              </li>
            </ul>
          </div>
          <p
            v-else
            class="text-xs text-[var(--fin-text-muted)]"
          >
            No posted expenses recorded for this period yet.
          </p>
        </FinCard>
      </template>
    </div>
  </AppShell>
</template>
