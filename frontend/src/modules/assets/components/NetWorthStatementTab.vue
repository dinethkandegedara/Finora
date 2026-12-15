<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinEmptyState,
  FinErrorBanner,
  FinMoneyDisplay,
} from '@/components/ui';
import { useAssetsStore } from '@/stores/assets';

const props = defineProps<{
  defaultCurrency: string;
}>();

const assetsStore = useAssetsStore();
const capturing = ref(false);
const captureError = ref<string | null>(null);

const statement = computed(() => assetsStore.netWorthCurrent);
const currency = computed(() => statement.value?.base_currency_code ?? props.defaultCurrency);

const assetBreakdownRows = computed(() => {
  const s = statement.value;
  if (!s) {
    return [];
  }
  return [
    {
      id: 'liquid',
      label: 'Liquid Financial Accounts',
      subtitle: 'Cash, Bank, Savings, Wallets (positive balances)',
      amount: s.liquid_accounts_base,
    },
    {
      id: 'investments',
      label: 'Investment Portfolio',
      subtitle: 'Stocks, Bonds, Mutual Funds, Crypto (deduplicated)',
      amount: s.investments_base,
    },
    {
      id: 'physical',
      label: 'Physical & Other Assets',
      subtitle: 'Property, Vehicles, Gold, Equipment (ownership-weighted)',
      amount: s.physical_assets_base,
    },
    {
      id: 'receivables',
      label: 'Money Lent (Receivables)',
      subtitle: 'Active personal loans lent to others',
      amount: s.receivables_base,
    },
  ];
});

async function handleCaptureSnapshot(): Promise<void> {
  capturing.value = true;
  captureError.value = null;
  try {
    await assetsStore.captureNetWorthSnapshot();
  } catch (err: unknown) {
    captureError.value = err instanceof Error ? err.message : 'Unable to capture snapshot.';
  } finally {
    capturing.value = false;
  }
}
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h2 class="text-lg font-semibold text-white">Executive Net Worth Statement</h2>
        <p class="text-xs text-white/60">
          Deduplicated balance sheet as of {{ statement?.as_of_date ?? 'today' }} ({{ currency }}).
          Pledged collateral is excluded from Liquid Net Worth.
        </p>
      </div>
      <FinButton
        variant="primary"
        :loading="capturing"
        @click="handleCaptureSnapshot"
      >
        <i class="zmdi zmdi-camera mr-1" /> Capture Today's Snapshot
      </FinButton>
    </div>

    <FinErrorBanner
      v-if="captureError"
      :message="captureError"
    />

    <div
      v-if="statement"
      class="grid grid-cols-1 gap-6 lg:grid-cols-2"
    >
      <!-- Assets & Liabilities Breakdown -->
      <FinCard title="Balance Sheet Breakdown">
        <div class="space-y-3">
          <div
            v-for="row in assetBreakdownRows"
            :key="row.id"
            class="flex items-center justify-between border-b border-white/10 pb-2.5"
          >
            <div>
              <p class="text-sm font-medium text-white">{{ row.label }}</p>
              <p class="text-xs text-white/50">{{ row.subtitle }}</p>
            </div>
            <FinMoneyDisplay
              :amount="row.amount"
              :currency-code="currency"
              color-mode="income"
            />
          </div>

          <div class="flex items-center justify-between border-b border-white/15 pb-2.5 pt-1">
            <span class="text-sm font-semibold text-white">Total Assets</span>
            <FinMoneyDisplay
              :amount="statement.total_assets_base"
              :currency-code="currency"
              color-mode="income"
            />
          </div>

          <div class="flex items-center justify-between border-b border-white/15 pb-2.5">
            <div>
              <p class="text-sm font-semibold text-white">Total Liabilities</p>
              <p class="text-xs text-white/50">Loans, Credit Cards, Gold Pawns &amp; Overdrafts</p>
            </div>
            <FinMoneyDisplay
              :amount="statement.total_liabilities_base"
              :currency-code="currency"
              color-mode="expense"
            />
          </div>

          <div class="flex items-center justify-between pt-2">
            <span class="text-base font-bold text-white">Total Net Worth</span>
            <FinMoneyDisplay
              :amount="statement.net_worth_base"
              :currency-code="currency"
              :color-mode="Number(statement.net_worth_base) >= 0 ? 'income' : 'expense'"
            />
          </div>
        </div>
      </FinCard>

      <!-- Liquidity & Leverage Summary -->
      <FinCard title="Liquidity &amp; Solvency">
        <div class="space-y-4">
          <div class="rounded-lg border border-sky-400/20 bg-sky-500/10 p-4">
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium uppercase tracking-wider text-sky-200">
                Liquid Net Worth
              </span>
              <FinBadge
                label="Free &amp; Liquid Only"
                tone="transfer"
              />
            </div>
            <div class="mt-2 text-2xl font-bold text-white">
              <FinMoneyDisplay
                :amount="statement.liquid_net_worth_base"
                :currency-code="currency"
                :color-mode="Number(statement.liquid_net_worth_base) >= 0 ? 'income' : 'expense'"
              />
            </div>
            <p class="mt-1 text-xs text-white/60">
              Liquid accounts + liquid unpledged investments &amp; assets minus total liabilities.
            </p>
          </div>

          <div class="rounded-lg border border-white/10 bg-white/5 p-4">
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium uppercase tracking-wider text-white/70">
                Debt-to-Asset Ratio
              </span>
              <FinBadge
                :label="`${statement.debt_to_asset_ratio_percent}%`"
                :tone="Number(statement.debt_to_asset_ratio_percent) > 50 ? 'warning' : 'income'"
              />
            </div>
            <p class="mt-2 text-xs text-white/60">
              Measures the proportion of your total assets financed by debt. Lower is healthier.
            </p>
          </div>
        </div>
      </FinCard>
    </div>

    <!-- Historical Net Worth Snapshots -->
    <FinCard title="Historical Net Worth Trend">
      <div
        v-if="assetsStore.netWorthHistory.length > 0"
        class="overflow-x-auto"
      >
        <table class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-white/10 text-white/55">
              <th class="pb-2">Snapshot Date</th>
              <th class="pb-2 text-right">Total Assets</th>
              <th class="pb-2 text-right">Total Liabilities</th>
              <th class="pb-2 text-right">Net Worth</th>
              <th class="pb-2 text-right">Liquid Net Worth</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="point in assetsStore.netWorthHistory"
              :key="point.snapshot_date"
              class="border-b border-white/5 text-white/85"
            >
              <td class="py-2.5 font-medium">{{ point.snapshot_date }}</td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="point.total_assets_base"
                  :currency-code="point.base_currency_code"
                  color-mode="income"
                />
              </td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="point.total_liabilities_base"
                  :currency-code="point.base_currency_code"
                  color-mode="expense"
                />
              </td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="point.net_worth_base"
                  :currency-code="point.base_currency_code"
                  :color-mode="Number(point.net_worth_base) >= 0 ? 'income' : 'expense'"
                />
              </td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="point.liquid_net_worth_base"
                  :currency-code="point.base_currency_code"
                  :color-mode="Number(point.liquid_net_worth_base) >= 0 ? 'income' : 'expense'"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <FinEmptyState
        v-else
        icon="zmdi zmdi-chart"
        title="No Net Worth snapshots yet"
        description="Capture your first Net Worth snapshot to start tracking your wealth trajectory over time."
        action-label="Capture Today's Snapshot"
        @action="handleCaptureSnapshot"
      />
    </FinCard>
  </div>
</template>
