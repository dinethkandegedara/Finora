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
  FinProgressBar,
  FinTabs,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import CreateLiabilityModal from '@/modules/liabilities/components/CreateLiabilityModal.vue';
import GoldPawnVaultTab from '@/modules/liabilities/components/GoldPawnVaultTab.vue';
import MoneyLentTab from '@/modules/liabilities/components/MoneyLentTab.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useLiabilitiesStore } from '@/stores/liabilities';
import type { LiabilityItem } from '@/types/liabilities';

type DebtTab = 'loans' | 'gold_pawn' | 'money_lent';

const router = useRouter();
const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const liabilitiesStore = useLiabilitiesStore();

const activeTab = ref<DebtTab>('loans');
const showCreateModal = ref(false);

const baseCurrency = computed(
  () => authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const standardLoans = computed(() =>
  liabilitiesStore.liabilities.filter((l) => l.liability_type !== 'gold_pawn'),
);

const activeLoans = computed(() =>
  standardLoans.value.filter((l) => l.status === 'active'),
);

const tabs = computed(() => [
  { id: 'loans', label: `Loans & Debts (${standardLoans.value.length})` },
  {
    id: 'gold_pawn',
    label: `Gold Pawn Vault (${liabilitiesStore.goldPawnVault?.summary.active_pledges_count ?? 0})`,
  },
  {
    id: 'money_lent',
    label: `Money Lent (${liabilitiesStore.receivablesPayload?.summary.active_count ?? 0})`,
  },
]);

const kpiItems = computed<MetricStripItem[]>(() => {
  const cur = baseCurrency.value;
  const totalPrincipal = activeLoans.value.reduce((s, l) => s + (Number(l.principal_outstanding) || 0), 0);
  const totalAccrued = activeLoans.value.reduce(
    (s, l) => s + (Number(l.accrued_interest_unpaid) || 0) + (Number(l.unpaid_fees) || 0),
    0,
  );
  const pawnPrincipal = Number(liabilitiesStore.goldPawnVault?.summary.total_pawn_principal_base ?? '0');

  return [
    {
      id: 'total-debt-principal',
      label: 'Active Loan Principal',
      value: formatDecimalMoney(totalPrincipal.toFixed(4), { currencyCode: cur }),
      caption: `${activeLoans.value.length} active loan(s)`,
      tone: 'expense',
    },
    {
      id: 'accrued-unpaid',
      label: 'Unpaid Interest & Fees',
      value: formatDecimalMoney(totalAccrued.toFixed(4), { currencyCode: cur }),
      caption: 'Accrued & late fees',
      tone: totalAccrued > 0 ? 'warning' : 'neutral',
    },
    {
      id: 'gold-pawn-principal',
      label: 'Gold Pawn Principal',
      value: formatDecimalMoney(pawnPrincipal.toFixed(4), { currencyCode: cur }),
      caption: `${liabilitiesStore.goldPawnVault?.summary.total_pledged_net_gold_grams ?? '0.0000'}g net gold`,
      tone: 'gold',
    },
    {
      id: 'money-lent-outstanding',
      label: 'Money Lent Outstanding',
      value: formatDecimalMoney(
        liabilitiesStore.receivablesPayload?.summary.total_outstanding ?? '0',
        { currencyCode: cur },
      ),
      caption: `${liabilitiesStore.receivablesPayload?.summary.active_count ?? 0} active receivable(s)`,
      tone: 'income',
    },
  ];
});

function payoffPercent(loan: LiabilityItem): number {
  const orig = Number(loan.principal_original) || 0;
  if (orig <= 0) return 0;
  const paid = Math.max(0, orig - (Number(loan.principal_outstanding) || 0));
  return Math.min(100, Math.round((paid / orig) * 100));
}

function openDetail(id: number): void {
  void router.push({ name: 'liabilities.detail', params: { id: String(id) } });
}

onMounted(async () => {
  await Promise.all([
    liabilitiesStore.fetchLiabilities(),
    liabilitiesStore.fetchGoldPawns(),
    liabilitiesStore.fetchReceivables(),
    accountsStore.fetchAccounts(),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-semibold text-white">Liabilities, Debt &amp; Gold Pawn</h1>
          <p class="text-sm text-white/60">
            Track loans, leases, mortgages, pledged gold pawn tickets, and money lent to others.
          </p>
        </div>

        <FinButton
          variant="primary"
          @click="showCreateModal = true"
        >
          <i class="zmdi zmdi-plus mr-1" /> Add Loan / Liability
        </FinButton>
      </div>

      <FinErrorBanner
        v-if="liabilitiesStore.error"
        :message="liabilitiesStore.error"
      />

      <FinMetricStrip :items="kpiItems" />

      <FinTabs
        v-model="activeTab"
        :items="tabs"
      />

      <!-- TAB 1: Loans & Debts -->
      <div
        v-if="activeTab === 'loans'"
        class="space-y-4"
      >
        <div
          v-if="standardLoans.length > 0"
          class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
        >
          <FinCard
            v-for="loan in standardLoans"
            :key="loan.id"
            class="cursor-pointer transition hover:border-sky-400/40"
            @click="openDetail(loan.id)"
          >
            <div class="flex items-start justify-between gap-2">
              <div>
                <h3 class="text-sm font-semibold text-white">{{ loan.name }}</h3>
                <p class="mt-0.5 text-xs text-white/55">
                  {{ loan.lender_name || loan.liability_type.replace('_', ' ') }}
                </p>
              </div>
              <FinBadge
                :label="loan.status.replace('_', ' ')"
                :tone="loan.status === 'active' ? 'warning' : 'income'"
              />
            </div>

            <div class="mt-3 flex flex-wrap gap-1.5">
              <FinBadge
                :label="`${Number(loan.interest_rate).toFixed(2)}% ${loan.interest_convention.replace('_', ' ')}`"
                tone="transfer"
              />
              <FinBadge
                v-if="loan.maturity_date"
                :label="`Matures ${loan.maturity_date}`"
                tone="neutral"
              />
            </div>

            <div class="mt-4">
              <div class="mb-1 flex justify-between text-[11px] text-white/60">
                <span>Payoff Progress</span>
                <span>{{ payoffPercent(loan) }}%</span>
              </div>
              <FinProgressBar
                :value-pct="payoffPercent(loan)"
                :show-overflow="false"
              />
            </div>

            <div class="mt-3 grid grid-cols-2 gap-2 text-xs">
              <div>
                <span class="block text-white/50">Remaining Principal</span>
                <FinMoneyDisplay
                  :amount="loan.principal_outstanding"
                  :currency-code="loan.currency_code"
                  color-mode="expense"
                />
              </div>
              <div class="text-right">
                <span class="block text-white/50">Original Principal</span>
                <FinMoneyDisplay
                  :amount="loan.principal_original"
                  :currency-code="loan.currency_code"
                  color-mode="neutral"
                />
              </div>
            </div>
          </FinCard>
        </div>

        <FinEmptyState
          v-else-if="!liabilitiesStore.loading"
          icon="zmdi zmdi-balance"
          title="No loans or liabilities tracked"
          description="Add a personal loan, vehicle lease, mortgage, or informal debt to track schedules and true interest."
          action-label="Add Loan / Liability"
          @action="showCreateModal = true"
        />
      </div>

      <!-- TAB 2: Gold Pawn Vault -->
      <GoldPawnVaultTab
        v-else-if="activeTab === 'gold_pawn'"
        :default-currency="baseCurrency"
      />

      <!-- TAB 3: Money Lent to Others -->
      <MoneyLentTab
        v-else-if="activeTab === 'money_lent'"
        :default-currency="baseCurrency"
      />
    </div>

    <CreateLiabilityModal
      :open="showCreateModal"
      :default-currency="baseCurrency"
      @close="showCreateModal = false"
    />
  </AppShell>
</template>
