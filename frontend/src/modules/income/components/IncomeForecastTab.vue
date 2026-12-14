<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  FinBadge,
  FinBarChart,
  FinCard,
  FinDoughnutChart,
  FinEmptyState,
  FinMoneyDisplay,
  type BadgeTone,
  type BarChartSeries,
  type DoughnutSlice,
} from '@/components/ui';
import { useIncomeStore } from '@/stores/income';

const incomeStore = useIncomeStore();
const horizonMonths = ref<3 | 6 | 12>(6);

const baseCurrency = computed(
  () => incomeStore.analytics?.summary.base_currency_code ?? incomeStore.forecast?.base_currency_code ?? 'USD',
);

const trendLabels = computed(() => (incomeStore.analytics?.monthly_trend ?? []).map((m) => m.month));
const trendSeries = computed<BarChartSeries[]>(() => {
  const rows = incomeStore.analytics?.monthly_trend ?? [];
  return [
    { label: 'Gross', values: rows.map((r) => r.gross_base), color: 'rgba(56, 189, 248, 0.75)' },
    { label: 'Deductions', values: rows.map((r) => r.deductions_base), color: 'rgba(251, 113, 133, 0.75)' },
    { label: 'Net Deposited', values: rows.map((r) => r.net_base), color: 'rgba(52, 211, 153, 0.85)' },
  ];
});

const sourceSlices = computed<DoughnutSlice[]>(() =>
  (incomeStore.analytics?.by_source ?? []).map((s) => ({
    label: s.name,
    value: s.net_base,
  })),
);

const topSourceConcentration = computed(() => {
  const first = incomeStore.analytics?.by_source[0];
  if (!first) {
    return null;
  }
  const pct = Number.parseFloat(first.share_percent);
  return {
    name: first.name,
    sharePercent: first.share_percent,
    isHighRisk: Number.isFinite(pct) && pct >= 70,
  };
});

const forecastLabels = computed(() => (incomeStore.forecast?.monthly_forecast ?? []).map((m) => m.month));
const forecastSeries = computed<BarChartSeries[]>(() => {
  const rows = incomeStore.forecast?.monthly_forecast ?? [];
  return [
    { label: 'Conservative (25th)', values: rows.map((r) => r.conservative_base), color: 'rgba(251, 191, 36, 0.75)' },
    { label: 'Baseline (50th)', values: rows.map((r) => r.baseline_base), color: 'rgba(52, 211, 153, 0.85)' },
    { label: 'Optimistic (75th)', values: rows.map((r) => r.optimistic_base), color: 'rgba(56, 189, 248, 0.75)' },
  ];
});

function stabilityTone(score: string | undefined): BadgeTone {
  if (score === 'high') {
    return 'income';
  }
  if (score === 'moderate') {
    return 'warning';
  }
  return 'danger';
}

