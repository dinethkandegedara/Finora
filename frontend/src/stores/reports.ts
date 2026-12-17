import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type {
  CashFlowStatementPayload,
  ComparativeTrendsPayload,
  FinancialRatiosPayload,
  IncomeStatementPayload,
  NetWorthStatementPayload,
  ReportExportItem,
  SavedReportPresetItem,
} from '@/types/reports';

export const useReportsStore = defineStore('reports', () => {
  const incomeStatement = ref<IncomeStatementPayload | null>(null);
  const cashFlowStatement = ref<CashFlowStatementPayload | null>(null);
  const netWorthStatement = ref<NetWorthStatementPayload | null>(null);
  const financialRatios = ref<FinancialRatiosPayload | null>(null);
  const comparativeTrends = ref<ComparativeTrendsPayload | null>(null);
  const presets = ref<SavedReportPresetItem[]>([]);
  const exportsList = ref<ReportExportItem[]>([]);
  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchDashboardBundle(preset = 'this_month'): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const [incRes, nwRes, ratioRes, trendRes] = await Promise.all([
        apiClient.get<{ data: IncomeStatementPayload }>('/v1/reports/income-statement', { params: { preset } }),
        apiClient.get<{ data: NetWorthStatementPayload }>('/v1/reports/net-worth-statement', { params: { preset } }),
        apiClient.get<{ data: FinancialRatiosPayload }>('/v1/reports/financial-ratios', { params: { preset } }),
        apiClient.get<{ data: ComparativeTrendsPayload }>('/v1/reports/trends', { params: { preset } }),
      ]);
      incomeStatement.value = incRes.data.data;
      netWorthStatement.value = nwRes.data.data;
      financialRatios.value = ratioRes.data.data;
      comparativeTrends.value = trendRes.data.data;
    } catch {
      error.value = 'Unable to load financial dashboard metrics.';
    } finally {
      loading.value = false;
    }
  }

  async function fetchStatementsBundle(params: Record<string, string> = { preset: 'this_month' }): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const [incRes, cfRes, nwRes, ratioRes, trendRes] = await Promise.all([
        apiClient.get<{ data: IncomeStatementPayload }>('/v1/reports/income-statement', { params }),
        apiClient.get<{ data: CashFlowStatementPayload }>('/v1/reports/cash-flow-statement', { params }),
        apiClient.get<{ data: NetWorthStatementPayload }>('/v1/reports/net-worth-statement', { params }),
        apiClient.get<{ data: FinancialRatiosPayload }>('/v1/reports/financial-ratios', { params }),
        apiClient.get<{ data: ComparativeTrendsPayload }>('/v1/reports/trends', { params }),
      ]);
      incomeStatement.value = incRes.data.data;
      cashFlowStatement.value = cfRes.data.data;
      netWorthStatement.value = nwRes.data.data;
      financialRatios.value = ratioRes.data.data;
      comparativeTrends.value = trendRes.data.data;
    } catch {
      error.value = 'Unable to load financial reports.';
    } finally {
      loading.value = false;
    }
  }

  async function fetchPresetsAndExports(): Promise<void> {
    const [pRes, eRes] = await Promise.all([
      apiClient.get<{ data: SavedReportPresetItem[] }>('/v1/reports/presets'),
      apiClient.get<{ data: ReportExportItem[] }>('/v1/reports/exports'),
    ]);
    presets.value = pRes.data.data ?? [];
    exportsList.value = eRes.data.data ?? [];
  }

  async function savePreset(name: string, reportType: string, filters: Record<string, unknown>): Promise<void> {
    const res = await apiClient.post<{ data: SavedReportPresetItem }>('/v1/reports/presets', {
      name,
      report_type: reportType,
      filters_json: filters,
    });
    presets.value.unshift(res.data.data);
  }

  async function deletePreset(id: number): Promise<void> {
    await apiClient.delete(`/v1/reports/presets/${id}`);
    presets.value = presets.value.filter((p) => p.id !== id);
  }

  async function generateExport(reportType: string, format: 'csv' | 'pdf', filters: Record<string, unknown> = {}): Promise<ReportExportItem> {
    const res = await apiClient.post<{ data: ReportExportItem }>('/v1/reports/exports', {
      report_type: reportType,
      format,
      filters,
    });
    exportsList.value.unshift(res.data.data);
    return res.data.data;
  }

  async function downloadExport(exp: ReportExportItem): Promise<void> {
    const res = await apiClient.get(`/v1/reports/exports/${exp.id}/download`, { responseType: 'blob' });
    const url = URL.createObjectURL(new Blob([res.data]));
    const a = document.createElement('a');
    a.href = url;
    a.download = `finora-${exp.report_type}-${exp.id}.${exp.format}`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  }

  return {
    incomeStatement,
    cashFlowStatement,
    netWorthStatement,
    financialRatios,
    comparativeTrends,
    presets,
    exportsList,
    loading,
    error,
    fetchDashboardBundle,
    fetchStatementsBundle,
    fetchPresetsAndExports,
    savePreset,
    deletePreset,
    generateExport,
    downloadExport,
  };
});
