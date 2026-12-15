import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  DebtReceivableItem,
  DebtReceivablesPayload,
  GoldPawnPledgeItem,
  GoldPawnRedemptionQuote,
  GoldPawnVaultPayload,
  LiabilityItem,
  SchedulePreviewPayload,
  SettlementQuotePayload,
} from '@/types/liabilities';

export const useLiabilitiesStore = defineStore('liabilities', () => {
  const liabilities = ref<LiabilityItem[]>([]);
  const activeLiability = ref<LiabilityItem | null>(null);
  const goldPawnVault = ref<GoldPawnVaultPayload | null>(null);
  const receivablesPayload = ref<DebtReceivablesPayload | null>(null);

  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchLiabilities(): Promise<LiabilityItem[]> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<LiabilityItem[]>>('/liabilities');
      liabilities.value = res.data.data;
      return liabilities.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load liabilities.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchLiabilityDetail(id: number): Promise<LiabilityItem> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<LiabilityItem>>(`/liabilities/${id}`);
      activeLiability.value = res.data.data;
      return res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load liability details.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function previewSchedule(payload: Record<string, unknown>): Promise<SchedulePreviewPayload> {
    const res = await apiClient.post<ApiSuccessResponse<SchedulePreviewPayload>>(
      '/liabilities/preview-schedule',
      payload,
    );
    return res.data.data;
  }

  async function createLiability(payload: Record<string, unknown>): Promise<LiabilityItem> {
    const res = await apiClient.post<ApiSuccessResponse<LiabilityItem>>(
      '/liabilities',
      payload,
      withIdempotencyKey(),
    );
    liabilities.value = [res.data.data, ...liabilities.value];
    return res.data.data;
  }

  async function recordRepayment(liabilityId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(
      `/liabilities/${liabilityId}/repayments`,
      payload,
      withIdempotencyKey(),
    );
    await fetchLiabilityDetail(liabilityId);
  }

  async function voidRepayment(liabilityId: number, paymentId: number, reason: string): Promise<void> {
    await apiClient.post(`/liabilities/${liabilityId}/payments/${paymentId}/void`, { reason });
    await fetchLiabilityDetail(liabilityId);
  }

  async function recordLateFee(
    liabilityId: number,
    feeAmount: string,
    scheduleId?: number | null,
    notes?: string,
  ): Promise<void> {
    await apiClient.post(`/liabilities/${liabilityId}/late-fees`, {
      fee_amount: feeAmount,
      ...(scheduleId ? { liability_schedule_id: scheduleId } : {}),
      ...(notes ? { notes } : {}),
    });
    await fetchLiabilityDetail(liabilityId);
  }

  async function fetchSettlementQuote(
    liabilityId: number,
    settlementDate: string,
    earlyTerminationFee = '0',
    interestRebate = '0',
  ): Promise<SettlementQuotePayload> {
    const res = await apiClient.get<ApiSuccessResponse<SettlementQuotePayload>>(
      `/liabilities/${liabilityId}/settlement-quote`,
      {
        params: {
          settlement_date: settlementDate,
          early_termination_fee: earlyTerminationFee,
          interest_rebate: interestRebate,
        },
      },
    );
    return res.data.data;
  }

  async function executeEarlySettlement(
    liabilityId: number,
    payload: Record<string, unknown>,
  ): Promise<void> {
    await apiClient.post(`/liabilities/${liabilityId}/settle`, payload, withIdempotencyKey());
    await fetchLiabilityDetail(liabilityId);
  }

  async function fetchGoldPawns(status?: string): Promise<GoldPawnVaultPayload> {
    const res = await apiClient.get<ApiSuccessResponse<GoldPawnVaultPayload>>('/gold-pawns', {
      params: status ? { status } : undefined,
    });
    goldPawnVault.value = res.data.data;
    return res.data.data;
  }

  async function createGoldPawn(payload: Record<string, unknown>): Promise<GoldPawnPledgeItem> {
    const res = await apiClient.post<ApiSuccessResponse<GoldPawnPledgeItem>>(
      '/gold-pawns',
      payload,
      withIdempotencyKey(),
    );
    await fetchGoldPawns();
    return res.data.data;
  }

  async function fetchPawnRedemptionQuote(
    pledgeId: number,
    redemptionDate: string,
  ): Promise<GoldPawnRedemptionQuote> {
    const res = await apiClient.get<ApiSuccessResponse<GoldPawnRedemptionQuote>>(
      `/gold-pawns/${pledgeId}/redemption-quote`,
      { params: { redemption_date: redemptionDate } },
    );
    return res.data.data;
  }

  async function renewGoldPawn(pledgeId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/gold-pawns/${pledgeId}/renew`, payload, withIdempotencyKey());
    await fetchGoldPawns();
  }

  async function redeemGoldPawn(pledgeId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/gold-pawns/${pledgeId}/redeem`, payload, withIdempotencyKey());
    await fetchGoldPawns();
  }

  async function fetchReceivables(status?: string): Promise<DebtReceivablesPayload> {
    const res = await apiClient.get<ApiSuccessResponse<DebtReceivablesPayload>>('/debt-receivables', {
      params: status ? { status } : undefined,
    });
    receivablesPayload.value = res.data.data;
    return res.data.data;
  }

  async function createReceivable(payload: Record<string, unknown>): Promise<DebtReceivableItem> {
    const res = await apiClient.post<ApiSuccessResponse<DebtReceivableItem>>(
      '/debt-receivables',
      payload,
      withIdempotencyKey(),
    );
    await fetchReceivables();
    return res.data.data;
  }

  async function recordReceivableRepayment(
    receivableId: number,
    payload: Record<string, unknown>,
  ): Promise<void> {
    await apiClient.post(
      `/debt-receivables/${receivableId}/repayments`,
      payload,
      withIdempotencyKey(),
    );
    await fetchReceivables();
  }

  async function writeOffReceivable(
    receivableId: number,
    writeOffDate: string,
    reason?: string,
  ): Promise<void> {
    await apiClient.post(`/debt-receivables/${receivableId}/write-off`, {
      write_off_date: writeOffDate,
      ...(reason ? { reason } : {}),
    });
    await fetchReceivables();
  }

  return {
    liabilities,
    activeLiability,
    goldPawnVault,
    receivablesPayload,
    loading,
    error,
    fetchLiabilities,
    fetchLiabilityDetail,
    previewSchedule,
    createLiability,
    recordRepayment,
    voidRepayment,
    recordLateFee,
    fetchSettlementQuote,
    executeEarlySettlement,
    fetchGoldPawns,
    createGoldPawn,
    fetchPawnRedemptionQuote,
    renewGoldPawn,
    redeemGoldPawn,
    fetchReceivables,
    createReceivable,
    recordReceivableRepayment,
    writeOffReceivable,
  };
});
