<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinDataTable, { type DataTableColumn } from '@/components/ui/FinDataTable.vue';
import FinEmptyState from '@/components/ui/FinEmptyState.vue';
import FinLineChart from '@/components/ui/FinLineChart.vue';
import FinMoneyDisplay from '@/components/ui/FinMoneyDisplay.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import AppShell from '@/layouts/AppShell.vue';
import AccountFormModal from '@/modules/accounts/components/AccountFormModal.vue';
import AccountTransferModal from '@/modules/accounts/components/AccountTransferModal.vue';
import ReconciliationWorkbenchModal from '@/modules/accounts/components/ReconciliationWorkbenchModal.vue';
import LedgerEntryInspectorDrawer from '@/modules/ledger/components/LedgerEntryInspectorDrawer.vue';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import type {
  AccountHistoryResponse,
  AccountLedgerLine,
  AccountReconciliation,
  FinancialAccount,
} from '@/types/accounts';
import type { ApiPaginationMeta, ApiSuccessResponse } from '@/types/api';

const route = useRoute();
const router = useRouter();
const accountsStore = useAccountsStore();
const authStore = useAuthStore();

const account = ref<FinancialAccount | null>(null);
const notFound = ref<boolean>(false);
const loading = ref<boolean>(true);

const historyRange = ref<'30d' | '90d' | '1y'>('30d');
const history = ref<AccountHistoryResponse | null>(null);

const ledgerLines = ref<AccountLedgerLine[]>([]);
const ledgerPagination = ref<ApiPaginationMeta | null>(null);
const currentPage = ref<number>(1);

const reconciliations = ref<AccountReconciliation[]>([]);

const editModalOpen = ref<boolean>(false);
const transferModalOpen = ref<boolean>(false);
const reconModalOpen = ref<boolean>(false);
const resumeReconId = ref<number | null>(null);

const inspectorOpen = ref<boolean>(false);
const inspectedEntryId = ref<number | null>(null);

const accountId = computed<number>(() => Number(route.params.id));

const activeInProgressRecon = computed<AccountReconciliation | null>(
  () => reconciliations.value.find((r) => r.status === 'in_progress') ?? null,
);

const registerColumns: DataTableColumn[] = [
  { key: 'entry_date', label: 'Date', widthClass: 'w-28' },
  { key: 'description', label: 'Description' },
  { key: 'signed_delta', label: 'Change', align: 'right', numeric: true },
  { key: 'running_balance', label: 'Running Balance', align: 'right', numeric: true },
  { key: 'is_reconciled', label: 'Status', align: 'center', widthClass: 'w-28' },
];

async function loadHistory(): Promise<void> {
  if (!account.value) return;
  const res = await apiClient.get<ApiSuccessResponse<AccountHistoryResponse>>(
    `/financial-accounts/${account.value.id}/history`,
    { params: { range: historyRange.value } },
  );
  history.value = res.data.data;
}

async function loadLedgerLines(page = 1): Promise<void> {
  if (!account.value) return;
  currentPage.value = page;
  const res = await apiClient.get<{
    success: true;
    data: AccountLedgerLine[];
    meta?: { pagination?: ApiPaginationMeta };
  }>(
    `/financial-accounts/${account.value.id}/ledger-lines`,
    { params: { page, per_page: 25 } },
  );
  ledgerLines.value = res.data.data;
  ledgerPagination.value = res.data.meta?.pagination ?? null;
}

async function loadReconciliations(): Promise<void> {
  if (!account.value) return;
  const res = await apiClient.get<ApiSuccessResponse<AccountReconciliation[]>>(
    `/financial-accounts/${account.value.id}/reconciliations`,
  );
  reconciliations.value = res.data.data;
}

async function loadAll(): Promise<void> {
  loading.value = true;
  notFound.value = false;
  try {
    account.value = await accountsStore.fetchAccountById(accountId.value);
    await Promise.all([
      accountsStore.fetchAccounts(),
      loadHistory(),
      loadLedgerLines(1),
      loadReconciliations(),
    ]);
  } catch {
    notFound.value = true;
    account.value = null;
  } finally {
    loading.value = false;
  }
}

function openReconcile(recId: number | null = null): void {
  resumeReconId.value = recId;
  reconModalOpen.value = true;
}

function inspectEntry(entryId: number): void {
  inspectedEntryId.value = entryId;
  inspectorOpen.value = true;
}

watch(historyRange, () => {
  void loadHistory();
});

watch(accountId, () => {
  void loadAll();
});

onMounted(() => {
  void loadAll();
});
</script>

