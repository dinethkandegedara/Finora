import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import IncomeForecastTab from '@/modules/income/components/IncomeForecastTab.vue';
import { apiClient } from '@/services/api/client';
import { useIncomeStore } from '@/stores/income';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);

describe('IncomeForecastTab (FIN-P10-S10)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders concentration risk warning, deduction breakdown, stability score, low_history banner, and switches horizon', async () => {
    const store = useIncomeStore();
    store.analytics = {
      summary: {
        base_currency_code: 'USD',
        date_from: '2026-01-01',
        date_to: '2026-12-31',
        total_gross_base: '5000.0000',
        total_deductions_base: '1000.0000',
        total_net_base: '4000.0000',
        effective_deduction_rate_percent: '20.00',
        fixed_income_base: '4000.0000',
        variable_income_base: '0.0000',
        fixed_share_percent: '100.00',
        record_count: 1,
      },
      by_source: [
        {
          income_source_id: 1,
          name: 'Primary Tech Salary',
          income_type: 'salary',
          stability_type: 'fixed',
          gross_base: '5000.0000',
          deductions_base: '1000.0000',
          net_base: '4000.0000',
          share_percent: '100.00',
          record_count: 1,
        },
      ],
      by_type: [],
      by_deduction_type: [
        { deduction_type: 'tax', amount_base: '1000.0000', share_percent: '100.00' },
      ],
      monthly_trend: [
        { month: '2026-12', gross_base: '5000.0000', deductions_base: '1000.0000', net_base: '4000.0000' },
      ],
    };
    store.forecast = {
      base_currency_code: 'USD',
      months_ahead: 6,
      confidence: 'low_history',
      history_months_analyzed: 1,
      coefficient_of_variation: '0.0000',
      stability_score: 'high',
      fixed_vs_variable_ratio: { fixed_percent: '100.00', variable_percent: '0.00' },
      monthly_forecast: [
        {
          month: '2027-01',
          conservative_base: '4000.0000',
          baseline_base: '4000.0000',
          optimistic_base: '4000.0000',
          fixed_share_base: '4000.0000',
          variable_share_base: '0.0000',
        },
      ],
    };

    mockedGet.mockResolvedValue({
      data: { success: true, data: { ...store.forecast, months_ahead: 12 } },
    });

    const wrapper = mount(IncomeForecastTab, {
      global: {
        stubs: {
          FinBarChart: { template: '<div data-testid="bar-chart-stub" />' },
          FinDoughnutChart: { template: '<div data-testid="doughnut-chart-stub" />' },
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Concentration Risk');
    expect(wrapper.text()).toContain('Primary Tech Salary');
    expect(wrapper.text()).toContain('Low History Confidence');
    expect(wrapper.text()).toContain('HIGH');

    await wrapper.find('[data-testid="horizon-12m-btn"]').trigger('click');
    await flushPromises();

    expect(mockedGet).toHaveBeenCalledWith('/income/forecast', { params: { months: 12 } });
  });
});
