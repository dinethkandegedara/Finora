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
  FinTabs,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import CreateAssetModal from '@/modules/assets/components/CreateAssetModal.vue';
import InvestmentsTab from '@/modules/assets/components/InvestmentsTab.vue';
import NetWorthStatementTab from '@/modules/assets/components/NetWorthStatementTab.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAssetsStore } from '@/stores/assets';
import { useAuthStore } from '@/stores/auth';

type AssetTab = 'assets' | 'investments' | 'net_worth';

const router = useRouter();
const accountsStore = useAccountsStore();
const assetsStore = useAssetsStore();
const authStore = useAuthStore();

const activeTab = ref<AssetTab>('assets');
const showCreateModal = ref(false);

const baseCurrency = computed(
  () =>
    assetsStore.netWorthCurrent?.base_currency_code ??
    authStore.user?.financial_profile?.base_currency_code ??
    'USD',
);

const physicalAssets = computed(() =>
  assetsStore.assets.filter(
    (a) => !['stock', 'bond', 'mutual_fund', 'cryptocurrency'].includes(a.asset_type),
  ),
);

const tabs = computed(() => [
  { id: 'assets', label: `Physical & Other Assets (${physicalAssets.value.length})` },
  { id: 'investments', label: `Investments (${assetsStore.holdings.length})` },
  { id: 'net_worth', label: 'Net Worth Statement' },
]);

const kpiItems = computed<MetricStripItem[]>(() => {
  const nw = assetsStore.netWorthCurrent;
  const cur = baseCurrency.value;
  return [
    {
      id: 'net-worth',
      label: 'Total Net Worth',
      value: formatDecimalMoney(nw?.net_worth_base ?? '0', { currencyCode: cur }),
      caption: 'Assets − Liabilities (deduplicated)',
      tone: nw && Number(nw.net_worth_base) < 0 ? 'expense' : 'income',
    },
    {
      id: 'liquid-net-worth',
      label: 'Liquid Net Worth',
      value: formatDecimalMoney(nw?.liquid_net_worth_base ?? '0', { currencyCode: cur }),
      caption: 'Excludes illiquid & pledged assets',
      tone: 'transfer',
    },
    {
      id: 'total-assets',
      label: 'Total Assets',
      value: formatDecimalMoney(nw?.total_assets_base ?? '0', { currencyCode: cur }),
      caption: `Investments: ${formatDecimalMoney(nw?.investments_base ?? '0', { currencyCode: cur })}`,
      tone: 'neutral',
    },
    {
      id: 'debt-to-asset',
      label: 'Debt-to-Asset Ratio',
      value: `${nw?.debt_to_asset_ratio_percent ?? '0.00'}%`,
      caption: `Liabilities: ${formatDecimalMoney(nw?.total_liabilities_base ?? '0', { currencyCode: cur })}`,
      tone: Number(nw?.debt_to_asset_ratio_percent ?? '0') > 50 ? 'warning' : 'income',
    },
  ];
});

function openDetail(id: number): void {
  void router.push({ name: 'assets.detail', params: { id: String(id) } });
}

onMounted(async () => {
  await Promise.all([
    assetsStore.fetchAssets(),
    assetsStore.fetchHoldings(),
    assetsStore.fetchNetWorth(),
    accountsStore.fetchAccounts(),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-semibold text-white">Assets, Investments &amp; Net Worth</h1>
          <p class="text-sm text-white/60">
            Track property, vehicles, gold, stocks, crypto, and deduplicated Net Worth.
          </p>
        </div>

        <FinButton
          variant="primary"
          @click="showCreateModal = true"
        >
          <i class="zmdi zmdi-plus mr-1" /> Add Asset
        </FinButton>
      </div>

      <FinErrorBanner
        v-if="assetsStore.error"
        :message="assetsStore.error"
      />

      <FinMetricStrip :items="kpiItems" />

      <FinTabs
        v-model="activeTab"
        :items="tabs"
      />

      <!-- TAB 1: Physical & Other Assets -->
      <div
        v-if="activeTab === 'assets'"
        class="space-y-4"
      >
        <div
          v-if="physicalAssets.length > 0"
          class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
        >
          <FinCard
            v-for="asset in physicalAssets"
            :key="asset.id"
            class="cursor-pointer transition hover:border-sky-400/40"
            @click="openDetail(asset.id)"
          >
            <div class="flex items-start justify-between gap-2">
              <div>
                <h3 class="text-sm font-semibold text-white">{{ asset.name }}</h3>
                <p class="mt-0.5 text-xs capitalize text-white/55">
                  {{ asset.asset_type.replace('_', ' ') }}
                  <span v-if="Number(asset.ownership_percentage) < 100">
                    &middot; {{ Number(asset.ownership_percentage) }}% owned
                  </span>
                </p>
              </div>
              <div class="flex gap-1">
                <FinBadge
                  v-if="asset.pledge_status === 'pledged'"
                  label="Pledged"
                  tone="gold"
                />
                <FinBadge
                  :label="asset.status"
                  :tone="asset.status === 'active' ? 'income' : 'neutral'"
                />
              </div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
              <div>
                <span class="block text-white/50">Owned Valuation</span>
                <FinMoneyDisplay
                  :amount="asset.owned_valuation"
                  :currency-code="asset.currency_code"
                  color-mode="income"
                />
              </div>
              <div class="text-right">
                <span class="block text-white/50">Acquisition Cost</span>
                <FinMoneyDisplay
                  :amount="asset.acquisition_cost"
                  :currency-code="asset.currency_code"
                  color-mode="neutral"
                />
              </div>
            </div>
          </FinCard>
        </div>

        <FinEmptyState
          v-else-if="!assetsStore.loading"
          icon="zmdi zmdi-layers"
          title="No physical assets recorded yet"
          description="Add property, vehicles, gold jewellery, or equipment to build your complete Net Worth statement."
          action-label="Add Asset"
          @action="showCreateModal = true"
        />
      </div>

      <!-- TAB 2: Investments -->
      <InvestmentsTab
        v-else-if="activeTab === 'investments'"
        :default-currency="baseCurrency"
      />

      <!-- TAB 3: Executive Net Worth Statement -->
      <NetWorthStatementTab
        v-else-if="activeTab === 'net_worth'"
        :default-currency="baseCurrency"
      />
    </div>

    <CreateAssetModal
      :open="showCreateModal"
      :default-currency="baseCurrency"
      @close="showCreateModal = false"
    />
  </AppShell>
</template>
