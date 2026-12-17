<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinSelect from '@/components/ui/FinSelect.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import { useReportsStore } from '@/stores/reports';

const store = useReportsStore();

const activeTab = ref<'income' | 'cashflow' | 'networth' | 'analytics' | 'exports'>('income');
const preset = ref('this_month');

const presetOptions = [
  { value: 'this_month', label: 'This Month' },
  { value: 'last_month', label: 'Last Month' },
  { value: 'this_quarter', label: 'This Quarter' },
  { value: 'this_calendar_year', label: 'This Calendar Year' },
  { value: 'this_financial_year', label: 'This Financial Year' },
  { value: 'last_12_months', label: 'Last 12 Months' },
];

const currency = computed(() => store.incomeStatement?.meta.currency_code ?? 'USD');

async function reloadReports(): Promise<void> {
  await store.fetchStatementsBundle({ preset: preset.value });
}

onMounted(async () => {
  await Promise.all([reloadReports(), store.fetchPresetsAndExports()]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-[var(--fin-text-primary)]">
            Reports & Financial Statements Center
          </h1>
          <p class="text-xs text-[var(--fin-text-secondary)]">
            Authoritative double-entry statements, comparative analytics, and private CSV/PDF exports.
          </p>
        </div>
        <div class="flex items-end gap-2">
          <FinSelect
            v-model="preset"
            label="Period"
            :options="presetOptions"
            @update:model-value="reloadReports"
          />
          <FinButton
            variant="primary"
            size="sm"
            @click="reloadReports"
          >
            Refresh
          </FinButton>
        </div>
      </div>

      <div class="flex flex-wrap gap-2 border-b border-white/10 pb-2">
        <FinButton
          size="sm"
          :variant="activeTab === 'income' ? 'primary' : 'ghost'"
          @click="activeTab = 'income'"
        >
          Income Statement
        </FinButton>
        <FinButton
          size="sm"
          :variant="activeTab === 'cashflow' ? 'primary' : 'ghost'"
          @click="activeTab = 'cashflow'"
        >
          Cash-Flow Statement
        </FinButton>
        <FinButton
          size="sm"
          :variant="activeTab === 'networth' ? 'primary' : 'ghost'"
          @click="activeTab = 'networth'"
        >
          Net Worth Statement
        </FinButton>
        <FinButton
          size="sm"
          :variant="activeTab === 'analytics' ? 'primary' : 'ghost'"
          @click="activeTab = 'analytics'"
        >
          Trends & Ratios
        </FinButton>
        <FinButton
          size="sm"
          :variant="activeTab === 'exports' ? 'primary' : 'ghost'"
          @click="activeTab = 'exports'"
        >
          Presets & Exports
        </FinButton>
      </div>

      <FinErrorBanner
        v-if="store.error"
        :message="store.error"
        @retry="reloadReports"
      />

      <FinSkeleton
        v-if="store.loading && !store.incomeStatement"
        :lines="6"
      />

      <template v-else>
        <!-- Income Statement -->
        <FinCard
          v-if="activeTab === 'income' && store.incomeStatement"
          title="Personal Income Statement"
        >
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
            <div class="rounded-lg bg-white/5 p-3">
              <div class="text-xs text-white/50">
                Total Income
              </div>
              <div class="mt-1 text-base font-semibold text-emerald-300">
                {{ formatDecimalMoney(store.incomeStatement.summary.total_income, { currencyCode: currency }) }}
              </div>
            </div>
            <div class="rounded-lg bg-white/5 p-3">
              <div class="text-xs text-white/50">
                Total Expenses
              </div>
              <div class="mt-1 text-base font-semibold text-rose-300">
                {{ formatDecimalMoney(store.incomeStatement.summary.total_expenses, { currencyCode: currency }) }}
              </div>
            </div>
            <div class="rounded-lg bg-white/5 p-3">
              <div class="text-xs text-white/50">
                Net Surplus
              </div>
              <div class="mt-1 text-base font-semibold text-sky-300">
                {{ formatDecimalMoney(store.incomeStatement.summary.net_surplus, { currencyCode: currency }) }}
              </div>
            </div>
            <div class="rounded-lg bg-white/5 p-3">
              <div class="text-xs text-white/50">
                Savings Rate
              </div>
              <div class="mt-1 text-base font-semibold text-white">
                {{ store.incomeStatement.summary.savings_rate_pct }}%
              </div>
            </div>
          </div>
        </FinCard>

        <!-- Cash-Flow Statement -->
        <FinCard
          v-if="activeTab === 'cashflow' && store.cashFlowStatement"
          title="Direct Cash-Flow Statement"
        >
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 text-xs">
            <div class="rounded-lg bg-white/5 p-3">
              <div class="font-medium text-white">
                Operating Activities
              </div>
              <div class="mt-1 text-white/60">
                Net: {{ formatDecimalMoney(store.cashFlowStatement.operating.net, { currencyCode: currency }) }}
              </div>
            </div>
            <div class="rounded-lg bg-white/5 p-3">
              <div class="font-medium text-white">
                Investing Activities
              </div>
              <div class="mt-1 text-white/60">
                Net: {{ formatDecimalMoney(store.cashFlowStatement.investing.net, { currencyCode: currency }) }}
              </div>
            </div>
            <div class="rounded-lg bg-white/5 p-3">
              <div class="font-medium text-white">
                Financing Activities
              </div>
              <div class="mt-1 text-white/60">
                Net: {{ formatDecimalMoney(store.cashFlowStatement.financing.net, { currencyCode: currency }) }}
              </div>
            </div>
          </div>
        </FinCard>

        <!-- Net Worth Statement -->
        <FinCard
          v-if="activeTab === 'networth' && store.netWorthStatement"
          title="Net Worth Statement"
        >
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 text-xs">
            <div class="rounded-lg bg-white/5 p-3">
              <div class="text-white/50">
                Total Assets
              </div>
              <div class="mt-1 text-base font-semibold text-emerald-300">
                {{ formatDecimalMoney(store.netWorthStatement.current.total_assets ?? '0', { currencyCode: currency }) }}
              </div>
            </div>
            <div class="rounded-lg bg-white/5 p-3">
              <div class="text-white/50">
                Total Liabilities
              </div>
              <div class="mt-1 text-base font-semibold text-rose-300">
                {{ formatDecimalMoney(store.netWorthStatement.current.total_liabilities ?? '0', { currencyCode: currency }) }}
              </div>
            </div>
            <div class="rounded-lg bg-white/5 p-3">
              <div class="text-white/50">
                Net Worth
              </div>
              <div class="mt-1 text-base font-semibold text-sky-300">
                {{ formatDecimalMoney(store.netWorthStatement.current.net_worth ?? '0', { currencyCode: currency }) }}
              </div>
            </div>
          </div>
        </FinCard>

        <!-- Trends & Ratios -->
        <FinCard
          v-if="activeTab === 'analytics' && store.comparativeTrends"
          title="12-Month Comparative Trends & Health Ratios"
        >
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-white/80">
              <thead class="border-b border-white/10 text-[11px] uppercase text-white/50">
                <tr>
                  <th class="px-3 py-2">
                    Month
                  </th>
                  <th class="px-3 py-2">
                    Income
                  </th>
                  <th class="px-3 py-2">
                    Expenses
                  </th>
                  <th class="px-3 py-2">
                    Net
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-white/5">
                <tr
                  v-for="row in store.comparativeTrends.monthly_series"
                  :key="row.month"
                >
                  <td class="px-3 py-1.5 font-mono">
                    {{ row.month }}
                  </td>
                  <td class="px-3 py-1.5 text-emerald-300">
                    {{ formatDecimalMoney(row.income, { currencyCode: currency }) }}
                  </td>
                  <td class="px-3 py-1.5 text-rose-300">
                    {{ formatDecimalMoney(row.expenses, { currencyCode: currency }) }}
                  </td>
                  <td class="px-3 py-1.5 text-sky-300">
                    {{ formatDecimalMoney(row.net, { currencyCode: currency }) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </FinCard>

        <!-- Presets & Exports -->
        <FinCard
          v-if="activeTab === 'exports'"
          title="Export Statements (CSV / PDF)"
        >
          <div class="flex flex-wrap gap-2">
            <FinButton
              size="sm"
              variant="primary"
              @click="store.generateExport('income_statement', 'csv', { preset })"
            >
              Export Income Statement (CSV)
            </FinButton>
            <FinButton
              size="sm"
              variant="primary"
              @click="store.generateExport('income_statement', 'pdf', { preset })"
            >
              Export Income Statement (PDF)
            </FinButton>
            <FinButton
              size="sm"
              variant="ghost"
              @click="store.generateExport('net_worth', 'pdf', { preset })"
            >
              Export Net Worth (PDF)
            </FinButton>
          </div>

          <div
            v-if="store.exportsList.length > 0"
            class="mt-4 space-y-2"
          >
            <div
              v-for="exp in store.exportsList"
              :key="exp.id"
              class="flex items-center justify-between rounded-lg border border-white/10 bg-white/5 px-3 py-2 text-xs"
            >
              <span>{{ exp.report_type }} ({{ exp.format.toUpperCase() }}) — {{ exp.status }}</span>
              <FinButton
                size="sm"
                variant="ghost"
                @click="store.downloadExport(exp)"
              >
                Download
              </FinButton>
            </div>
          </div>
        </FinCard>
      </template>
    </div>
  </AppShell>
</template>
