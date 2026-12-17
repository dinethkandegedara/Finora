<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinMetricStrip from '@/components/ui/FinMetricStrip.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import { useReportsStore } from '@/stores/reports';

const store = useReportsStore();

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

onMounted(() => {
  void store.fetchDashboardBundle('this_month');
});
</script>

<template>
  <AppShell>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-white">
            Executive Financial Dashboard
          </h1>
          <p class="text-xs text-white/60">
            Live net worth, cash flow, expense breakdown, and financial health ratios.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <RouterLink
            to="/reports"
            class="rounded-lg border border-sky-400/40 bg-sky-500/20 px-3 py-1.5 text-xs font-medium text-sky-200 hover:bg-sky-500/30"
          >
            Open Reports Center
          </RouterLink>
          <RouterLink
            to="/documents"
            class="rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-medium text-white hover:bg-white/15"
          >
            Document Vault
          </RouterLink>
        </div>
      </div>

      <FinErrorBanner
        v-if="store.error"
        :message="store.error"
        @retry="store.fetchDashboardBundle('this_month')"
      />

      <FinSkeleton
        v-if="store.loading && !store.incomeStatement"
        :lines="6"
      />

      <template v-else>
        <FinMetricStrip :items="kpiItems" />

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
          <FinCard title="Top Expense Categories (This Month)">
            <p
              v-if="!store.incomeStatement?.expenses_by_category.length"
              class="text-xs text-white/50"
            >
              No posted expenses recorded for this period yet.
            </p>
            <ul
              v-else
              class="space-y-2 text-xs"
            >
              <li
                v-for="row in store.incomeStatement.expenses_by_category.slice(0, 6)"
                :key="row.category_name"
                class="flex items-center justify-between rounded-lg bg-white/5 px-3 py-2"
              >
                <span class="font-medium text-white">{{ row.category_name }}</span>
                <div class="flex items-center gap-2">
                  <FinBadge
                    tone="neutral"
                    :label="`${row.share_pct}%`"
                  />
                  <span class="font-mono text-white/90">
                    {{ formatDecimalMoney(row.total, { currencyCode: currency }) }}
                  </span>
                </div>
              </li>
            </ul>
          </FinCard>

          <FinCard title="Financial Health Ratios">
            <div class="grid grid-cols-2 gap-3 text-xs">
              <div class="rounded-lg border border-white/10 bg-white/5 p-3">
                <div class="text-white/50">
                  Savings Rate
                </div>
                <div class="mt-1 text-lg font-semibold text-emerald-300">
                  {{ store.financialRatios?.ratios.savings_rate_pct ?? '0.00' }}%
                </div>
              </div>
              <div class="rounded-lg border border-white/10 bg-white/5 p-3">
                <div class="text-white/50">
                  Debt-to-Asset Ratio
                </div>
                <div class="mt-1 text-lg font-semibold text-amber-300">
                  {{ store.financialRatios?.ratios.debt_to_asset_ratio_pct ?? '0.00' }}%
                </div>
              </div>
              <div class="rounded-lg border border-white/10 bg-white/5 p-3">
                <div class="text-white/50">
                  Liquid Runway
                </div>
                <div class="mt-1 text-lg font-semibold text-sky-300">
                  {{ store.financialRatios?.ratios.liquid_runway_months ?? '0.00' }} mo
                </div>
              </div>
              <div class="rounded-lg border border-white/10 bg-white/5 p-3">
                <div class="text-white/50">
                  Fixed Obligations
                </div>
                <div class="mt-1 text-lg font-semibold text-white">
                  {{ store.financialRatios?.ratios.fixed_obligation_ratio_pct ?? '0.00' }}%
                </div>
              </div>
            </div>
          </FinCard>
        </div>
      </template>
    </div>
  </AppShell>
</template>
