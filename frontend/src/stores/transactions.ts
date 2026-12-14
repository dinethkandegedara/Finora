import { defineStore } from 'pinia';
import { reactive, ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiPaginationMeta, ApiSuccessResponse } from '@/types/api';
import type {
  TransactionFilterState,
  TransactionItem,
  TransactionSummaryMeta,
} from '@/types/transactions';

function defaultFilters(): TransactionFilterState {
  return {
    date_from: '',
    date_to: '',
    account_id: '',
    category_id: null,
    tag_ids: [],
    transaction_type: '',
    status: 'posted',
    search: '',
    import_batch_id: '',
    sort_by: 'transaction_date',
    sort_dir: 'desc',
    page: 1,
    per_page: 25,
  };
}

export const useTransactionsStore = defineStore('transactions', () => {
  const transactions = ref<TransactionItem[]>([]);
  const pagination = ref<ApiPaginationMeta | null>(null);
  const summary = ref<TransactionSummaryMeta | null>(null);
  const filters = reactive<TransactionFilterState>(defaultFilters());
  const selectedIds = ref<number[]>([]);
  const loading = ref<boolean>(false);
  const error = ref<string | null>(null);

  // Global Quick-Add / Edit Entry Drawer state (shared with AppTopbar in FIN-P09-S11)
  const entryDrawerOpen = ref<boolean>(false);
  const editingTransaction = ref<TransactionItem | null>(null);

  function openCreateDrawer(): void {
    editingTransaction.value = null;
    entryDrawerOpen.value = true;
  }

  function openEditDrawer(txn: TransactionItem): void {
    editingTransaction.value = txn;
    entryDrawerOpen.value = true;
  }

  function buildQueryParams(): Record<string, unknown> {
    const params: Record<string, unknown> = {
      status: filters.status,
      sort_by: filters.sort_by,
      sort_dir: filters.sort_dir,
      page: filters.page,
      per_page: filters.per_page,
    };

    if (filters.date_from) params.date_from = filters.date_from;
    if (filters.date_to) params.date_to = filters.date_to;
    if (filters.account_id) params.account_ids = [Number(filters.account_id)];
    if (filters.category_id !== null) params.category_ids = [filters.category_id];
    if (filters.tag_ids.length > 0) params.tag_ids = filters.tag_ids;
    if (filters.transaction_type) params.types = [filters.transaction_type];
    if (filters.search.trim()) params.search = filters.search.trim();
    if (filters.import_batch_id) params.import_batch_id = Number(filters.import_batch_id);

    return params;
  }

  async function fetchTransactions(): Promise<TransactionItem[]> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<{
        success: true;
        data: TransactionItem[];
        meta?: {
          pagination?: ApiPaginationMeta;
          summary?: TransactionSummaryMeta;
        };
      }>('/transactions', { params: buildQueryParams() });

      transactions.value = res.data.data;
      pagination.value = res.data.meta?.pagination ?? null;
      summary.value = res.data.meta?.summary ?? null;
      selectedIds.value = [];
      return transactions.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load transactions.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function createTransaction(payload: Record<string, unknown>): Promise<TransactionItem> {
    const res = await apiClient.post<ApiSuccessResponse<TransactionItem>>(
      '/transactions',
      payload,
      withIdempotencyKey(),
    );
    await fetchTransactions();
    return res.data.data;
  }

  async function updateTransaction(
    id: number,
    payload: Record<string, unknown>,
  ): Promise<TransactionItem> {
    const res = await apiClient.patch<ApiSuccessResponse<TransactionItem>>(
      `/transactions/${id}`,
      payload,
    );
    await fetchTransactions();
    return res.data.data;
  }

  async function voidTransaction(
    id: number,
    reason: string,
    confirmReconciledOverride = false,
  ): Promise<TransactionItem> {
    const res = await apiClient.post<ApiSuccessResponse<TransactionItem>>(
      `/transactions/${id}/void`,
      { reason, confirm_reconciled_override: confirmReconciledOverride },
    );
    await fetchTransactions();
    return res.data.data;
  }

  async function runBulkAction(payload: Record<string, unknown>): Promise<void> {
    await apiClient.post('/transactions/bulk', payload);
    selectedIds.value = [];
    await fetchTransactions();
  }

  function resetFilters(): void {
    Object.assign(filters, defaultFilters());
  }

  function reset(): void {
    transactions.value = [];
    pagination.value = null;
    summary.value = null;
    selectedIds.value = [];
    loading.value = false;
    error.value = null;
    entryDrawerOpen.value = false;
    editingTransaction.value = null;
    resetFilters();
  }

  return {
    transactions,
    pagination,
    summary,
    filters,
    selectedIds,
    loading,
    error,
    entryDrawerOpen,
    editingTransaction,
    openCreateDrawer,
    openEditDrawer,
    fetchTransactions,
    createTransaction,
    updateTransaction,
    voidTransaction,
    runBulkAction,
    resetFilters,
    reset,
  };
});
