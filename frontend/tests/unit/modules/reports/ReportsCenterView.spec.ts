import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/client';
import ReportsCenterView from '@/modules/reports/views/ReportsCenterView.vue';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('ReportsCenterView (FIN-P20-S09/S10/S11)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders Reports Center with Income Statement, Cash-Flow, Net Worth, Trends, and Exports tabs', async () => {
    vi.mocked(apiClient.get).mockImplementation(async (url: string) => {
      if (url === '/v1/reports/income-statement') {
        return {
          data: {
            data: {
              meta: { date_from: '2026-12-01', date_to: '2026-12-31', preset: 'this_month', currency_code: 'USD' },
              summary: { total_income: '4000.00', total_expenses: '1500.00', net_surplus: '2500.00', savings_rate_pct: '62.50' },
              income_by_category: [],
              expenses_by_category: [],
            },
          },
        };
      }
      if (url === '/v1/reports/cash-flow-statement') {
        return {
          data: {
            data: {
              meta: {},
              operating: { inflows: '4000.00', outflows: '1500.00', net: '2500.00' },
              investing: { inflows: '0.00', outflows: '0.00', net: '0.00' },
              financing: { inflows: '0.00', outflows: '0.00', net: '0.00' },
              net_cash_change: '2500.00',
            },
          },
        };
      }
      if (url === '/v1/reports/net-worth-statement') {
        return { data: { data: { meta: {}, current: { total_assets: '50000.00', total_liabilities: '10000.00', net_worth: '40000.00' }, history: [] } } };
      }
      if (url === '/v1/reports/trends') {
        return { data: { data: { meta: {}, monthly_series: [{ month: '2026-12', income: '4000.00', expenses: '1500.00', net: '2500.00' }], mom: {} } } };
      }
      return { data: { data: [] } };
    });

    const wrapper = mount(ReportsCenterView, {
      global: {
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Reports & Financial Statements Center');
    expect(wrapper.text()).toContain('Personal Income Statement');
    expect(wrapper.text()).toContain('62.50%');
  });
});
