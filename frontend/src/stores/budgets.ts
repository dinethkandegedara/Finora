import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  AllocationGroup,
  BudgetAlertsPayload,
  BudgetEnvelopeItem,
  BudgetItem,
  BudgetPeriodItem,
  BudgetStrategySummary,
  BudgetVariancePayload,
  PeriodClosePreviewPayload,
  RolloverMode,
  UnallocatedFundsPayload,
} from '@/types/budgets';

export interface CreateBudgetPayload {
  name: string;
  methodology: BudgetItem['methodology'];
  cadence: BudgetItem['cadence'];
  cycle_start_day?: number;
  currency_code: string;
  default_rollover_mode?: RolloverMode;
  expected_income_amount?: string | null;
  is_default?: boolean;
}

export interface UpsertAllocationInput {
  category_id: number | null;
  allocation_group: AllocationGroup;
  label?: string | null;
  planned_amount: string;
  rollover_mode_override?: RolloverMode | null;
  alert_threshold_percent?: number;
}

export const useBudgetsStore = defineStore('budgets', () => {
  const budgets = ref<BudgetItem[]>([]);
  const selectedBudgetId = ref<number | null>(null);
  const periods = ref<BudgetPeriodItem[]>([]);
  const selectedPeriodId = ref<number | null>(null);
  const variance = ref<BudgetVariancePayload | null>(null);
  const strategy = ref<BudgetStrategySummary | null>(null);
  const alerts = ref<BudgetAlertsPayload | null>(null);
  const envelopes = ref<BudgetEnvelopeItem[]>([]);
  const unallocatedFunds = ref<UnallocatedFundsPayload | null>(null);
  const closePreview = ref<PeriodClosePreviewPayload | null>(null);

  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchBudgets(): Promise<BudgetItem[]> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<BudgetItem[]>>('/budgets');
      budgets.value = res.data.data;
      if (budgets.value.length > 0 && !budgets.value.some((b) => b.id === selectedBudgetId.value)) {
        const def = budgets.value.find((b) => b.is_default) ?? budgets.value[0];
        selectedBudgetId.value = def ? def.id : null;
      } else if (budgets.value.length === 0) {
        selectedBudgetId.value = null;
      }
      return budgets.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load budgets.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function createBudget(payload: CreateBudgetPayload): Promise<BudgetItem> {
    const res = await apiClient.post<ApiSuccessResponse<BudgetItem>>('/budgets', payload);
    const created = res.data.data;
    budgets.value = [created, ...budgets.value];
    selectedBudgetId.value = created.id;
    return created;
  }

  async function fetchPeriods(budgetId: number): Promise<BudgetPeriodItem[]> {
    const res = await apiClient.get<ApiSuccessResponse<BudgetPeriodItem[]>>(`/budgets/${budgetId}/periods`);
    periods.value = res.data.data;
    if (periods.value.length > 0 && !periods.value.some((p) => p.id === selectedPeriodId.value)) {
      const active = periods.value.find((p) => p.status === 'active') ?? periods.value[0];
      selectedPeriodId.value = active ? active.id : null;
    } else if (periods.value.length === 0) {
      selectedPeriodId.value = null;
    }
    return periods.value;
  }

  async function generatePeriod(
    budgetId: number,
    date: string,
    copyFromPrevious = true,
  ): Promise<BudgetPeriodItem> {
    const res = await apiClient.post<ApiSuccessResponse<BudgetPeriodItem>>(
      `/budgets/${budgetId}/periods/generate`,
      { date, copy_from_previous: copyFromPrevious },
    );
    await fetchPeriods(budgetId);
    selectedPeriodId.value = res.data.data.id;
    return res.data.data;
  }

  async function fetchPeriodDetails(periodId: number): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const [varRes, stratRes, alertRes] = await Promise.all([
        apiClient.get<ApiSuccessResponse<BudgetVariancePayload>>(`/budget-periods/${periodId}/variance`),
        apiClient.get<ApiSuccessResponse<BudgetStrategySummary>>(`/budget-periods/${periodId}/strategy-summary`),
        apiClient.get<ApiSuccessResponse<BudgetAlertsPayload>>(`/budget-periods/${periodId}/alerts`),
      ]);
      variance.value = varRes.data.data;
      strategy.value = stratRes.data.data;
      alerts.value = alertRes.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load budget period details.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function upsertAllocations(
    periodId: number,
    allocations: UpsertAllocationInput[],
    expectedIncomeAmount?: string | null,
  ): Promise<BudgetPeriodItem> {
    const res = await apiClient.put<ApiSuccessResponse<BudgetPeriodItem>>(
      `/budget-periods/${periodId}/allocations`,
      {
        ...(expectedIncomeAmount !== undefined ? { expected_income_amount: expectedIncomeAmount } : {}),
        allocations,
      },
    );
    const updated = res.data.data;
    periods.value = periods.value.map((p) => (p.id === updated.id ? updated : p));
    await fetchPeriodDetails(periodId);
    return updated;
  }

  async function autoAssignZbbRemainder(
    periodId: number,
    allocationGroup: AllocationGroup = 'savings',
    label?: string,
  ): Promise<void> {
    const res = await apiClient.post<
      ApiSuccessResponse<{ period: BudgetPeriodItem; strategy: BudgetStrategySummary }>
    >(`/budget-periods/${periodId}/auto-assign-zbb-remainder`, {
      allocation_group: allocationGroup,
      ...(label ? { label } : {}),
    });
    periods.value = periods.value.map((p) => (p.id === res.data.data.period.id ? res.data.data.period : p));
    strategy.value = res.data.data.strategy;
    await fetchPeriodDetails(periodId);
  }

  async function applyPercentageTargets(
    periodId: number,
    percentageRules?: Record<string, string>,
  ): Promise<void> {
    const res = await apiClient.post<
      ApiSuccessResponse<{ period: BudgetPeriodItem; strategy: BudgetStrategySummary }>
    >(`/budget-periods/${periodId}/apply-percentage-targets`, {
      ...(percentageRules ? { percentage_rules: percentageRules } : {}),
    });
    periods.value = periods.value.map((p) => (p.id === res.data.data.period.id ? res.data.data.period : p));
    strategy.value = res.data.data.strategy;
    await fetchPeriodDetails(periodId);
  }

  async function fetchEnvelopes(budgetId: number): Promise<BudgetEnvelopeItem[]> {
    const res = await apiClient.get<ApiSuccessResponse<BudgetEnvelopeItem[]>>(`/budgets/${budgetId}/envelopes`);
    envelopes.value = res.data.data;
    return envelopes.value;
  }

  async function createEnvelope(
    budgetId: number,
    payload: { name: string; category_id?: number | null; target_amount?: string | null },
  ): Promise<BudgetEnvelopeItem> {
    const res = await apiClient.post<ApiSuccessResponse<BudgetEnvelopeItem>>(
      `/budgets/${budgetId}/envelopes`,
      payload,
    );
    await fetchEnvelopes(budgetId);
    return res.data.data;
  }

  async function fundEnvelope(envelopeId: number, amount: string, note?: string): Promise<void> {
    await apiClient.post(`/budget-envelopes/${envelopeId}/fund`, { amount, note });
    if (selectedBudgetId.value !== null) {
      await Promise.all([fetchEnvelopes(selectedBudgetId.value), fetchUnallocatedFunds()]);
    }
  }

  async function releaseEnvelope(envelopeId: number, amount: string, note?: string): Promise<void> {
    await apiClient.post(`/budget-envelopes/${envelopeId}/release`, { amount, note });
    if (selectedBudgetId.value !== null) {
      await Promise.all([fetchEnvelopes(selectedBudgetId.value), fetchUnallocatedFunds()]);
    }
  }

  async function reallocateEnvelopes(
    fromEnvelopeId: number,
    toEnvelopeId: number,
    amount: string,
    note?: string,
  ): Promise<void> {
    await apiClient.post('/budget-envelopes/reallocate', {
      from_envelope_id: fromEnvelopeId,
      to_envelope_id: toEnvelopeId,
      amount,
      note,
    });
    if (selectedBudgetId.value !== null) {
      await fetchEnvelopes(selectedBudgetId.value);
    }
  }

  async function archiveEnvelope(envelopeId: number): Promise<void> {
    await apiClient.delete(`/budget-envelopes/${envelopeId}`);
    if (selectedBudgetId.value !== null) {
      await Promise.all([fetchEnvelopes(selectedBudgetId.value), fetchUnallocatedFunds()]);
    }
  }

  async function fetchUnallocatedFunds(currencyCode?: string): Promise<UnallocatedFundsPayload> {
    const res = await apiClient.get<ApiSuccessResponse<UnallocatedFundsPayload>>('/budgets/unallocated-funds', {
      params: currencyCode ? { currency_code: currencyCode } : undefined,
    });
    unallocatedFunds.value = res.data.data;
    return res.data.data;
  }

  async function fetchClosePreview(periodId: number): Promise<PeriodClosePreviewPayload> {
    const res = await apiClient.get<ApiSuccessResponse<PeriodClosePreviewPayload>>(
      `/budget-periods/${periodId}/preview-close`,
    );
    closePreview.value = res.data.data;
    return res.data.data;
  }

  async function closePeriod(periodId: number, savingsEnvelopeId?: number | null): Promise<void> {
    await apiClient.post(`/budget-periods/${periodId}/close`, {
      ...(savingsEnvelopeId ? { savings_envelope_id: savingsEnvelopeId } : {}),
    });
    if (selectedBudgetId.value !== null) {
      await Promise.all([
        fetchPeriods(selectedBudgetId.value),
        fetchEnvelopes(selectedBudgetId.value),
        fetchUnallocatedFunds(),
      ]);
      if (selectedPeriodId.value !== null) {
        await fetchPeriodDetails(selectedPeriodId.value);
      }
    }
  }

  return {
    budgets,
    selectedBudgetId,
    periods,
    selectedPeriodId,
    variance,
    strategy,
    alerts,
    envelopes,
    unallocatedFunds,
    closePreview,
    loading,
    error,
    fetchBudgets,
    createBudget,
    fetchPeriods,
    generatePeriod,
    fetchPeriodDetails,
    upsertAllocations,
    autoAssignZbbRemainder,
    applyPercentageTargets,
    fetchEnvelopes,
    createEnvelope,
    fundEnvelope,
    releaseEnvelope,
    reallocateEnvelopes,
    archiveEnvelope,
    fetchUnallocatedFunds,
    fetchClosePreview,
    closePeriod,
  };
});
