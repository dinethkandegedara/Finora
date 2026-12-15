import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  AffordabilityPayload,
  CashFlowProjectionPayload,
  DebtPayoffPayload,
  FinancialScenarioItem,
  SafetyMarginPayload,
  ScenarioComparisonPayload,
} from '@/types/planning';

export const usePlanningStore = defineStore('planning', () => {
  const cashFlow = ref<CashFlowProjectionPayload | null>(null);
  const safetyMargin = ref<SafetyMarginPayload | null>(null);
  const debtPayoff = ref<DebtPayoffPayload | null>(null);
  const affordability = ref<AffordabilityPayload | null>(null);
  const scenarios = ref<FinancialScenarioItem[]>([]);
  const comparison = ref<ScenarioComparisonPayload | null>(null);

  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchCashFlow(granularity: 'daily' | 'weekly' | 'monthly' = 'monthly', horizonDays = 90): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<CashFlowProjectionPayload>>('/planning/cash-flow', {
        params: { granularity, horizon_days: horizonDays },
      });
      cashFlow.value = res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load cash flow projection.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchSafetyRules(): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<SafetyMarginPayload>>('/planning/safety-rules');
    safetyMargin.value = res.data.data;
  }

  async function updateSafetyRules(payload: Record<string, unknown>): Promise<void> {
    const res = await apiClient.put<ApiSuccessResponse<SafetyMarginPayload>>('/planning/safety-rules', payload);
    safetyMargin.value = res.data.data;
  }

  async function simulateDebtPayoff(extraMonthlyPayment: string): Promise<void> {
    const res = await apiClient.post<ApiSuccessResponse<DebtPayoffPayload>>('/planning/debt-payoff', {
      extra_monthly_payment: extraMonthlyPayment,
    });
    debtPayoff.value = res.data.data;
  }

  async function analyzeAffordability(payload: Record<string, unknown>): Promise<void> {
    const res = await apiClient.post<ApiSuccessResponse<AffordabilityPayload>>('/planning/affordability', payload);
    affordability.value = res.data.data;
  }

  async function fetchScenarios(): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<FinancialScenarioItem[]>>('/planning/scenarios');
    scenarios.value = res.data.data;
  }

  async function createScenario(payload: Record<string, unknown>): Promise<FinancialScenarioItem> {
    const res = await apiClient.post<ApiSuccessResponse<FinancialScenarioItem>>('/planning/scenarios', payload);
    scenarios.value = [res.data.data, ...scenarios.value];
    return res.data.data;
  }

  async function deleteScenario(id: number): Promise<void> {
    await apiClient.delete(`/planning/scenarios/${id}`);
    scenarios.value = scenarios.value.filter((s) => s.id !== id);
  }

  async function compareScenarios(scenarioIds: number[], horizonDays = 90): Promise<void> {
    const res = await apiClient.post<ApiSuccessResponse<ScenarioComparisonPayload>>('/planning/scenarios/compare', {
      scenario_ids: scenarioIds,
      horizon_days: horizonDays,
    });
    comparison.value = res.data.data;
  }

  return {
    cashFlow,
    safetyMargin,
    debtPayoff,
    affordability,
    scenarios,
    comparison,
    loading,
    error,
    fetchCashFlow,
    fetchSafetyRules,
    updateSafetyRules,
    simulateDebtPayoff,
    analyzeAffordability,
    fetchScenarios,
    createScenario,
    deleteScenario,
    compareScenarios,
  };
});
