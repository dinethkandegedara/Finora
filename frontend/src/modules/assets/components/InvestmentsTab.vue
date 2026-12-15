<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinCurrencySelect,
  FinDatePicker,
  FinEmptyState,
  FinErrorBanner,
  FinInput,
  FinMetricStrip,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  FinSelect,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { useAccountsStore } from '@/stores/accounts';
import { useAssetsStore } from '@/stores/assets';
import type { CostBasisMethod, InvestmentHoldingItem } from '@/types/assets';

const props = defineProps<{
  defaultCurrency: string;
}>();

const accountsStore = useAccountsStore();
const assetsStore = useAssetsStore();

const expandedHoldingIds = ref<Set<number>>(new Set());
const showBuyModal = ref(false);
const showSellModal = ref(false);
const showPriceModal = ref(false);
const selectedHolding = ref<InvestmentHoldingItem | null>(null);
const submitting = ref(false);
const modalError = ref<string | null>(null);

const today = new Date().toISOString().slice(0, 10);

const buyForm = reactive({
  name: '',
  ticker_symbol: '',
  asset_type: 'stock' as 'stock' | 'bond' | 'mutual_fund' | 'cryptocurrency',
  currency_code: props.defaultCurrency,
  quantity: '',
  unit_price: '',
  fees_amount: '0',
  trade_date: today,
  cost_basis_method: 'fifo' as CostBasisMethod,
  funding_account_id: '',
});

const sellForm = reactive({
  quantity: '',
  unit_price: '',
  fees_amount: '0',
  trade_date: today,
  receiving_account_id: '',
});

const priceForm = reactive({
  unit_price: '',
  price_date: today,
});

const securityTypeOptions = [
  { value: 'stock', label: 'Stock / Equity' },
  { value: 'bond', label: 'Bond / Fixed Income' },
  { value: 'mutual_fund', label: 'Mutual Fund / ETF' },
  { value: 'cryptocurrency', label: 'Cryptocurrency' },
];

const costBasisOptions = [
  { value: 'fifo', label: 'FIFO (First-In, First-Out)' },
  { value: 'weighted_average', label: 'Weighted Average Cost' },
];

const accountOptions = computed(() =>
  accountsStore.accounts
    .filter((a) => !a.is_archived)
    .map((a) => ({
      value: String(a.id),
      label: `${a.name} (${a.currency_code})`,
    })),
);

const summaryItems = computed<MetricStripItem[]>(() => {
  let totalMarket = 0;
  let totalCost = 0;
  for (const h of assetsStore.holdings) {
    totalMarket += Number(h.market_value);
    totalCost += Number(h.cost_basis);
  }
  const totalUnrealized = totalMarket - totalCost;
  const cur = props.defaultCurrency;

  return [
    {
      id: 'inv-market-value',
      label: 'Total Market Value',
      value: formatDecimalMoney(totalMarket.toFixed(2), { currencyCode: cur }),
      caption: `${assetsStore.holdings.length} active holding(s)`,
      tone: 'transfer',
    },
    {
      id: 'inv-cost-basis',
      label: 'Total Cost Basis',
      value: formatDecimalMoney(totalCost.toFixed(2), { currencyCode: cur }),
      caption: 'Remaining open lots',
      tone: 'neutral',
    },
    {
      id: 'inv-unrealized',
      label: 'Unrealized Gain / Loss',
      value: formatDecimalMoney(totalUnrealized.toFixed(2), { currencyCode: cur }),
      caption: totalUnrealized >= 0 ? 'Paper gain' : 'Paper loss',
      tone: totalUnrealized >= 0 ? 'income' : 'expense',
    },
  ];
});

function toggleLots(holdingId: number): void {
  const next = new Set(expandedHoldingIds.value);
  if (next.has(holdingId)) {
    next.delete(holdingId);
  } else {
    next.add(holdingId);
  }
  expandedHoldingIds.value = next;
}

