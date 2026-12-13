import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  AccountSummary,
  CreateAccountPayload,
  FinancialAccount,
  TransferPayload,
  UpdateAccountPayload,
} from '@/types/accounts';

export const useAccountsStore = defineStore('accounts', () => {
  const accounts = ref<FinancialAccount[]>([]);
  const summary = ref<AccountSummary | null>(null);
  const loading = ref<boolean>(false);
  const summaryLoading = ref<boolean>(false);
  const error = ref<string | null>(null);
  const includeArchived = ref<boolean>(false);

  const activeAccounts = computed<FinancialAccount[]>(() =>
    accounts.value.filter((a) => !a.is_archived),
  );

  async function fetchAccounts(showArchived?: boolean): Promise<FinancialAccount[]> {
    if (typeof showArchived === 'boolean') {
      includeArchived.value = showArchived;
    }

    loading.value = true;
    error.value = null;
    try {
      const response = await apiClient.get<ApiSuccessResponse<FinancialAccount[]>>(
        '/financial-accounts',
        {
          params: includeArchived.value ? { include_archived: 1 } : undefined,
        },
      );
      accounts.value = response.data.data;
      return accounts.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load financial accounts.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchSummary(): Promise<AccountSummary> {
    summaryLoading.value = true;
    try {
      const response = await apiClient.get<ApiSuccessResponse<AccountSummary>>(
        '/financial-accounts/summary',
      );
      const data = response.data.data;
      summary.value = data;
      return data;
    } finally {
      summaryLoading.value = false;
    }
  }

  async function fetchAccountById(id: number): Promise<FinancialAccount> {
    const response = await apiClient.get<ApiSuccessResponse<FinancialAccount>>(
      `/financial-accounts/${id}`,
    );
    const updated = response.data.data;
    const idx = accounts.value.findIndex((a) => a.id === updated.id);
    if (idx >= 0) {
      accounts.value[idx] = updated;
    }
    return updated;
  }

  async function createAccount(payload: CreateAccountPayload): Promise<FinancialAccount> {
    const response = await apiClient.post<ApiSuccessResponse<FinancialAccount>>(
      '/financial-accounts',
      payload,
      withIdempotencyKey(),
    );
    await Promise.all([fetchAccounts(), fetchSummary()]);
    return response.data.data;
  }

  async function updateAccount(id: number, payload: UpdateAccountPayload): Promise<FinancialAccount> {
    const response = await apiClient.patch<ApiSuccessResponse<FinancialAccount>>(
      `/financial-accounts/${id}`,
      payload,
    );
    await Promise.all([fetchAccounts(), fetchSummary()]);
    return response.data.data;
  }

  async function archiveAccount(
    id: number,
    forceWithNonZeroBalance = false,
  ): Promise<FinancialAccount> {
    const response = await apiClient.post<ApiSuccessResponse<FinancialAccount>>(
      `/financial-accounts/${id}/archive`,
      { force_archive_with_nonzero_balance: forceWithNonZeroBalance },
    );
    await Promise.all([fetchAccounts(), fetchSummary()]);
    return response.data.data;
  }

  async function unarchiveAccount(id: number): Promise<FinancialAccount> {
    const response = await apiClient.post<ApiSuccessResponse<FinancialAccount>>(
      `/financial-accounts/${id}/unarchive`,
    );
    await Promise.all([fetchAccounts(), fetchSummary()]);
    return response.data.data;
  }

  async function transferFunds(payload: TransferPayload): Promise<void> {
    await apiClient.post(
      '/financial-accounts/transfers',
      payload,
      withIdempotencyKey(),
    );
    await Promise.all([fetchAccounts(), fetchSummary()]);
  }

  function reset(): void {
    accounts.value = [];
    summary.value = null;
    loading.value = false;
    summaryLoading.value = false;
    error.value = null;
    includeArchived.value = false;
  }

  return {
    accounts,
    activeAccounts,
    summary,
    loading,
    summaryLoading,
    error,
    includeArchived,
    fetchAccounts,
    fetchSummary,
    fetchAccountById,
    createAccount,
    updateAccount,
    archiveAccount,
    unarchiveAccount,
    transferFunds,
    reset,
  };
});
