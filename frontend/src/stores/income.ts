import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  ExpectedIncomeItem,
  IncomeAnalyticsPayload,
  IncomeForecastPayload,
  IncomeRecordItem,
  IncomeSourceItem,
} from '@/types/income';

export const useIncomeStore = defineStore('income', () => {
  const sources = ref<IncomeSourceItem[]>([]);
  const records = ref<IncomeRecordItem[]>([]);
  const expectedIncomes = ref<ExpectedIncomeItem[]>([]);
  const analytics = ref<IncomeAnalyticsPayload | null>(null);
  const forecast = ref<IncomeForecastPayload | null>(null);

  const loadingSources = ref(false);
  const loadingRecords = ref(false);
  const loadingExpected = ref(false);
  const loadingAnalytics = ref(false);
  const loadingForecast = ref(false);
  const error = ref<string | null>(null);

  const activeSources = computed(() => sources.value.filter((s) => s.is_active));

  async function fetchSources(): Promise<IncomeSourceItem[]> {
    loadingSources.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<IncomeSourceItem[]>>('/income-sources');
      sources.value = res.data.data;
      return sources.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load income sources.';
      throw err;
    } finally {
      loadingSources.value = false;
    }
  }

  async function createSource(payload: Record<string, unknown>): Promise<IncomeSourceItem> {
    const res = await apiClient.post<ApiSuccessResponse<IncomeSourceItem>>('/income-sources', payload);
    sources.value = [res.data.data, ...sources.value];
    return res.data.data;
  }

  async function updateSource(id: number, payload: Record<string, unknown>): Promise<IncomeSourceItem> {
    const res = await apiClient.patch<ApiSuccessResponse<IncomeSourceItem>>(`/income-sources/${id}`, payload);
    sources.value = sources.value.map((s) => (s.id === id ? res.data.data : s));
    return res.data.data;
  }

  async function deleteOrDeactivateSource(id: number): Promise<'deleted' | 'deactivated'> {
    const res = await apiClient.delete<
      ApiSuccessResponse<{ action: 'deleted' | 'deactivated'; income_source?: IncomeSourceItem }>
    >(`/income-sources/${id}`);

    if (res.data.data.action === 'deactivated' && res.data.data.income_source) {
      sources.value = sources.value.map((s) => (s.id === id ? res.data.data.income_source! : s));
    } else {
      sources.value = sources.value.filter((s) => s.id !== id);
    }
    return res.data.data.action;
  }

  async function fetchRecords(params: Record<string, unknown> = {}): Promise<IncomeRecordItem[]> {
    loadingRecords.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<IncomeRecordItem[]>>('/income-records', { params });
      records.value = res.data.data;
      return records.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load income records.';
      throw err;
    } finally {
      loadingRecords.value = false;
    }
  }

  async function recordIncome(payload: Record<string, unknown>): Promise<IncomeRecordItem> {
    const res = await apiClient.post<ApiSuccessResponse<IncomeRecordItem>>(
      '/income-records',
      payload,
      withIdempotencyKey(),
    );
    records.value = [res.data.data, ...records.value];
    return res.data.data;
  }

  async function voidRecord(id: number, reason?: string): Promise<IncomeRecordItem> {
    const res = await apiClient.post<ApiSuccessResponse<IncomeRecordItem>>(`/income-records/${id}/void`, {
      reason,
    });
    records.value = records.value.map((r) => (r.id === id ? res.data.data : r));
    return res.data.data;
  }

  async function fetchExpectedIncomes(status = 'all'): Promise<ExpectedIncomeItem[]> {
    loadingExpected.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<ExpectedIncomeItem[]>>('/expected-incomes', {
        params: status !== 'all' ? { status } : undefined,
      });
      expectedIncomes.value = res.data.data;
      return expectedIncomes.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load expected incomes.';
      throw err;
    } finally {
      loadingExpected.value = false;
    }
  }

  async function createExpectedIncome(payload: Record<string, unknown>): Promise<ExpectedIncomeItem> {
    const res = await apiClient.post<ApiSuccessResponse<ExpectedIncomeItem>>('/expected-incomes', payload);
    expectedIncomes.value = [res.data.data, ...expectedIncomes.value];
    return res.data.data;
  }

  async function updateExpectedIncome(id: number, payload: Record<string, unknown>): Promise<ExpectedIncomeItem> {
    const res = await apiClient.patch<ApiSuccessResponse<ExpectedIncomeItem>>(`/expected-incomes/${id}`, payload);
    expectedIncomes.value = expectedIncomes.value.map((e) => (e.id === id ? res.data.data : e));
    return res.data.data;
  }

  async function deleteExpectedIncome(id: number): Promise<void> {
    await apiClient.delete(`/expected-incomes/${id}`);
    expectedIncomes.value = expectedIncomes.value.filter((e) => e.id !== id);
  }

  async function receiveExpectedIncome(
    id: number,
    payload: Record<string, unknown>,
  ): Promise<{ expected_income: ExpectedIncomeItem; income_record: IncomeRecordItem }> {
    const res = await apiClient.post<
      ApiSuccessResponse<{ expected_income: ExpectedIncomeItem; income_record: IncomeRecordItem }>
    >(`/expected-incomes/${id}/receive`, payload, withIdempotencyKey());
    expectedIncomes.value = expectedIncomes.value.map((e) =>
      e.id === id ? res.data.data.expected_income : e,
    );
    records.value = [res.data.data.income_record, ...records.value];
    return res.data.data;
  }

  async function matchExpectedRecord(id: number, incomeRecordId: number): Promise<ExpectedIncomeItem> {
    const res = await apiClient.post<ApiSuccessResponse<ExpectedIncomeItem>>(
      `/expected-incomes/${id}/match-record`,
      { income_record_id: incomeRecordId },
    );
    expectedIncomes.value = expectedIncomes.value.map((e) => (e.id === id ? res.data.data : e));
    return res.data.data;
  }

  async function fetchAnalytics(dateFrom?: string, dateTo?: string): Promise<IncomeAnalyticsPayload> {
    loadingAnalytics.value = true;
    try {
      const res = await apiClient.get<ApiSuccessResponse<IncomeAnalyticsPayload>>('/income/analytics', {
        params: {
          ...(dateFrom ? { date_from: dateFrom } : {}),
          ...(dateTo ? { date_to: dateTo } : {}),
        },
      });
      analytics.value = res.data.data;
      return res.data.data;
    } finally {
      loadingAnalytics.value = false;
    }
  }

  async function fetchForecast(months = 6): Promise<IncomeForecastPayload> {
    loadingForecast.value = true;
    try {
      const res = await apiClient.get<ApiSuccessResponse<IncomeForecastPayload>>('/income/forecast', {
        params: { months },
      });
      forecast.value = res.data.data;
      return res.data.data;
    } finally {
      loadingForecast.value = false;
    }
  }

  return {
    sources,
    activeSources,
    records,
    expectedIncomes,
    analytics,
    forecast,
    loadingSources,
    loadingRecords,
    loadingExpected,
    loadingAnalytics,
    loadingForecast,
    error,
    fetchSources,
    createSource,
    updateSource,
    deleteOrDeactivateSource,
    fetchRecords,
    recordIncome,
    voidRecord,
    fetchExpectedIncomes,
    createExpectedIncome,
    updateExpectedIncome,
    deleteExpectedIncome,
    receiveExpectedIncome,
    matchExpectedRecord,
    fetchAnalytics,
    fetchForecast,
  };
});