function openBuyModal(): void {
  modalError.value = null;
  buyForm.name = '';
  buyForm.ticker_symbol = '';
  buyForm.asset_type = 'stock';
  buyForm.currency_code = props.defaultCurrency;
  buyForm.quantity = '';
  buyForm.unit_price = '';
  buyForm.fees_amount = '0';
  buyForm.trade_date = today;
  buyForm.cost_basis_method = 'fifo';
  buyForm.funding_account_id = accountOptions.value[0]?.value ?? '';
  showBuyModal.value = true;
}

function openSellModal(holding: InvestmentHoldingItem): void {
  modalError.value = null;
  selectedHolding.value = holding;
  sellForm.quantity = holding.total_quantity;
  sellForm.unit_price = holding.latest_unit_price;
  sellForm.fees_amount = '0';
  sellForm.trade_date = today;
  sellForm.receiving_account_id = accountOptions.value[0]?.value ?? '';
  showSellModal.value = true;
}

function openPriceModal(holding: InvestmentHoldingItem): void {
  modalError.value = null;
  selectedHolding.value = holding;
  priceForm.unit_price = holding.latest_unit_price;
  priceForm.price_date = today;
  showPriceModal.value = true;
}

async function submitBuy(): Promise<void> {
  if (!buyForm.name.trim() || !buyForm.quantity || !buyForm.unit_price || !buyForm.funding_account_id) {
    modalError.value = 'Please fill in all required purchase fields.';
    return;
  }

  submitting.value = true;
  modalError.value = null;
  try {
    await assetsStore.buyInvestment({
      name: buyForm.name.trim(),
      ticker_symbol: buyForm.ticker_symbol.trim() || null,
      asset_type: buyForm.asset_type,
      currency_code: buyForm.currency_code,
      quantity: buyForm.quantity,
      unit_price: buyForm.unit_price,
      fees_amount: buyForm.fees_amount || '0',
      trade_date: buyForm.trade_date,
      cost_basis_method: buyForm.cost_basis_method,
      funding_account_id: Number(buyForm.funding_account_id),
    });
    showBuyModal.value = false;
  } catch (err: unknown) {
    modalError.value = err instanceof Error ? err.message : 'Unable to record investment purchase.';
  } finally {
    submitting.value = false;
  }
}

async function submitSell(): Promise<void> {
  if (!selectedHolding.value || !sellForm.quantity || !sellForm.unit_price || !sellForm.receiving_account_id) {
    modalError.value = 'Please fill in all required sale fields.';
    return;
  }

  submitting.value = true;
  modalError.value = null;
  try {
    await assetsStore.sellInvestment({
      investment_holding_id: selectedHolding.value.id,
      quantity: sellForm.quantity,
      unit_price: sellForm.unit_price,
      fees_amount: sellForm.fees_amount || '0',
      trade_date: sellForm.trade_date,
      receiving_account_id: Number(sellForm.receiving_account_id),
    });
    showSellModal.value = false;
  } catch (err: unknown) {
    modalError.value = err instanceof Error ? err.message : 'Unable to record investment sale.';
  } finally {
    submitting.value = false;
  }
}

