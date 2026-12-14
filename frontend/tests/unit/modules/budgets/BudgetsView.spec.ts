import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import BudgetsView from '@/modules/budgets/views/BudgetsView.vue';
import { apiClient } from '@/services/api/client';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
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
      { path: '/budgets', name: 'budgets.index', component: BudgetsView },
      { path: '/transactions', name: 'transactions.index', component: { template: '<div />' } },
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/accounts', name: 'accounts.index', component: { template: '<div />' } },
      { path: '/income', name: 'income.index', component: { template: '<div />' } },
      { path: '/expenses', name: 'expenses.index', component: { template: '<div />' } },
      { path: '/categories', name: 'categories.index', component: { template: '<div />' } },
      { path: '/settings/profile', name: 'settings.profile', component: { template: '<div />' } },
    ],
  });
}

describe('BudgetsView (FIN-P12-S08)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();

    mockedGet.mockImplementation((url: string) => {
      if (url === '/budgets') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 1,
                name: 'Monthly Plan',
                methodology: 'zero_based',
                cadence: 'monthly',
                cycle_start_day: 1,
                currency_code: 'USD',
                default_rollover_mode: 'carry_positive',
                percentage_rules: null,
                is_active: true,
                is_default: true,
                created_at: null,
                updated_at: null,
              },
            ],
          },
        });
      }
      if (url === '/budgets/1/periods') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 10,
                budget_id: 1,
                period_label: 'December 2026',
                start_date: '2026-12-01',
                end_date: '2026-12-31',
                status: 'active',
                expected_income_amount: '4000.0000',
                closed_at: null,
                allocations: [],
              },
            ],
          },
        });
      }
      if (url === '/budget-periods/10/variance') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              period_id: 10,
              budget_id: 1,
              period_label: 'December 2026',
              start_date: '2026-12-01',
              end_date: '2026-12-31',
              status: 'active',
              currency_code: 'USD',
              total_days: 31,
              days_elapsed: 15,
              days_remaining: 16,
              summary: {
                expected_income_amount: '4000.0000',
                total_planned: '2000.0000',
                total_rollover_in: '100.0000',
                total_effective_budget: '2100.0000',
                total_actual_spent: '950.0000',
                total_remaining: '1150.0000',
                daily_safe_to_spend: '71.8750',
                unbudgeted_spent_total: '75.0000',
              },
              allocations: [
                {
                  allocation_id: 101,
                  category_id: 5,
                  category_name: 'Groceries',
                  icon_key: 'zmdi-shopping-cart',
                  color_token: '#38bdf8',
                  allocation_group: 'needs',
                  label: null,
                  planned_amount: '500.0000',
                  rollover_in_amount: '100.0000',
                  effective_budget: '600.0000',
                  actual_spent: '510.0000',
                  remaining: '90.0000',
                  utilization_percent: '85.00',
                  daily_safe_to_spend: '5.6250',
                  alert_threshold_percent: 80,
                  rollover_mode: 'carry_positive',
                  status: 'warning',
                },
              ],
              unbudgeted_spending: [
                {
                  category_id: 9,
                  category_name: 'Arcade',
                  icon_key: 'zmdi-gamepad',
                  color_token: '#f43f5e',
                  actual_spent: '75.0000',
                },
              ],
            },
          },
        });
      }
      if (url === '/budget-periods/10/strategy-summary') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              period_id: 10,
              methodology: 'zero_based',
              expected_income: '4000.0000',
              total_planned: '2000.0000',
              unassigned_amount: '2000.0000',
              zbb_status: 'under_allocated',
              percentage_rules: null,
              group_breakdown: {},
            },
          },
        });
      }
      if (url === '/budget-periods/10/alerts') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              period_id: 10,
              budget_id: 1,
              period_label: 'December 2026',
              currency_code: 'USD',
              days_elapsed: 15,
              total_days: 31,
              pace_evaluation_active: true,
              alert_counts: { total: 1, exceeded: 0, warning: 1, pace_warning: 0 },
              alerts: [
                {
                  allocation_id: 101,
                  category_id: 5,
                  category_name: 'Groceries',
                  alert_level: 'warning',
                  severity: 'warning',
                  utilization_percent: '85.00',
                  alert_threshold_percent: 80,
                  actual_spent: '510.0000',
                  effective_budget: '600.0000',
                  overrun_amount: '0.0000',
                  projected_end_spend: null,
                  message: 'Groceries is at 85.00% of its budget (threshold 80%).',
                },
              ],
              savings_fulfillment: { planned_total: '0.0000', allocations_count: 0, items: [] },
            },
          },
        });
      }
      if (url === '/budgets/1/envelopes') {
        return Promise.resolve({ data: { success: true, data: [] } });
      }
      if (url === '/budgets/unallocated-funds') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              currency_code: 'USD',
              budgetable_liquid_cash: '5000.0000',
              total_envelopes_funded: '0.0000',
              total_earmarked_goals: '0.0000',
              unallocated_funds: '5000.0000',
              is_over_allocated: false,
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('renders KPI strip, alert banner, variance cards with rollover badge, and unbudgeted spending', async () => {
    const router = makeRouter();
    await router.push('/budgets');
    await router.isReady();

    const wrapper = mount(BudgetsView, {
      global: { plugins: [router], stubs: { AppShell: { template: '<div><slot /></div>' } } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Budgets & Money Allocation');
    expect(wrapper.text()).toContain('1 Active Budget Alert(s)');
    expect(wrapper.text()).toContain('Groceries');
    expect(wrapper.text()).toContain('85.00%');
    expect(wrapper.text()).toContain('Rollover');
    expect(wrapper.text()).toContain('Unbudgeted Spending');
    expect(wrapper.text()).toContain('Arcade');
  });
});
