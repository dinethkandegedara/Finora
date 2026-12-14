import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import IncomeHubView from '@/modules/income/views/IncomeHubView.vue';
import { apiClient } from '@/services/api/client';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/income', name: 'income.index', component: IncomeHubView },
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/accounts', name: 'accounts.index', component: { template: '<div />' } },
      { path: '/transactions', name: 'transactions.index', component: { template: '<div />' } },
      { path: '/categories', name: 'categories.index', component: { template: '<div />' } },
      { path: '/settings/profile', name: 'settings.profile', component: { template: '<div />' } },
    ],
  });
}

describe('IncomeHubView (FIN-P10-S07)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders KPI strip and income source cards from live API payloads', async () => {
    mockedGet.mockImplementation((url: string) => {
      if (url === '/income-sources') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 1,
                name: 'Primary Salary',
                income_type: 'salary',
                stability_type: 'fixed',
                pay_cadence: 'monthly',
                payer_name: 'FinTech Corp',
                default_currency_code: 'USD',
                default_financial_account_id: 10,
                default_financial_account: { id: 10, name: 'Main Bank', currency_code: 'USD' },
                default_category_id: null,
                default_category: null,
                expected_gross_amount: '5000.0000',
                expected_net_amount: '4200.0000',
                expected_pay_day: 25,
                default_deductions_json: [],
                is_active: true,
                notes: null,
                records_count: 3,
                created_at: '2026-12-01T00:00:00Z',
                updated_at: '2026-12-01T00:00:00Z',
              },
            ],
          },
        });
      }
      if (url === '/income/analytics') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              summary: {
                base_currency_code: 'USD',
                date_from: '2026-01-01',
                date_to: '2026-12-31',
                total_gross_base: '15000.0000',
                total_deductions_base: '2400.0000',
                total_net_base: '12600.0000',
                effective_deduction_rate_percent: '16.00',
                fixed_income_base: '12600.0000',
                variable_income_base: '0.0000',
                fixed_share_percent: '100.00',
                record_count: 3,
              },
              by_source: [],
              by_type: [],
              by_deduction_type: [],
              monthly_trend: [],
            },
          },
        });
      }
      if (url === '/income/forecast') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              base_currency_code: 'USD',
              months_ahead: 6,
              confidence: 'moderate',
              history_months_analyzed: 3,
              coefficient_of_variation: '0.0500',
              stability_score: 'high',
              fixed_vs_variable_ratio: { fixed_percent: '100.00', variable_percent: '0.00' },
              monthly_forecast: [],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    const router = makeRouter();
    await router.push('/income');
    await router.isReady();

    const wrapper = mount(IncomeHubView, {
      global: { plugins: [router], stubs: { teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Period Gross Income');
    expect(wrapper.text()).toContain('Primary Salary');
    expect(wrapper.text()).toContain('FinTech Corp');
    expect(wrapper.text()).toContain('USD 15,000.00');
    expect(wrapper.text()).toContain('USD 12,600.00');
  });

  it('renders empty state when no income sources exist', async () => {
    mockedGet.mockImplementation((url: string) => {
      if (url === '/income/analytics') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              summary: {
                base_currency_code: 'USD',
                date_from: '2026-01-01',
                date_to: '2026-12-31',
                total_gross_base: '0.0000',
                total_deductions_base: '0.0000',
                total_net_base: '0.0000',
                effective_deduction_rate_percent: '0.00',
                fixed_income_base: '0.0000',
                variable_income_base: '0.0000',
                fixed_share_percent: '0.00',
                record_count: 0,
              },
              by_source: [],
              by_type: [],
              by_deduction_type: [],
              monthly_trend: [],
            },
          },
        });
      }
      if (url === '/income/forecast') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              base_currency_code: 'USD',
              months_ahead: 6,
              confidence: 'low_history',
              history_months_analyzed: 0,
              coefficient_of_variation: '0.0000',
              stability_score: 'volatile',
              fixed_vs_variable_ratio: { fixed_percent: '0.00', variable_percent: '0.00' },
              monthly_forecast: [],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    const router = makeRouter();
    await router.push('/income');
    await router.isReady();

    const wrapper = mount(IncomeHubView, {
      global: { plugins: [router], stubs: { teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('No income sources configured yet');
  });
});