async function submitPriceUpdate(): Promise<void> {
  if (!selectedHolding.value || !priceForm.unit_price) {
    modalError.value = 'Please enter a valid market price.';
    return;
  }

  submitting.value = true;
  modalError.value = null;
  try {
    await assetsStore.updateHoldingPrice(
      selectedHolding.value.id,
      priceForm.unit_price,
      priceForm.price_date,
    );
    showPriceModal.value = false;
  } catch (err: unknown) {
    modalError.value = err instanceof Error ? err.message : 'Unable to update market price.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h2 class="text-lg font-semibold text-white">Investment Portfolio &amp; Lot Performance</h2>
        <p class="text-xs text-white/60">
          Track stocks, bonds, mutual funds, and crypto with FIFO or Weighted Average cost basis.
        </p>
      </div>
      <FinButton
        variant="primary"
        @click="openBuyModal"
      >
        <i class="zmdi zmdi-plus mr-1" /> Buy Investment
      </FinButton>
    </div>

    <FinMetricStrip :items="summaryItems" />

    <div
      v-if="assetsStore.holdings.length > 0"
      class="space-y-4"
    >
      <FinCard
        v-for="holding in assetsStore.holdings"
        :key="holding.id"
      >
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="text-base font-semibold text-white">{{ holding.name }}</h3>
              <FinBadge
                v-if="holding.ticker_symbol"
                :label="holding.ticker_symbol"
                tone="transfer"
              />
              <FinBadge
                :label="holding.cost_basis_method.replace('_', ' ').toUpperCase()"
                tone="neutral"
              />
            </div>
            <p class="mt-1 text-xs capitalize text-white/55">
              {{ holding.asset_type.replace('_', ' ') }} &middot; Qty: {{ holding.total_quantity }}
              &middot; Avg Cost: {{ holding.average_unit_cost }} {{ holding.currency_code }}
              &middot; Latest Price: {{ holding.latest_unit_price }} {{ holding.currency_code }}
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-4">
            <div class="text-right">
              <span class="block text-[11px] uppercase tracking-wider text-white/50">Market Value</span>
              <FinMoneyDisplay
                :amount="holding.market_value"
                :currency-code="holding.currency_code"
                color-mode="neutral"
              />
            </div>
            <div class="text-right">
              <span class="block text-[11px] uppercase tracking-wider text-white/50">Unrealized P/L</span>
              <div class="flex items-center justify-end gap-1.5">
                <FinMoneyDisplay
                  :amount="holding.unrealized_gain_loss"
                  :currency-code="holding.currency_code"
                  :color-mode="Number(holding.unrealized_gain_loss) >= 0 ? 'income' : 'expense'"
                />
                <span
                  class="text-xs font-medium"
                  :class="Number(holding.unrealized_return_percent) >= 0 ? 'text-emerald-400' : 'text-rose-400'"
                >
                  ({{ holding.unrealized_return_percent }}%)
                </span>
              </div>
            </div>
            <div class="flex gap-2">
              <FinButton
                variant="secondary"
                size="sm"
                @click="openPriceModal(holding)"
              >
                Update Price
              </FinButton>
              <FinButton
                variant="danger"
                size="sm"
                @click="openSellModal(holding)"
              >
                Sell
              </FinButton>
              <FinButton
                variant="ghost"
                size="sm"
                @click="toggleLots(holding.id)"
              >
                {{ expandedHoldingIds.has(holding.id) ? 'Hide Lots' : `Lots (${holding.lots.length})` }}
              </FinButton>
            </div>
          </div>
        </div>

        <div
          v-if="expandedHoldingIds.has(holding.id)"
          class="mt-4 overflow-x-auto border-t border-white/10 pt-3"
        >
          <table class="w-full text-left text-xs">
            <thead>
              <tr class="border-b border-white/10 text-white/55">
                <th class="pb-2">Purchase Date</th>
                <th class="pb-2 text-right">Initial Qty</th>
                <th class="pb-2 text-right">Remaining Qty</th>
                <th class="pb-2 text-right">Unit Cost</th>
                <th class="pb-2 text-right">Fees</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="lot in holding.lots"
                :key="lot.id"
                class="border-b border-white/5 text-white/85"
              >
                <td class="py-2">{{ lot.lot_date }}</td>
                <td class="py-2 text-right font-mono">{{ lot.quantity }}</td>
                <td class="py-2 text-right font-mono">{{ lot.remaining_quantity }}</td>
                <td class="py-2 text-right font-mono">{{ lot.unit_cost }} {{ holding.currency_code }}</td>
                <td class="py-2 text-right font-mono">{{ lot.fees_amount }} {{ holding.currency_code }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </FinCard>
    </div>

    <FinEmptyState
      v-else
      icon="zmdi zmdi-trending-up"
      title="No investment holdings yet"
      description="Record your first stock, ETF, bond, or crypto purchase to track lots and unrealized gains."
      action-label="Buy Investment"
      @action="openBuyModal"
    />

    <!-- Buy Investment Modal -->
    <FinModal
      :open="showBuyModal"
      title="Buy Investment"
      subtitle="Records purchase lot and posts double-entry cash outflow."
      size="lg"
      @close="showBuyModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitBuy"
      >
        <FinErrorBanner
          v-if="modalError"
          :message="modalError"
        />

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinInput
            v-model="buyForm.name"
            label="Security Name *"
            placeholder="e.g., Apple Inc. or Bitcoin"
            required
          />
          <FinInput
            v-model="buyForm.ticker_symbol"
            label="Ticker Symbol"
            placeholder="e.g., AAPL, BTC"
          />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FinSelect
            v-model="buyForm.asset_type"
            label="Security Type *"
            :options="securityTypeOptions"
          />
          <FinCurrencySelect
            v-model="buyForm.currency_code"
            label="Currency *"
          />
          <FinSelect
            v-model="buyForm.cost_basis_method"
            label="Cost Basis *"
            :options="costBasisOptions"
          />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FinInput
            v-model="buyForm.quantity"
            label="Quantity (up to 10 decimals) *"
            placeholder="e.g., 0.25000000"
            required
          />
          <FinMoneyInput
            v-model="buyForm.unit_price"
            label="Unit Price *"
            :currency-code="buyForm.currency_code"
          />
          <FinMoneyInput
            v-model="buyForm.fees_amount"
            label="Brokerage / Gas Fees"
            :currency-code="buyForm.currency_code"
          />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinDatePicker
            v-model="buyForm.trade_date"
            label="Trade Date *"
            required
          />
          <FinSelect
            v-model="buyForm.funding_account_id"
            label="Funding Account *"
            :options="accountOptions"
          />
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="showBuyModal = false"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="submitting"
          >
            Record Purchase
          </FinButton>
        </div>
      </form>
    </FinModal>

    <!-- Sell Investment Modal -->
    <FinModal
      :open="showSellModal"
      title="Sell Investment"
      :subtitle="selectedHolding ? `${selectedHolding.name} (Available: ${selectedHolding.total_quantity})` : ''"
      size="md"
      @close="showSellModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitSell"
      >
        <FinErrorBanner
          v-if="modalError"
          :message="modalError"
        />

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinInput
            v-model="sellForm.quantity"
            label="Quantity to Sell *"
            required
          />
          <FinMoneyInput
            v-model="sellForm.unit_price"
            label="Sale Unit Price *"
            :currency-code="selectedHolding?.currency_code ?? defaultCurrency"
          />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinMoneyInput
            v-model="sellForm.fees_amount"
            label="Sale Fees"
            :currency-code="selectedHolding?.currency_code ?? defaultCurrency"
          />
          <FinDatePicker
            v-model="sellForm.trade_date"
            label="Trade Date *"
            required
          />
        </div>

        <FinSelect
          v-model="sellForm.receiving_account_id"
          label="Deposit Proceeds Into *"
          :options="accountOptions"
        />

        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="showSellModal = false"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="danger"
            :loading="submitting"
          >
            Confirm Sale
          </FinButton>
        </div>
      </form>
    </FinModal>

    <!-- Update Market Price Modal -->
    <FinModal
      :open="showPriceModal"
      title="Update Market Price"
      :subtitle="selectedHolding ? selectedHolding.name : ''"
      size="sm"
      @close="showPriceModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitPriceUpdate"
      >
        <FinErrorBanner
          v-if="modalError"
          :message="modalError"
        />

        <FinMoneyInput
          v-model="priceForm.unit_price"
          label="Latest Unit Price *"
          :currency-code="selectedHolding?.currency_code ?? defaultCurrency"
        />
        <FinDatePicker
          v-model="priceForm.price_date"
          label="Quote Date *"
          required
        />

        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="showPriceModal = false"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="submitting"
          >
            Save Price
          </FinButton>
        </div>
      </form>
    </FinModal>
  </div>
</template>
