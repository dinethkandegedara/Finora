import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/client';
import DashboardView from '@/modules/dashboard/views/DashboardView.vue';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
  },
}));

describe('DashboardView (FIN-P20-S08)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders executive KPI strip and financial health ratios', async () => {
    vi.mocked(apiClient.get).mockImplementation(async (url: string) => {
      if (url === '/v1/reports/income-statement') {
        return {
          data: {
            data: {
              meta: { date_from: '2026-12-01', date_to: '2026-12-31', preset: 'this_month', currency_code: 'USD' },
              summary: { total_income: '5000.00', total_expenses: '2000.00', net_surplus: '3000.00', savings_rate_pct: '60.00' },
              income_by_category: [],
              expenses_by_category: [{ category_id: 1, category_name: 'Groceries', total: '800.00', share_pct: '40.00', count: 5 }],
            },
          },
        };
      }
      if (url === '/v1/reports/net-worth-statement') {
        return { data: { data: { meta: {}, current: { net_worth: '25000.00', liquid_net_worth: '12000.00' }, history: [] } } };
      }
      if (url === '/v1/reports/financial-ratios') {
        return {
          data: {
            data: {
              meta: {},
              health_score: 85,
              health_band: 'strong',
              ratios: { savings_rate_pct: '60.00', debt_to_asset_ratio_pct: '15.00', liquid_runway_months: '6.00', fixed_obligation_ratio_pct: '20.00' },
            },
          },
        };
      }
      return { data: { data: { meta: {}, monthly_series: [], mom: {} } } };
    });

    const wrapper = mount(DashboardView, {
      global: {
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
          RouterLink: { template: '<a><slot /></a>' },
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Executive Financial Dashboard');
    expect(wrapper.text()).toContain('85 / 100');
    expect(wrapper.text()).toContain('Groceries');
  });
});
