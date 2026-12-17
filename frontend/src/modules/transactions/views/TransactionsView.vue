<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinCategorySelect from '@/components/ui/FinCategorySelect.vue';
import FinDataTable, { type DataTableColumn } from '@/components/ui/FinDataTable.vue';
import FinDatePicker from '@/components/ui/FinDatePicker.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinMetricStrip, { type MetricStripItem } from '@/components/ui/FinMetricStrip.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinMoneyDisplay from '@/components/ui/FinMoneyDisplay.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import FinTagInput from '@/components/ui/FinTagInput.vue';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { getGlossaryEntry } from '@/content/help/glossary';
import AppShell from '@/layouts/AppShell.vue';
import LedgerEntryInspectorDrawer from '@/modules/ledger/components/LedgerEntryInspectorDrawer.vue';
import TransactionBulkBar from '@/modules/transactions/components/TransactionBulkBar.vue';
import TransactionRevisionDrawer from '@/modules/transactions/components/TransactionRevisionDrawer.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useCategoriesStore } from '@/stores/categories';
import { useTagsStore } from '@/stores/tags';
import { useToastStore } from '@/stores/toast';
import { useTransactionsStore } from '@/stores/transactions';
import type { TransactionItem } from '@/types/transactions';

const router = useRouter();
const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const categoriesStore = useCategoriesStore();
const tagsStore = useTagsStore();
const toastStore = useToastStore();
const transactionsStore = useTransactionsStore();

const expandedSplitIds = ref<Set<number>>(new Set());
const revisionDrawerOpen = ref<boolean>(false);
const revisionTxnId = ref<number | null>(null);

const ledgerDrawerOpen = ref<boolean>(false);
const ledgerEntryId = ref<number | null>(null);

const voidModalOpen = ref<boolean>(false);
const voidingTxn = ref<TransactionItem | null>(null);
const voidReason = ref<string>('');
const voidBusy = ref<boolean>(false);

const typeOptions: SelectOption[] = [
  { value: '', label: 'All Types' },
  { value: 'expense', label: 'Expense' },
  { value: 'income', label: 'Income' },
  { value: 'transfer', label: 'Transfer' },
  { value: 'refund', label: 'Refund' },
  { value: 'adjustment', label: 'Adjustment' },
  { value: 'debt_repayment', label: 'Debt Repayment' },
  { value: 'asset_purchase', label: 'Asset Purchase' },
];

const statusOptions: SelectOption[] = [
  { value: 'posted', label: 'Posted' },
  { value: 'voided', label: 'Voided' },
  { value: 'all', label: 'All Statuses' },
];

