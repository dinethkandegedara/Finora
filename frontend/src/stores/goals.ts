import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  EmergencyFundReadinessPayload,
  FinancialGoalItem,
  GoalProjectionPayload,
} from '@/types/goals';

export const useGoalsStore = defineStore('goals', () => {
  const goals = ref<FinancialGoalItem[]>([]);
  const activeGoal = ref<FinancialGoalItem | null>(null);
  const emergencyReadiness = ref<EmergencyFundReadinessPayload | null>(null);
  const activeProjection = ref<GoalProjectionPayload | null>(null);

  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchGoals(): Promise<FinancialGoalItem[]> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<FinancialGoalItem[]>>('/goals');
      goals.value = res.data.data;
      return goals.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load goals.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchGoalDetail(id: number): Promise<FinancialGoalItem> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<FinancialGoalItem>>(`/goals/${id}`);
      activeGoal.value = res.data.data;
      return res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load goal details.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchEmergencyReadiness(lookbackMonths = 6): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<EmergencyFundReadinessPayload>>(
      '/goals/emergency-fund/readiness',
      { params: { lookback_months: lookbackMonths } },
    );
    emergencyReadiness.value = res.data.data;
  }

  async function fetchProjection(id: number, simulatedMonthly?: string): Promise<GoalProjectionPayload> {
    const res = await apiClient.get<ApiSuccessResponse<GoalProjectionPayload>>(`/goals/${id}/projection`, {
      params: simulatedMonthly !== undefined ? { simulated_monthly_contribution: simulatedMonthly } : {},
    });
    activeProjection.value = res.data.data;
    return res.data.data;
  }

  async function createGoal(payload: Record<string, unknown>): Promise<FinancialGoalItem> {
    const res = await apiClient.post<ApiSuccessResponse<FinancialGoalItem>>('/goals', payload);
    goals.value = [...goals.value, res.data.data].sort((a, b) => a.priority - b.priority);
    return res.data.data;
  }

  async function contribute(goalId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/goals/${goalId}/contributions`, payload, withIdempotencyKey());
    await Promise.all([fetchGoalDetail(goalId), fetchProjection(goalId)]);
  }

  async function withdraw(goalId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/goals/${goalId}/withdraw`, payload, withIdempotencyKey());
    await Promise.all([fetchGoalDetail(goalId), fetchProjection(goalId)]);
  }

  async function adjustGoal(goalId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/goals/${goalId}/adjust`, payload);
    await Promise.all([fetchGoalDetail(goalId), fetchProjection(goalId)]);
  }

  async function createMilestone(goalId: number, title: string, targetAmount: string): Promise<void> {
    await apiClient.post(`/goals/${goalId}/milestones`, { title, target_amount: targetAmount });
    await fetchGoalDetail(goalId);
  }

  async function deleteMilestone(goalId: number, milestoneId: number): Promise<void> {
    await apiClient.delete(`/goals/${goalId}/milestones/${milestoneId}`);
    await fetchGoalDetail(goalId);
  }

  return {
    goals,
    activeGoal,
    emergencyReadiness,
    activeProjection,
    loading,
    error,
    fetchGoals,
    fetchGoalDetail,
    fetchEmergencyReadiness,
    fetchProjection,
    createGoal,
    contribute,
    withdraw,
    adjustGoal,
    createMilestone,
    deleteMilestone,
  };
});
