import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  ExpenseAnalyticsPayload,
  MerchantItem,
  ReceivablesSummary,
  SharedExpenseSplitItem,
  SpendingLimitItem,
  SubscriptionItem,
  SubscriptionSummary,
  TopMerchantItem,
} from '@/types/expenses';

export const useExpensesStore = defineStore('expenses', () => {
  const analytics = ref<ExpenseAnalyticsPayload | null>(null);
  const subscriptions = ref<SubscriptionItem[]>([]);
  const subscriptionSummary = ref<SubscriptionSummary | null>(null);
  const sharedSplits = ref<SharedExpenseSplitItem[]>([]);
  const receivablesSummary = ref<ReceivablesSummary | null>(null);
  const spendingLimits = ref<SpendingLimitItem[]>([]);
  const merchants = ref<MerchantItem[]>([]);
  const topMerchants = ref<TopMerchantItem[]>([]);

  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchAnalytics(dateFrom?: string, dateTo?: string): Promise<ExpenseAnalyticsPayload> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<ExpenseAnalyticsPayload>>('/expenses/analytics', {
        params: {
          ...(dateFrom ? { date_from: dateFrom } : {}),
          ...(dateTo ? { date_to: dateTo } : {}),
        },
      });
      analytics.value = res.data.data;
      return res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load expense analytics.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchSubscriptions(status = 'all'): Promise<void> {
    const [listRes, sumRes] = await Promise.all([
      apiClient.get<ApiSuccessResponse<SubscriptionItem[]>>('/subscriptions', {
        params: status !== 'all' ? { status } : undefined,
      }),
      apiClient.get<ApiSuccessResponse<SubscriptionSummary>>('/subscriptions/summary'),
    ]);
    subscriptions.value = listRes.data.data;
    subscriptionSummary.value = sumRes.data.data;
  }

  async function createSubscription(payload: Record<string, unknown>): Promise<SubscriptionItem> {
    const res = await apiClient.post<ApiSuccessResponse<SubscriptionItem>>('/subscriptions', payload);
    await fetchSubscriptions();
    return res.data.data;
  }

  async function updateSubscription(id: number, payload: Record<string, unknown>): Promise<SubscriptionItem> {
    const res = await apiClient.patch<ApiSuccessResponse<SubscriptionItem>>(`/subscriptions/${id}`, payload);
    await fetchSubscriptions();
    return res.data.data;
  }

  async function cancelSubscription(id: number): Promise<void> {
    await apiClient.delete(`/subscriptions/${id}`);
    await fetchSubscriptions();
  }

  async function paySubscription(
    id: number,
    payload: Record<string, unknown>,
  ): Promise<{ price_change_detected: boolean; price_delta_percent: string | null }> {
    const res = await apiClient.post<
      ApiSuccessResponse<{
        subscription: SubscriptionItem;
        transaction_id: number;
        price_change_detected: boolean;
        price_delta_percent: string | null;
      }>
    >(`/subscriptions/${id}/pay`, payload, withIdempotencyKey());
    await fetchSubscriptions();
    return {
      price_change_detected: res.data.data.price_change_detected,
      price_delta_percent: res.data.data.price_delta_percent,
    };
  }

  async function fetchSharedExpenses(status = 'all'): Promise<void> {
    const res = await apiClient.get<
      ApiSuccessResponse<{ summary: ReceivablesSummary; splits: SharedExpenseSplitItem[] }>
    >('/shared-expenses', {
      params: status !== 'all' ? { status } : undefined,
    });
    receivablesSummary.value = res.data.data.summary;
    sharedSplits.value = res.data.data.splits;
  }

  async function createSharedExpense(payload: Record<string, unknown>): Promise<void> {
    await apiClient.post('/shared-expenses', payload, withIdempotencyKey());
    await fetchSharedExpenses();
  }

  async function recordReimbursement(payload: Record<string, unknown>): Promise<void> {
    await apiClient.post('/shared-expenses/reimbursements', payload, withIdempotencyKey());
    await fetchSharedExpenses();
  }

  async function forgiveSplit(splitId: number, reason?: string): Promise<void> {
    await apiClient.post(`/shared-expenses/splits/${splitId}/forgive`, { reason });
    await fetchSharedExpenses();
  }

  async function fetchSpendingLimits(): Promise<SpendingLimitItem[]> {
    const res = await apiClient.get<ApiSuccessResponse<SpendingLimitItem[]>>('/spending-limits');
    spendingLimits.value = res.data.data;
    return res.data.data;
  }

  async function createSpendingLimit(payload: Record<string, unknown>): Promise<SpendingLimitItem> {
    const res = await apiClient.post<ApiSuccessResponse<SpendingLimitItem>>('/spending-limits', payload);
    await fetchSpendingLimits();
    return res.data.data;
  }

  async function updateSpendingLimit(id: number, payload: Record<string, unknown>): Promise<SpendingLimitItem> {
    const res = await apiClient.patch<ApiSuccessResponse<SpendingLimitItem>>(`/spending-limits/${id}`, payload);
    await fetchSpendingLimits();
    return res.data.data;
  }

  async function deleteSpendingLimit(id: number): Promise<void> {
    await apiClient.delete(`/spending-limits/${id}`);
    spendingLimits.value = spendingLimits.value.filter((l) => l.id !== id);
  }

  async function fetchMerchants(search = ''): Promise<void> {
    const [listRes, topRes] = await Promise.all([
      apiClient.get<ApiSuccessResponse<MerchantItem[]>>('/merchants', {
        params: search ? { search } : undefined,
      }),
      apiClient.get<ApiSuccessResponse<TopMerchantItem[]>>('/merchants/top', {
        params: { limit: 10 },
      }),
    ]);
    merchants.value = listRes.data.data;
    topMerchants.value = topRes.data.data;
  }

  async function createMerchant(payload: Record<string, unknown>): Promise<void> {
    await apiClient.post('/merchants', payload);
    await fetchMerchants();
  }

  async function mergeMerchants(sourceId: number, targetMerchantId: number): Promise<void> {
    await apiClient.post(`/merchants/${sourceId}/merge`, { target_merchant_id: targetMerchantId });
    await Promise.all([fetchMerchants(), fetchSpendingLimits(), fetchSubscriptions()]);
  }

  async function deleteMerchant(id: number): Promise<void> {
    await apiClient.delete(`/merchants/${id}`);
    merchants.value = merchants.value.filter((m) => m.id !== id);
  }

  return {
    analytics,
    subscriptions,
    subscriptionSummary,
    sharedSplits,
    receivablesSummary,
    spendingLimits,
    merchants,
    topMerchants,
    loading,
    error,
    fetchAnalytics,
    fetchSubscriptions,
    createSubscription,
    updateSubscription,
    cancelSubscription,
    paySubscription,
    fetchSharedExpenses,
    createSharedExpense,
    recordReimbursement,
    forgiveSplit,
    fetchSpendingLimits,
    createSpendingLimit,
    updateSpendingLimit,
    deleteSpendingLimit,
    fetchMerchants,
    createMerchant,
    mergeMerchants,
    deleteMerchant,
  };
});