const accountOptions = computed<SelectOption[]>(() => [
  { value: '', label: 'All Accounts' },
  ...accountsStore.accounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

const metricItems = computed<MetricStripItem[]>(() => {
  const s = transactionsStore.summary;
  const currency = s?.base_currency_code ?? 'USD';
  const flowHelp = getGlossaryEntry('cash_flow');
  const transferHelp = getGlossaryEntry('transfer_vs_expense');
  return [
    {
      id: 'inflow',
      label: 'Filtered Inflow',
      value: formatDecimalMoney(s?.total_inflow_base ?? '0.0000', { currencyCode: currency }),
      iconClass: 'zmdi zmdi-trending-up',
      deltaTone: 'income',
      helpTitle: flowHelp.term,
      helpText: flowHelp.shortTooltip,
      helpSlug: flowHelp.helpSlug,
    },
    {
      id: 'outflow',
      label: 'Filtered Outflow',
      value: formatDecimalMoney(s?.total_outflow_base ?? '0.0000', { currencyCode: currency }),
      iconClass: 'zmdi zmdi-trending-down',
      deltaTone: 'expense',
    },
    {
      id: 'net-flow',
      label: 'Net Flow',
      value: formatDecimalMoney(s?.net_flow_base ?? '0.0000', { currencyCode: currency }),
      iconClass: 'zmdi zmdi-swap',
      deltaTone: 'neutral',
      helpTitle: transferHelp.term,
      helpText: transferHelp.shortTooltip,
      helpSlug: transferHelp.helpSlug,
    },
    {
      id: 'matched-count',
      label: 'Matched Transactions',
      value: String(s?.matched_count ?? 0),
      iconClass: 'zmdi zmdi-format-list-bulleted',
      isMonetary: false,
    },
  ];
});

const columns: DataTableColumn[] = [
  { key: 'transaction_date', label: 'Date', widthClass: 'w-28' },
  { key: 'description', label: 'Description & Payee' },
  { key: 'financial_account', label: 'Account' },
  { key: 'category', label: 'Category & Tags' },
  { key: 'amount', label: 'Amount', align: 'right', numeric: true },
  { key: 'actions', label: 'Actions', align: 'right', widthClass: 'w-44' },
];

function toggleSplit(id: number): void {
  const next = new Set(expandedSplitIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedSplitIds.value = next;
}

function applyFilters(): void {
  transactionsStore.filters.page = 1;
  void transactionsStore.fetchTransactions();
}

function handleResetFilters(): void {
  transactionsStore.resetFilters();
  void transactionsStore.fetchTransactions();
}

function handlePageChange(page: number): void {
  transactionsStore.filters.page = page;
  void transactionsStore.fetchTransactions();
}

function openRevisions(id: number): void {
  revisionTxnId.value = id;
  revisionDrawerOpen.value = true;
}

function openLedger(entryId: number): void {
  ledgerEntryId.value = entryId;
  ledgerDrawerOpen.value = true;
}

function requestVoid(txn: TransactionItem): void {
  voidingTxn.value = txn;
  voidReason.value = '';
  voidModalOpen.value = true;
}

async function confirmVoid(): Promise<void> {
  if (!voidingTxn.value || voidReason.value.trim().length < 3) return;
  voidBusy.value = true;
  try {
    await transactionsStore.voidTransaction(voidingTxn.value.id, voidReason.value.trim());
    await accountsStore.fetchAccounts();
    toastStore.success('Transaction voided', 'Balanced ledger reversal posted.');
    voidModalOpen.value = false;
    voidingTxn.value = null;
  } catch (err: unknown) {
    toastStore.error('Void failed', err instanceof Error ? err.message : 'Unable to void transaction.');
  } finally {
    voidBusy.value = false;
  }
}

function handleSelectionChange(ids: (string | number)[]): void {
  transactionsStore.selectedIds = ids.map((v) => Number(v));
}

onMounted(async () => {
  await Promise.all([
    accountsStore.fetchAccounts(),
    categoriesStore.fetchAllFlat(true),
    tagsStore.fetchTags(),
    transactionsStore.fetchTransactions(),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold tracking-tight text-[var(--fin-text-primary)]">
            Transaction Register
          </h1>
          <p class="text-sm text-[var(--fin-text-muted)]">
            Unified double-entry register across all accounts, categories, splits, and CSV imports.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <FinButton
            variant="secondary"
            @click="router.push({ name: 'transactions.import' })"
          >
            <i
              class="zmdi zmdi-upload mr-1.5"
              aria-hidden="true"
            />
            Import CSV
          </FinButton>
          <FinButton
            variant="primary"
            @click="transactionsStore.openCreateDrawer()"
          >
            <i
              class="zmdi zmdi-plus mr-1.5"
              aria-hidden="true"
            />
            Add Transaction
          </FinButton>
        </div>
      </div>

      <FinMetricStrip :items="metricItems" />

      <!-- Multi-Filter Bar -->
      <FinCard>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <FinInput
            v-model="transactionsStore.filters.search"
            label="Search"
            placeholder="Payee, description, ref…"
            @keydown.enter="applyFilters"
          />
          <FinSelect
            v-model="transactionsStore.filters.account_id"
            label="Account"
            :options="accountOptions"
          />
          <FinCategorySelect
            v-model="transactionsStore.filters.category_id"
            label="Category (includes subcategories)"
            placeholder="All Categories"
          />
          <FinSelect
            v-model="transactionsStore.filters.transaction_type"
            label="Type"
            :options="typeOptions"
          />
          <FinDatePicker
            v-model="transactionsStore.filters.date_from"
            label="From Date"
          />
          <FinDatePicker
            v-model="transactionsStore.filters.date_to"
            label="To Date"
          />
          <FinSelect
            :model-value="transactionsStore.filters.status"
            label="Status"
            :options="statusOptions"
            @update:model-value="transactionsStore.filters.status = $event as 'posted' | 'voided' | 'all'"
          />
          <FinTagInput
            v-model="transactionsStore.filters.tag_ids"
            label="Filter by Tags"
            :allow-create="false"
          />
        </div>
        <div class="mt-4 flex justify-end gap-2">
          <FinButton
            variant="ghost"
            size="sm"
            @click="handleResetFilters"
          >
            Reset Filters
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            @click="applyFilters"
          >
            Apply Filters
          </FinButton>
        </div>
      </FinCard>

      <TransactionBulkBar />

      <FinErrorBanner
        v-if="transactionsStore.error"
        :message="transactionsStore.error"
      />

      <FinCard>
        <FinDataTable
          :columns="columns"
          :rows="transactionsStore.transactions as unknown as Record<string, unknown>[]"
          row-key="id"
          :loading="transactionsStore.loading"
          :selectable="true"
          :selected-ids="transactionsStore.selectedIds"
          :pagination="transactionsStore.pagination"
          empty-title="No transactions found"
          empty-description="Add your first income or expense, or import a bank statement CSV."
          @update:selected-ids="handleSelectionChange"
          @page-change="handlePageChange"
        >
          <template #cell-description="{ row }">
            <div class="space-y-1">
              <div class="flex flex-wrap items-center gap-1.5">
                <span class="font-medium text-[var(--fin-text-primary)]">{{ row.description }}</span>
                <FinBadge
                  v-if="row.is_split"
                  label="Split"
                  tone="transfer"
                />
                <FinBadge
                  v-if="row.status === 'voided'"
                  label="Voided"
                  tone="danger"
                />
                <button
                  v-if="row.is_split"
                  type="button"
                  class="text-xs text-sky-400 hover:underline"
                  @click="toggleSplit(Number(row.id))"
                >
                  {{ expandedSplitIds.has(Number(row.id)) ? 'Hide splits' : 'Show splits' }}
                </button>
              </div>
              <p
                v-if="row.payee"
                class="text-xs text-[var(--fin-text-muted)]"
              >
                {{ row.payee }}
              </p>
              <div
                v-if="row.is_split && expandedSplitIds.has(Number(row.id))"
                class="mt-1 space-y-1 rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-2 text-xs"
              >
                <div
                  v-for="sp in (row as unknown as TransactionItem).splits"
                  :key="sp.id"
                  class="flex justify-between gap-2"
                >
                  <span>{{ sp.category?.name ?? 'Category' }} <span v-if="sp.memo">· {{ sp.memo }}</span></span>
                  <FinMoneyDisplay
                    :amount="sp.amount"
                    :currency-code="String(row.currency_code)"
                  />
                </div>
              </div>
            </div>
          </template>

          <template #cell-financial_account="{ row }">
            <span class="text-sm text-[var(--fin-text-secondary)]">
              {{ (row as unknown as TransactionItem).financial_account?.name ?? '—' }}
              <span v-if="(row as unknown as TransactionItem).counter_account">
                → {{ (row as unknown as TransactionItem).counter_account?.name }}
              </span>
            </span>
          </template>

          <template #cell-category="{ row }">
            <div class="flex flex-wrap items-center gap-1">
              <FinBadge
                :label="(row as unknown as TransactionItem).category?.name ?? (row.is_split ? 'Multiple Categories' : String(row.transaction_type))"
                tone="neutral"
              />
              <span
                v-for="tag in (row as unknown as TransactionItem).tags"
                :key="tag.id"
                class="rounded-full px-2 py-0.5 text-[10px] font-medium text-white"
                :style="{ backgroundColor: tag.color_token }"
              >
                {{ tag.name }}
              </span>
            </div>
          </template>

          <template #cell-amount="{ row }">
            <div class="text-right">
              <FinMoneyDisplay
                :amount="String(row.amount)"
                :currency-code="String(row.currency_code)"
                class="font-semibold"
                :class="
                  row.transaction_type === 'income' || row.transaction_type === 'refund'
                    ? 'text-[var(--fin-income)]'
                    : row.transaction_type === 'transfer'
                      ? 'text-[var(--fin-text-secondary)]'
                      : 'text-[var(--fin-expense)]'
                "
              />
              <p
                v-if="row.currency_code !== row.base_currency_code"
                class="text-[11px] text-[var(--fin-text-muted)]"
              >
                ≈
                <FinMoneyDisplay
                  :amount="String(row.base_amount)"
                  :currency-code="String(row.base_currency_code)"
                />
              </p>
            </div>
          </template>

          <template #cell-actions="{ row }">
            <div class="flex justify-end gap-1">
              <FinButton
                v-if="row.status === 'posted'"
                variant="ghost"
                size="sm"
                @click="transactionsStore.openEditDrawer(row as unknown as TransactionItem)"
              >
                Edit
              </FinButton>
              <FinButton
                variant="ghost"
                size="sm"
                @click="openRevisions(Number(row.id))"
              >
                History
              </FinButton>
              <FinButton
                variant="ghost"
                size="sm"
                @click="openLedger(Number(row.journal_entry_id))"
              >
                Ledger
              </FinButton>
              <FinButton
                v-if="row.status === 'posted'"
                variant="ghost"
                size="sm"
                @click="requestVoid(row as unknown as TransactionItem)"
              >
                Void
              </FinButton>
            </div>
          </template>
        </FinDataTable>
      </FinCard>
    </div>

    <TransactionRevisionDrawer
      :open="revisionDrawerOpen"
      :transaction-id="revisionTxnId"
      @close="revisionDrawerOpen = false"
    />

    <LedgerEntryInspectorDrawer
      :open="ledgerDrawerOpen"
      :entry-id="ledgerEntryId"
      :base-currency-code="authStore.user?.financial_profile?.base_currency_code ?? 'USD'"
      @close="ledgerDrawerOpen = false"
    />

    <FinModal
      v-model:open="voidModalOpen"
      title="Void Transaction"
      size="sm"
    >
      <div
        v-if="voidingTxn"
        class="space-y-4"
      >
        <p class="text-xs text-[var(--fin-text-muted)]">
          Voiding <strong>{{ voidingTxn.description }}</strong> ({{ voidingTxn.amount }} {{ voidingTxn.currency_code }}) posts an immutable reversal entry and restores the affected account balance.
        </p>
        <FinInput
          v-model="voidReason"
          label="Void Reason"
          placeholder="e.g., Duplicate entry or cancelled order"
          required
        />
        <div class="flex justify-end gap-2">
          <FinButton
            variant="ghost"
            @click="voidModalOpen = false"
          >
            Cancel
          </FinButton>
          <FinButton
            variant="danger"
            :loading="voidBusy"
            :disabled="voidReason.trim().length < 3"
            @click="confirmVoid"
          >
            Confirm Void
          </FinButton>
        </div>
      </div>
    </FinModal>
  </AppShell>
</template>
