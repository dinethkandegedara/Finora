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
import { getGlossaryEntry } from '@/content/help/glossary';
import AppShell from '@/layouts/AppShell.vue';
import ExpectedIncomeTab from '@/modules/income/components/ExpectedIncomeTab.vue';
import IncomeForecastTab from '@/modules/income/components/IncomeForecastTab.vue';
import IncomeRecordDrawer from '@/modules/income/components/IncomeRecordDrawer.vue';
import IncomeSourceFormModal from '@/modules/income/components/IncomeSourceFormModal.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useCategoriesStore } from '@/stores/categories';
import { useIncomeStore } from '@/stores/income';
import { useToastStore } from '@/stores/toast';
import type { IncomeRecordItem, IncomeSourceItem, IncomeStabilityType } from '@/types/income';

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
const recordDrawerOpen = ref(false);
const preselectedSourceId = ref<number | null>(null);
const voidingRecord = ref<IncomeRecordItem | null>(null);
const voidDialogOpen = ref(false);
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
  const grossNetHelp = getGlossaryEntry('gross_vs_net_income');
  return [
    {
      id: 'gross-income',
      label: 'Period Gross Income',
      value: formatDecimalMoney(sum?.total_gross_base ?? '0.0000', { currencyCode: cur }),
      trendLabel: `${sum?.record_count ?? 0} receipts`,
      trendDirection: 'up',
      helpTitle: grossNetHelp.term,
      helpText: grossNetHelp.shortTooltip,
      helpSlug: grossNetHelp.helpSlug,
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
      helpTitle: grossNetHelp.term,
      helpText: grossNetHelp.shortTooltip,
      helpSlug: grossNetHelp.helpSlug,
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

function openRecordIncome(sourceId: number | null = null): void {
  preselectedSourceId.value = sourceId;
  recordDrawerOpen.value = true;
}

function promptVoidRecord(rec: IncomeRecordItem): void {
  voidingRecord.value = rec;
  voidDialogOpen.value = true;
}

async function confirmVoidRecord(): Promise<void> {
  if (!voidingRecord.value) {
    return;
  }
  busy.value = true;
  try {
    await incomeStore.voidRecord(voidingRecord.value.id, 'Voided from Income History');
    toastStore.push({ tone: 'success', message: 'Income record voided and ledger reversed.' });
    voidDialogOpen.value = false;
    voidingRecord.value = null;
    await Promise.all([accountsStore.fetchAccounts(), incomeStore.fetchAnalytics(), incomeStore.fetchForecast(6)]);
  } finally {
    busy.value = false;
  }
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
      <FinButton
        variant="primary"
        size="sm"
        :disabled="incomeStore.activeSources.length === 0"
        data-testid="record-income-btn"
        @click="openRecordIncome(null)"
      >
        <i class="zmdi zmdi-money-box" /> Record Income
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
                v-if="source.is_active"
                variant="secondary"
                size="sm"
                @click="openRecordIncome(source.id)"
              >
                + Record
              </FinButton>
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

      <!-- TAB 2: Income History -->
      <FinCard
        v-else-if="activeTab === 'history'"
        title="Income History"
      >
        <FinEmptyState
          v-if="incomeStore.records.length === 0"
          title="No income receipts recorded yet"
          description="Record a simple net deposit or an itemized gross-to-net payslip to start building your income history."
          action-label="Record Income"
          @action="openRecordIncome(null)"
        />
        <div
          v-else
          class="overflow-x-auto"
        >
          <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
            <thead class="text-[var(--fin-text-secondary)]">
              <tr>
                <th class="px-3 py-2 font-semibold">
                  Date
                </th>
                <th class="px-3 py-2 font-semibold">
                  Source &amp; Account
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Gross
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Deductions
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Net Deposited
                </th>
                <th class="px-3 py-2 font-semibold">
                  Status
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--fin-border)]">
              <tr
                v-for="rec in incomeStore.records"
                :key="rec.id"
                :class="[rec.transaction_status === 'voided' ? 'opacity-55 line-through' : '']"
              >
                <td class="whitespace-nowrap px-3 py-2.5 font-mono">
                  {{ rec.received_date }}
                </td>
                <td class="px-3 py-2.5">
                  <div class="font-medium text-[var(--fin-text-primary)]">
                    {{ rec.income_source?.name ?? `Source #${rec.income_source_id}` }}
                  </div>
                  <div class="text-[11px] text-[var(--fin-text-muted)]">
                    {{ rec.financial_account?.name ?? 'Account' }}
                    <span v-if="rec.deductions.length > 0">
                      · {{ rec.deductions.length }} deduction{{ rec.deductions.length === 1 ? '' : 's' }}
                    </span>
                  </div>
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono">
                  <FinMoneyDisplay
                    :amount="rec.gross_amount"
                    :currency-code="rec.currency_code"
                  />
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono">
                  <FinMoneyDisplay
                    :amount="rec.total_deductions_amount"
                    :currency-code="rec.currency_code"
                    color-mode="expense"
                  />
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono font-semibold">
                  <FinMoneyDisplay
                    :amount="rec.net_amount"
                    :currency-code="rec.currency_code"
                    color-mode="income"
                  />
                </td>
                <td class="px-3 py-2.5">
                  <FinBadge
                    :label="rec.transaction_status ?? 'posted'"
                    :tone="rec.transaction_status === 'voided' ? 'danger' : 'income'"
                  />
                </td>
                <td class="px-3 py-2.5 text-right">
                  <FinButton
                    v-if="rec.transaction_status !== 'voided'"
                    variant="ghost"
                    size="sm"
                    @click="promptVoidRecord(rec)"
                  >
                    <span class="text-rose-400">Void</span>
                  </FinButton>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </FinCard>

      <!-- TAB 3: Expected Income Pipeline -->
      <ExpectedIncomeTab v-else-if="activeTab === 'expected'" />

      <!-- TAB 4: Trends & Forecast -->
      <IncomeForecastTab v-else />
    </div>

    <IncomeSourceFormModal
      :open="sourceModalOpen"
      :editing-source="editingSource"
      @close="sourceModalOpen = false"
      @saved="incomeStore.fetchAnalytics()"
    />

    <IncomeRecordDrawer
      :open="recordDrawerOpen"
      :preselected-source-id="preselectedSourceId"
      @close="recordDrawerOpen = false"
    />

    <FinConfirmDialog
      :open="voidDialogOpen"
      title="Void Income Receipt"
      impact-summary="Voiding this income receipt will post a full reversing journal entry, deduct the net deposit from your bank account, and reverse any asset-tracked pension deductions."
      confirm-label="Void Receipt"
      tier="standard"
      :loading="busy"
      @confirm="confirmVoidRecord"
      @cancel="voidDialogOpen = false"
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
