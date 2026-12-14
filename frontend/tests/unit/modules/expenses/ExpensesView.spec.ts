import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import ExpensesView from '@/modules/expenses/views/ExpensesView.vue';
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
      { path: '/expenses', name: 'expenses.index', component: ExpensesView },
      { path: '/transactions', name: 'transactions.index', component: { template: '<div />' } },
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/accounts', name: 'accounts.index', component: { template: '<div />' } },
      { path: '/income', name: 'income.index', component: { template: '<div />' } },
      { path: '/categories', name: 'categories.index', component: { template: '<div />' } },
      { path: '/settings/profile', name: 'settings.profile', component: { template: '<div />' } },
    ],
  });
}

describe('ExpensesView (FIN-P11-S07)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();

    mockedGet.mockImplementation((url: string) => {
      if (url === '/expenses/analytics') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              summary: {
                base_currency_code: 'USD',
                date_from: '2026-12-01',
                date_to: '2026-12-31',
                total_net_expense_base: '900.0000',
                daily_burn_rate_base: '30.0000',
                projected_eom_base: '930.0000',
                fixed_share_percent: '40.00',
                essential_share_percent: '75.00',
                essential_base: '675.0000',
                non_essential_base: '225.0000',
              },
              by_nature: [
                { nature: 'fixed', amount_base: '360.0000' },
                { nature: 'variable', amount_base: '315.0000' },
                { nature: 'discretionary', amount_base: '225.0000' },
              ],
              top_categories: [
                {
                  category_id: 42,
                  name: 'Groceries',
                  icon_key: 'zmdi-shopping-cart',
                  color_token: '#34d399',
                  amount_base: '500.0000',
                  share_percent: '55.56',
                },
              ],
              day_of_week: [],
            },
          },
        });
      }
      if (url === '/subscriptions/summary') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              base_currency_code: 'USD',
              active_count: 2,
              monthly_equivalent_base: '25.0000',
              annual_equivalent_base: '300.0000',
              due_next_30_days_count: 1,
              price_hike_count: 0,
            },
          },
        });
      }
      if (url === '/shared-expenses') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              summary: { base_currency_code: 'USD', total_outstanding_base: '0.0000', open_splits_count: 0, by_contact: [] },
              splits: [],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('renders KPI strip, top categories, and drills down into /transactions on category click', async () => {
    const router = makeRouter();
    await router.push('/expenses');
    await router.isReady();

    const wrapper = mount(ExpensesView, {
      global: {
        plugins: [router],
        stubs: {
          teleport: true,
          FinDoughnutChart: { template: '<div data-testid="doughnut-stub" />' },
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Net Personal Spend');
    expect(wrapper.text()).toContain('USD 900.00');
    expect(wrapper.text()).toContain('Groceries');
    expect(wrapper.text()).toContain('75% Essential');

    await wrapper.find('[data-testid="top-cat-row-42"]').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.name).toBe('transactions.index');
    expect(router.currentRoute.value.query.category_id).toBe('42');
  });
});