<template>
  <AppShell>
    <div
      v-if="loading"
      class="space-y-4"
    >
      <FinSkeleton height="88px" />
      <FinSkeleton height="260px" />
      <FinSkeleton height="260px" />
    </div>

    <FinEmptyState
      v-else-if="notFound || !account"
      icon="zmdi zmdi-alert-circle-o"
      title="Financial account not found"
      description="This account may have been deleted or belongs to another workspace."
    >
      <template #action>
        <FinButton
          variant="primary"
          @click="router.push({ name: 'accounts.index' })"
        >
          Back to Financial Accounts
        </FinButton>
      </template>
    </FinEmptyState>

    <div
      v-else
      class="space-y-6"
    >
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1">
          <button
            type="button"
            class="text-xs text-[var(--fin-text-muted)] hover:underline"
            @click="router.push({ name: 'accounts.index' })"
          >
            ← Back to Financial Accounts
          </button>
          <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-2xl font-semibold tracking-tight text-[var(--fin-text-primary)]">
              {{ account.name }}
            </h1>
            <FinBadge
              :label="account.currency_code"
              tone="transfer"
            />
            <FinBadge
              v-if="account.is_archived"
              label="Archived"
              tone="neutral"
            />
          </div>
          <p class="text-sm text-[var(--fin-text-muted)]">
            <span v-if="account.institution_name">{{ account.institution_name }}</span>
            <span v-if="account.account_number_masked"> · {{ account.account_number_masked }}</span>
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <FinButton
            v-if="!account.is_archived"
            variant="secondary"
            @click="openReconcile(activeInProgressRecon?.id ?? null)"
          >
            {{ activeInProgressRecon ? 'Resume Reconciliation' : 'Reconcile Statement' }}
          </FinButton>
          <FinButton
            v-if="!account.is_archived && accountsStore.activeAccounts.length >= 2"
            variant="secondary"
            @click="transferModalOpen = true"
          >
            Transfer
          </FinButton>
          <FinButton
            variant="primary"
            @click="editModalOpen = true"
          >
            Edit Account
          </FinButton>
        </div>
      </div>

      <!-- Balance & Chart -->
      <FinCard>
        <div class="flex flex-wrap items-center justify-between gap-4 pb-4">
          <div>
            <p class="text-xs uppercase tracking-wider text-[var(--fin-text-muted)]">
              {{ account.account_type === 'credit_card' ? 'Current Debt Balance' : 'Current Balance' }}
            </p>
            <FinMoneyDisplay
              :amount="account.current_balance"
              :currency-code="account.currency_code"
              class="text-3xl font-semibold text-[var(--fin-text-primary)]"
            />
          </div>

          <div class="flex items-center gap-1">
            <FinButton
              v-for="r in (['30d', '90d', '1y'] as const)"
              :key="r"
              :variant="historyRange === r ? 'primary' : 'ghost'"
              size="sm"
              @click="historyRange = r"
            >
              {{ r.toUpperCase() }}
            </FinButton>
          </div>
        </div>

        <FinLineChart
          v-if="history && history.points.length > 0"
          :labels="history.points.map((p) => p.date)"
          :values="history.points.map((p) => p.balance)"
          :currency-code="account.currency_code"
          series-label="Balance"
        />
      </FinCard>

      <!-- Account Ledger Register -->
      <FinCard title="Account Ledger Register">
        <FinDataTable
          :columns="registerColumns"
          :rows="ledgerLines as unknown as Record<string, unknown>[]"
          row-key="journal_line_id"
          :pagination="ledgerPagination"
          empty-title="No ledger postings yet"
          empty-description="Opening balances, transfers, and transactions posted to this account will appear here."
          @page-change="loadLedgerLines"
        >
          <template #cell-description="{ row }">
            <button
              type="button"
              class="text-left hover:underline"
              @click="inspectEntry(Number(row.journal_entry_id))"
            >
              <span class="font-medium text-[var(--fin-text-primary)]">{{ row.description }}</span>
              <span class="ml-2 text-xs text-[var(--fin-text-muted)]">{{ row.entry_number }}</span>
            </button>
          </template>

          <template #cell-signed_delta="{ row }">
            <FinMoneyDisplay
              :amount="String(row.signed_delta)"
              :currency-code="account.currency_code"
              :show-plus-sign="true"
            />
          </template>

          <template #cell-running_balance="{ row }">
            <FinMoneyDisplay
              :amount="String(row.running_balance)"
              :currency-code="account.currency_code"
              class="font-medium"
            />
          </template>

          <template #cell-is_reconciled="{ row }">
            <FinBadge
              :label="row.is_reconciled ? 'Cleared' : 'Uncleared'"
              :tone="row.is_reconciled ? 'income' : 'neutral'"
            />
          </template>
        </FinDataTable>
      </FinCard>

      <!-- Reconciliation History -->
      <FinCard title="Statement Reconciliation History">
        <div
          v-if="reconciliations.length === 0"
          class="py-6 text-center text-sm text-[var(--fin-text-muted)]"
        >
          No statement reconciliations recorded for this account yet.
        </div>
        <div
          v-else
          class="divide-y divide-[var(--fin-border-subtle)]"
        >
          <div
            v-for="rec in reconciliations"
            :key="rec.id"
            class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm"
          >
            <div>
              <p class="font-medium text-[var(--fin-text-primary)]">
                Statement {{ rec.statement_date }}
              </p>
              <p class="text-xs text-[var(--fin-text-muted)]">
                Statement Balance:
                <FinMoneyDisplay
                  :amount="rec.statement_balance"
                  :currency-code="account.currency_code"
                />
              </p>
            </div>
            <div class="flex items-center gap-2">
              <FinBadge
                :label="rec.status"
                :tone="rec.status === 'completed' ? 'income' : rec.status === 'in_progress' ? 'warning' : 'neutral'"
              />
              <FinButton
                v-if="rec.status === 'in_progress'"
                variant="secondary"
                size="sm"
                @click="openReconcile(rec.id)"
              >
                Resume
              </FinButton>
            </div>
          </div>
        </div>
      </FinCard>

      <AccountFormModal
        v-model:open="editModalOpen"
        :account="account"
        @saved="loadAll"
      />

      <AccountTransferModal
        v-model:open="transferModalOpen"
        :default-from-account-id="account.id"
        @transferred="loadAll"
      />

      <ReconciliationWorkbenchModal
        v-model:open="reconModalOpen"
        :account="account"
        :existing-reconciliation-id="resumeReconId"
        @completed="loadAll"
      />

      <LedgerEntryInspectorDrawer
        :open="inspectorOpen"
        :entry-id="inspectedEntryId"
        :base-currency-code="authStore.user?.financial_profile?.base_currency_code ?? 'USD'"
        @close="inspectorOpen = false"
      />
    </div>
  </AppShell>
</template>