function formatDeductionLabel(type: string): string {
  return type.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

async function changeHorizon(months: 3 | 6 | 12): Promise<void> {
  horizonMonths.value = months;
  await incomeStore.fetchForecast(months);
}
</script>

<template>
  <div class="space-y-6">
    <!-- Monthly Gross vs Deductions vs Net -->
    <FinCard title="Monthly Gross vs Deductions vs Net Trend">
      <FinEmptyState
        v-if="trendLabels.length === 0"
        title="No income trend data yet"
        description="Record your first income receipt to visualize monthly gross earnings, withholdings, and net cash deposited."
      />
      <FinBarChart
        v-else
        :labels="trendLabels"
        :series="trendSeries"
        :currency-code="baseCurrency"
        aria-label="Monthly Gross, Deductions, and Net Income chart"
      />
    </FinCard>

    <!-- Source Concentration & Deduction Breakdown -->
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
      <FinCard title="Income Source Concentration">
        <FinEmptyState
          v-if="sourceSlices.length === 0"
          title="No source distribution yet"
          description="Source concentration will appear once income receipts are recorded."
        />
        <div
          v-else
          class="space-y-4"
        >
          <div
            v-if="topSourceConcentration?.isHighRisk"
            class="rounded-lg border border-amber-400/35 bg-amber-500/10 px-3 py-2 text-xs text-amber-200"
          >
            <i class="zmdi zmdi-alert-triangle me-1" />
            <strong>Concentration Risk:</strong> {{ topSourceConcentration.name }} accounts for
            <strong>{{ topSourceConcentration.sharePercent }}%</strong> of your net income.
          </div>

          <FinDoughnutChart
            :slices="sourceSlices"
            :currency-code="baseCurrency"
            aria-label="Income distribution by source"
          />

          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
              <thead class="text-[var(--fin-text-secondary)]">
                <tr>
                  <th class="px-2 py-1.5 font-semibold">
                    Source
                  </th>
                  <th class="px-2 py-1.5 text-right font-semibold">
                    Net
                  </th>
                  <th class="px-2 py-1.5 text-right font-semibold">
                    Share
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--fin-border)]">
                <tr
                  v-for="row in incomeStore.analytics?.by_source ?? []"
                  :key="row.income_source_id"
                >
                  <td class="px-2 py-1.5 font-medium text-[var(--fin-text-primary)]">
                    {{ row.name }}
                  </td>
                  <td class="px-2 py-1.5 text-right font-mono">
                    <FinMoneyDisplay
                      :amount="row.net_base"
                      :currency-code="baseCurrency"
                      color-mode="income"
                    />
                  </td>
                  <td class="px-2 py-1.5 text-right font-mono text-[var(--fin-text-secondary)]">
                    {{ row.share_percent }}%
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </FinCard>

      <FinCard title="Deductions Breakdown">
        <FinEmptyState
          v-if="(incomeStore.analytics?.by_deduction_type ?? []).length === 0"
          title="No itemized deductions recorded"
          description="Use the Gross-to-Net breakdown in Record Income to track taxes, pension/EPF, insurance, and platform commissions."
        />
        <div
          v-else
          class="overflow-x-auto"
        >
          <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
            <thead class="text-[var(--fin-text-secondary)]">
              <tr>
                <th class="px-3 py-2 font-semibold">
                  Deduction Category
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Total Withheld
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Share of Deductions
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--fin-border)]">
              <tr
                v-for="row in incomeStore.analytics?.by_deduction_type ?? []"
                :key="row.deduction_type"
              >
                <td class="px-3 py-2 font-medium text-[var(--fin-text-primary)]">
                  {{ formatDeductionLabel(row.deduction_type) }}
                </td>
                <td class="px-3 py-2 text-right font-mono">
                  <FinMoneyDisplay
                    :amount="row.amount_base"
                    :currency-code="baseCurrency"
                    color-mode="expense"
                  />
                </td>
                <td class="px-3 py-2 text-right font-mono text-[var(--fin-text-secondary)]">
                  {{ row.share_percent }}%
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </FinCard>
    </div>

    <!-- 3-Band Deterministic Income Forecast -->
    <FinCard title="Deterministic 3-Band Income Forecast">
      <template #actions>
        <div class="inline-flex rounded-lg border border-[var(--fin-border)] p-0.5">
          <button
            v-for="m in ([3, 6, 12] as const)"
            :key="m"
            type="button"
            :class="[
              'rounded-md px-2.5 py-1 text-xs font-medium transition-colors',
              horizonMonths === m
                ? 'bg-[var(--fin-accent)] text-white'
                : 'text-[var(--fin-text-secondary)] hover:text-[var(--fin-text-primary)]',
            ]"
            :data-testid="`horizon-${m}m-btn`"
            @click="changeHorizon(m)"
          >
            {{ m }}M
          </button>
        </div>
      </template>

      <div
        v-if="incomeStore.forecast"
        class="space-y-4"
      >
        <div class="flex flex-wrap items-center gap-3 text-xs">
          <span class="text-[var(--fin-text-muted)]">Stability Score:</span>
          <FinBadge
            :label="incomeStore.forecast.stability_score.toUpperCase()"
            :tone="stabilityTone(incomeStore.forecast.stability_score)"
          />
          <span class="text-[var(--fin-text-muted)]">
            Fixed {{ incomeStore.forecast.fixed_vs_variable_ratio.fixed_percent }}% / Variable {{ incomeStore.forecast.fixed_vs_variable_ratio.variable_percent }}%
          </span>
          <span class="font-mono text-[var(--fin-text-muted)]">
            CoV: {{ incomeStore.forecast.coefficient_of_variation }}
          </span>
        </div>

        <div
          v-if="incomeStore.forecast.confidence === 'low_history'"
          class="rounded-lg border border-sky-400/30 bg-sky-500/10 px-3 py-2 text-xs text-sky-200"
        >
          <strong>Low History Confidence:</strong> Fewer than 2 months of historical receipts detected. Projections currently rely on your configured income source estimates and expected incomes.
        </div>

        <FinBarChart
          v-if="forecastLabels.length > 0"
          :labels="forecastLabels"
          :series="forecastSeries"
          :currency-code="baseCurrency"
          aria-label="3-band conservative, baseline, and optimistic income forecast"
        />
      </div>
      <FinEmptyState
        v-else
        title="Forecast unavailable"
        description="Add an active income source to generate a deterministic 3-band income forecast."
      />
    </FinCard>
  </div>
</template>
