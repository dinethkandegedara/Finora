<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinConfirmDialog,
  FinEmptyState,
  FinErrorBanner,
  FinMetricStrip,
  FinMoneyDisplay,
  FinSkeleton,
  FinTabs,
  type BadgeTone,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import IncomeSourceFormModal from '@/modules/income/components/IncomeSourceFormModal.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useCategoriesStore } from '@/stores/categories';
import { useIncomeStore } from '@/stores/income';
import { useToastStore } from '@/stores/toast';
import type { IncomeSourceItem, IncomeStabilityType } from '@/types/income';

type IncomeTab = 'sources' | 'history' | 'expected' | 'forecast';

const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const categoriesStore = useCategoriesStore();
const incomeStore = useIncomeStore();
const toastStore = useToastStore();

const activeTab = ref<IncomeTab>('sources');
const sourceModalOpen = ref(false);
const editingSource = ref<IncomeSourceItem | null>(null);
const deletingSource = ref<IncomeSourceItem | null>(null);
const deleteDialogOpen = ref(false);
const busy = ref(false);

const baseCurrency = computed(
  () => incomeStore.analytics?.summary.base_currency_code ?? authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const hubTabs = computed(() => [
  { id: 'sources', label: `Overview & Sources (${incomeStore.activeSources.length})` },
  { id: 'history', label: `Income History (${incomeStore.records.length})` },
  { id: 'expected', label: `Expected Income (${incomeStore.expectedIncomes.length})` },
  { id: 'forecast', label: 'Trends & Forecast' },
]);

const kpiItems = computed<MetricStripItem[]>(() => {
  const sum = incomeStore.analytics?.summary;
  const cur = baseCurrency.value;
  return [
    {
      id: 'gross-income',
      label: 'Period Gross Income',
      value: formatDecimalMoney(sum?.total_gross_base ?? '0.0000', { currencyCode: cur }),
      trendLabel: `${sum?.record_count ?? 0} receipts`,
      trendDirection: 'up',
    },
    {
      id: 'total-deductions',
      label: 'Total Deductions',
      value: formatDecimalMoney(sum?.total_deductions_base ?? '0.0000', { currencyCode: cur }),
      trendLabel: `${sum?.effective_deduction_rate_percent ?? '0.00'}% effective rate`,
      trendDirection: 'neutral',
    },
    {
      id: 'net-income',
      label: 'Net Deposited Income',
      value: formatDecimalMoney(sum?.total_net_base ?? '0.0000', { currencyCode: cur }),
      trendLabel: 'Actual cash received',
      trendDirection: 'up',
    },
    {
      id: 'fixed-share',
      label: 'Fixed Income Share',
      value: `${sum?.fixed_share_percent ?? '0.00'}%`,
      trendLabel: 'Fixed vs Variable mix',
      trendDirection: 'neutral',
    },
  ];
});

function stabilityTone(stability: IncomeStabilityType): BadgeTone {
  switch (stability) {
    case 'fixed':
      return 'income';
    case 'variable':
      return 'warning';
    default:
      return 'transfer';
  }
}

function formatIncomeType(type: string): string {
  return type.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

function openCreateSource(): void {
  editingSource.value = null;
  sourceModalOpen.value = true;
}

function openEditSource(source: IncomeSourceItem): void {
  editingSource.value = source;
  sourceModalOpen.value = true;
}

function promptDeleteSource(source: IncomeSourceItem): void {
  deletingSource.value = source;
  deleteDialogOpen.value = true;
}

async function confirmDeleteSource(): Promise<void> {
  if (!deletingSource.value) {
    return;
  }
  busy.value = true;
  try {
    const action = await incomeStore.deleteOrDeactivateSource(deletingSource.value.id);
    toastStore.push({
      tone: 'success',
      message:
        action === 'deactivated'
          ? 'Income source deactivated (historical receipts preserved).'
          : 'Income source deleted.',
    });
    deleteDialogOpen.value = false;
    deletingSource.value = null;
  } finally {
    busy.value = false;
  }
}

async function refreshAll(): Promise<void> {
  await Promise.all([
    accountsStore.fetchAccounts(),
    categoriesStore.fetchAllFlat(),
    incomeStore.fetchSources(),
    incomeStore.fetchRecords(),
    incomeStore.fetchExpectedIncomes(),
    incomeStore.fetchAnalytics(),
    incomeStore.fetchForecast(6),
  ]);
}

onMounted(() => {
  void refreshAll();
});
</script>

<template>
  <AppShell page-title="Income Management">
    <template #header-actions>
      <FinButton
        variant="secondary"
        size="sm"
        data-testid="add-income-source-btn"
        @click="openCreateSource"
      >
        <i class="zmdi zmdi-plus" /> Add Income Source
      </FinButton>
    </template>

    <div class="space-y-6">
      <FinErrorBanner
        v-if="incomeStore.error"
        :message="incomeStore.error"
        :retryable="true"
        @retry="refreshAll"
      />

      <FinMetricStrip :items="kpiItems" />

      <FinTabs
        :model-value="activeTab"
        :items="hubTabs"
        aria-label="Income management sections"
        @update:model-value="activeTab = $event as IncomeTab"
      />

      <!-- TAB 1: Overview & Sources -->
      <section v-if="activeTab === 'sources'">
        <div
          v-if="incomeStore.loadingSources && incomeStore.sources.length === 0"
          class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
        >
          <FinSkeleton
            v-for="n in 3"
            :key="n"
            variant="card"
          />
        </div>

        <FinCard v-else-if="incomeStore.sources.length === 0">
          <FinEmptyState
            title="No income sources configured yet"
            description="Add your first salary, freelance, rental, or gig income source to track gross-to-net receipts and forecast future cash flow."
            action-label="Add Income Source"
            @action="openCreateSource"
          />
        </FinCard>

        <div
          v-else
          class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
        >
          <FinCard
            v-for="source in incomeStore.sources"
            :key="source.id"
            :class="[!source.is_active ? 'opacity-60' : '']"
          >
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <h3 class="truncate text-sm font-semibold text-[var(--fin-text-primary)]">
                  {{ source.name }}
                </h3>
                <p
                  v-if="source.payer_name"
                  class="truncate text-xs text-[var(--fin-text-muted)]"
                >
                  {{ source.payer_name }}
                </p>
              </div>
              <div class="flex shrink-0 items-center gap-1.5">
                <FinBadge
                  :label="formatIncomeType(source.income_type)"
                  tone="neutral"
                />
                <FinBadge
                  :label="source.stability_type"
                  :tone="stabilityTone(source.stability_type)"
                />
              </div>
            </div>

            <div class="mt-4 space-y-1.5 text-xs">
              <div class="flex items-center justify-between">
                <span class="text-[var(--fin-text-muted)]">Pay Cadence</span>
                <span class="font-medium capitalize text-[var(--fin-text-primary)]">
                  {{ source.pay_cadence.replace('_', ' ') }}
                  <span v-if="source.expected_pay_day">· Day {{ source.expected_pay_day }}</span>
                </span>
              </div>
              <div
                v-if="source.expected_net_amount || source.expected_gross_amount"
                class="flex items-center justify-between"
              >
                <span class="text-[var(--fin-text-muted)]">Expected Net</span>
                <FinMoneyDisplay
                  :amount="source.expected_net_amount ?? source.expected_gross_amount ?? '0.0000'"
                  :currency-code="source.default_currency_code"
                  color-mode="income"
                />
              </div>
              <div
                v-if="source.default_financial_account"
                class="flex items-center justify-between"
              >
                <span class="text-[var(--fin-text-muted)]">Deposit Account</span>
                <span class="truncate text-[var(--fin-text-secondary)]">
                  {{ source.default_financial_account.name }}
                </span>
              </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-[var(--fin-border)] pt-3">
              <FinButton
                variant="ghost"
                size="sm"
                @click="openEditSource(source)"
              >
                Edit
              </FinButton>
              <FinButton
                v-if="source.is_active"
                variant="ghost"
                size="sm"
                @click="promptDeleteSource(source)"
              >
                <span class="text-rose-400">{{ (source.records_count ?? 0) > 0 ? 'Deactivate' : 'Delete' }}</span>
              </FinButton>
            </div>
          </FinCard>
        </div>
      </section>

      <!-- Placeholder slots wired in FIN-P10-S08, S09, S10 -->
      <FinCard
        v-else-if="activeTab === 'history'"
        title="Income History"
      >
        <FinEmptyState
          title="Income History loading..."
          description="Use Record Income to log simple net or gross-to-net payslip entries."
        />
      </FinCard>

      <FinCard
        v-else-if="activeTab === 'expected'"
        title="Expected Income Pipeline"
      >
        <FinEmptyState
          title="Expected Income Pipeline"
          description="Track upcoming invoices and paychecks without affecting real account balances until received."
        />
      </FinCard>

      <FinCard
        v-else
        title="Trends & Forecast"
      >
        <FinEmptyState
          title="Income Trends & 3-Band Forecast"
          description="Visualizations and stability scoring will appear here."
        />
      </FinCard>
    </div>

    <IncomeSourceFormModal
      :open="sourceModalOpen"
      :editing-source="editingSource"
      @close="sourceModalOpen = false"
      @saved="incomeStore.fetchAnalytics()"
    />

    <FinConfirmDialog
      :open="deleteDialogOpen"
      :title="(deletingSource?.records_count ?? 0) > 0 ? 'Deactivate Income Source' : 'Delete Income Source'"
      :impact-summary="
        (deletingSource?.records_count ?? 0) > 0
          ? 'This source has historical income records and will be deactivated instead of deleted so your financial history remains intact.'
          : 'This unused income source will be permanently removed.'
      "
      :confirm-label="(deletingSource?.records_count ?? 0) > 0 ? 'Deactivate' : 'Delete'"
      tier="standard"
      :loading="busy"
      @confirm="confirmDeleteSource"
      @cancel="deleteDialogOpen = false"
    />
  </AppShell>
</template>
