import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  AssetItem,
  InvestmentHoldingItem,
  NetWorthCurrentPayload,
  NetWorthHistoryPoint,
} from '@/types/assets';

export const useAssetsStore = defineStore('assets', () => {
  const assets = ref<AssetItem[]>([]);
  const activeAsset = ref<AssetItem | null>(null);
  const holdings = ref<InvestmentHoldingItem[]>([]);
  const netWorthCurrent = ref<NetWorthCurrentPayload | null>(null);
  const netWorthHistory = ref<NetWorthHistoryPoint[]>([]);

  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchAssets(): Promise<AssetItem[]> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<AssetItem[]>>('/assets');
      assets.value = res.data.data;
      return assets.value;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load assets.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchAssetDetail(id: number): Promise<AssetItem> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<AssetItem>>(`/assets/${id}`);
      activeAsset.value = res.data.data;
      return res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load asset details.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function createAsset(payload: Record<string, unknown>): Promise<AssetItem> {
    const res = await apiClient.post<ApiSuccessResponse<AssetItem>>(
      '/assets',
      payload,
      withIdempotencyKey(),
    );
    assets.value = [res.data.data, ...assets.value];
    return res.data.data;
  }

  async function recordValuation(
    assetId: number,
    payload: { valuation_date: string; valued_amount: string; notes?: string },
  ): Promise<void> {
    await apiClient.post(`/assets/${assetId}/valuations`, payload);
    await fetchAssetDetail(assetId);
  }

  async function disposeAsset(assetId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/assets/${assetId}/dispose`, payload, withIdempotencyKey());
    await fetchAssetDetail(assetId);
  }

  async function fetchHoldings(): Promise<InvestmentHoldingItem[]> {
    const res = await apiClient.get<ApiSuccessResponse<InvestmentHoldingItem[]>>('/investments');
    holdings.value = res.data.data;
    return holdings.value;
  }

  async function buyInvestment(payload: Record<string, unknown>): Promise<void> {
    await apiClient.post('/investments/buy', payload, withIdempotencyKey());
    await Promise.all([fetchHoldings(), fetchNetWorth()]);
  }

  async function sellInvestment(payload: Record<string, unknown>): Promise<void> {
    await apiClient.post('/investments/sell', payload, withIdempotencyKey());
    await Promise.all([fetchHoldings(), fetchNetWorth()]);
  }

  async function updateHoldingPrice(holdingId: number, unitPrice: string, priceDate: string): Promise<void> {
    await apiClient.post(`/investments/${holdingId}/price`, {
      unit_price: unitPrice,
      price_date: priceDate,
    });
    await Promise.all([fetchHoldings(), fetchNetWorth()]);
  }

  async function fetchNetWorth(): Promise<void> {
    const [curRes, histRes] = await Promise.all([
      apiClient.get<ApiSuccessResponse<NetWorthCurrentPayload>>('/net-worth/current'),
      apiClient.get<ApiSuccessResponse<NetWorthHistoryPoint[]>>('/net-worth/history'),
    ]);
    netWorthCurrent.value = curRes.data.data;
    netWorthHistory.value = histRes.data.data;
  }

  async function captureNetWorthSnapshot(snapshotDate?: string): Promise<void> {
    await apiClient.post('/net-worth/snapshots', snapshotDate ? { snapshot_date: snapshotDate } : {});
    await fetchNetWorth();
  }

  return {
    assets,
    activeAsset,
    holdings,
    netWorthCurrent,
    netWorthHistory,
    loading,
    error,
    fetchAssets,
    fetchAssetDetail,
    createAsset,
    recordValuation,
    disposeAsset,
    fetchHoldings,
    buyInvestment,
    sellInvestment,
    updateHoldingPrice,
    fetchNetWorth,
    captureNetWorthSnapshot,
  };
});
