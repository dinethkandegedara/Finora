<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinErrorBanner,
  FinMetricStrip,
  FinMoneyDisplay,
  FinMoneyInput,
  FinTabs,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import AffordabilityTab from '@/modules/planning/components/AffordabilityTab.vue';
import DebtPayoffPlannerTab from '@/modules/planning/components/DebtPayoffPlannerTab.vue';
import ScenarioStudioTab from '@/modules/planning/components/ScenarioStudioTab.vue';
import { useAuthStore } from '@/stores/auth';
import { usePlanningStore } from '@/stores/planning';

type PlanningTab = 'runway' | 'debt_payoff' | 'affordability' | 'scenarios';

const authStore = useAuthStore();
const planningStore = usePlanningStore();

const activeTab = ref<PlanningTab>('runway');
const granularity = ref<'daily' | 'weekly' | 'monthly'>('monthly');
const horizonDays = ref(90);
const safetyFloorInput = ref('');
const savingSafety = ref(false);

const baseCurrency = computed(
  () =>
    planningStore.cashFlow?.base_currency_code ??
    authStore.user?.financial_profile?.base_currency_code ??
    'USD',
);

const tabs = [
  { id: 'runway', label: 'Cash Flow Runway' },
  { id: 'debt_payoff', label: 'Debt Payoff Planner' },
  { id: 'affordability', label: 'Can I Afford This?' },
  { id: 'scenarios', label: 'What-If Scenario Studio' },
];

const kpiItems = computed<MetricStripItem[]>(() => {
  const cf = planningStore.cashFlow;
  const sm = planningStore.safetyMargin;
  const cur = baseCurrency.value;
  return [
    {
      id: 'cf-start',
      label: 'Starting Liquid Cash',
      value: formatDecimalMoney(cf?.starting_liquid_balance_base ?? '0', { currencyCode: cur }),
      caption: 'Current liquid accounts',
      tone: 'transfer',
    },
    {
      id: 'cf-end',
      label: `${horizonDays.value}-Day Ending Balance`,
      value: formatDecimalMoney(cf?.ending_projected_balance_base ?? '0', { currencyCode: cur }),
      caption: cf ? `As of ${cf.date_to}` : '',
      tone: cf && Number(cf.ending_projected_balance_base) < 0 ? 'expense' : 'income',
    },
    {
      id: 'cf-lowest',
      label: 'Lowest Projected Balance',
      value: formatDecimalMoney(cf?.lowest_projected_balance_base ?? '0', { currencyCode: cur }),
      caption: cf ? `On ${cf.lowest_balance_date}` : '',
      tone: sm?.is_breached ? 'expense' : 'income',
    },
    {
      id: 'cf-safety',
      label: 'Safety Margin Status',
      value: sm?.safety_status?.toUpperCase() ?? 'SAFE',
      caption: `Floor: ${formatDecimalMoney(sm?.min_liquid_balance_base ?? '0', { currencyCode: cur })}`,
      tone: sm?.safety_status === 'breached' ? 'expense' : sm?.safety_status === 'warning' ? 'warning' : 'income',
    },
  ];
});

async function reloadCashFlow(): Promise<void> {
  await planningStore.fetchCashFlow(granularity.value, horizonDays.value);
}

async function saveSafetyFloor(): Promise<void> {
  savingSafety.value = true;
  try {
    await planningStore.updateSafetyRules({ min_liquid_balance_base: safetyFloorInput.value || '0' });
  } finally {
    savingSafety.value = false;
  }
}

onMounted(async () => {
  await Promise.all([
    reloadCashFlow(),
    planningStore.fetchSafetyRules(),
    planningStore.fetchScenarios(),
  ]);
  safetyFloorInput.value = planningStore.safetyMargin?.min_liquid_balance_base ?? '0';
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div>
        <h1 class="text-2xl font-semibold text-white">Cash Flow Forecasting &amp; What-If Planning</h1>
        <p class="text-sm text-white/60">
          Project your liquid runway, compare debt payoff strategies, test purchase affordability, and run read-only scenarios.
        </p>
      </div>

      <FinErrorBanner
        v-if="planningStore.error"
        :message="planningStore.error"
      />

      <FinMetricStrip :items="kpiItems" />

      <FinTabs
        v-model="activeTab"
        :items="tabs"
      />

      <!-- TAB 1: Cash Flow Runway -->
      <div
        v-if="activeTab === 'runway'"
        class="space-y-5"
      >
        <div
          v-if="planningStore.safetyMargin?.is_breached"
          class="rounded-lg border border-rose-500/40 bg-rose-500/15 px-4 py-3 text-xs text-rose-200"
        >
          <i class="zmdi zmdi-alert-triangle mr-1.5" />
          <strong>Liquidity Safety Floor Breached:</strong> Projected balance drops below your minimum floor on
          <strong>{{ planningStore.safetyMargin.first_breach_date }}</strong> by
          {{ planningStore.safetyMargin.breach_amount_base }} {{ baseCurrency }}.
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex gap-2">
            <FinButton
              v-for="g in (['daily', 'weekly', 'monthly'] as const)"
              :key="g"
              :variant="granularity === g ? 'primary' : 'secondary'"
              size="sm"
              @click="granularity = g; reloadCashFlow()"
            >
              {{ g.charAt(0).toUpperCase() + g.slice(1) }}
            </FinButton>
          </div>
          <div class="flex gap-2">
            <FinButton
              v-for="h in [30, 90, 180]"
              :key="h"
              :variant="horizonDays === h ? 'primary' : 'ghost'"
              size="sm"
              @click="horizonDays = h; reloadCashFlow()"
            >
              {{ h }} Days
            </FinButton>
          </div>
        </div>

        <FinCard title="Minimum Liquidity Safety Floor">
          <form
            class="flex flex-wrap items-end gap-3"
            @submit.prevent="saveSafetyFloor"
          >
            <div class="w-64">
              <FinMoneyInput
                v-model="safetyFloorInput"
                label="Minimum Liquid Balance Floor"
                :currency-code="baseCurrency"
              />
            </div>
            <FinButton
              type="submit"
              variant="secondary"
              size="sm"
              :loading="savingSafety"
            >
              Update Safety Floor
            </FinButton>
          </form>
        </FinCard>

        <FinCard title="Projected Cash-Flow Periods">
          <div
            v-if="(planningStore.cashFlow?.periods ?? []).length > 0"
            class="overflow-x-auto"
          >
            <table class="w-full text-left text-xs">
              <thead>
                <tr class="border-b border-white/10 text-white/55">
                  <th class="pb-2">Period</th>
                  <th class="pb-2 text-right">Opening</th>
                  <th class="pb-2 text-right">Inflows</th>
                  <th class="pb-2 text-right">Outflows</th>
                  <th class="pb-2 text-right">Closing</th>
                  <th class="pb-2 text-right">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="p in planningStore.cashFlow?.periods ?? []"
                  :key="p.period_label"
                  class="border-b border-white/5 text-white/85"
                >
                  <td class="py-2 font-medium">{{ p.period_label }}</td>
                  <td class="py-2 text-right">
                    <FinMoneyDisplay
                      :amount="p.opening_base"
                      :currency-code="baseCurrency"
                      color-mode="neutral"
                    />
                  </td>
                  <td class="py-2 text-right">
                    <FinMoneyDisplay
                      :amount="p.inflows_base"
                      :currency-code="baseCurrency"
                      color-mode="income"
                    />
                  </td>
                  <td class="py-2 text-right">
                    <FinMoneyDisplay
                      :amount="p.outflows_base"
                      :currency-code="baseCurrency"
                      color-mode="expense"
                    />
                  </td>
                  <td class="py-2 text-right font-semibold">
                    <FinMoneyDisplay
                      :amount="p.closing_base"
                      :currency-code="baseCurrency"
                      :color-mode="p.is_negative ? 'expense' : 'income'"
                    />
                  </td>
                  <td class="py-2 text-right">
                    <FinBadge
                      :label="p.is_negative ? 'Shortfall' : 'Healthy'"
                      :tone="p.is_negative ? 'expense' : 'income'"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </FinCard>
      </div>

      <!-- TAB 2: Debt Payoff Planner -->
      <DebtPayoffPlannerTab
        v-else-if="activeTab === 'debt_payoff'"
        :default-currency="baseCurrency"
      />

      <!-- TAB 3: Purchase Affordability -->
      <AffordabilityTab
        v-else-if="activeTab === 'affordability'"
        :default-currency="baseCurrency"
      />

      <!-- TAB 4: What-If Scenario Studio -->
      <ScenarioStudioTab
        v-else-if="activeTab === 'scenarios'"
        :default-currency="baseCurrency"
      />
    </div>
  </AppShell>
</template>
