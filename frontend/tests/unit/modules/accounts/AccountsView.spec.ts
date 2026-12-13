import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import AccountsView from '@/modules/accounts/views/AccountsView.vue';
import { apiClient } from '@/services/api/client';
import type { AccountSummary, FinancialAccount } from '@/types/accounts';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);

const sampleAccounts: FinancialAccount[] = [
  {
    id: 1,
    ledger_account_id: 11,
    name: 'Main Bank',
    account_type: 'bank',
    ledger_account_type: 'asset',
    currency_code: 'LKR',
    institution_name: 'Commercial Bank',
    account_number_masked: '**** 1234',
    opening_balance: '100000.0000',
    opening_balance_date: '2026-12-01',
    current_balance: '125000.0000',
    include_in_net_worth: true,
    include_in_budget_pool: true,
    is_liquid: true,
    is_archived: false,
    archived_at: null,
    has_ledger_entries: true,
    metadata: null,
    metrics: {},
    color_token: null,
    icon_key: null,
    sort_order: 0,
    created_at: '2026-12-01T00:00:00Z',
    updated_at: '2026-12-01T00:00:00Z',
  },
  {
    id: 2,
    ledger_account_id: 12,
    name: 'Visa Platinum',
    account_type: 'credit_card',
    ledger_account_type: 'liability',
    currency_code: 'LKR',
    institution_name: 'Sampath Bank',
    account_number_masked: '**** 9999',
    opening_balance: '40000.0000',
    opening_balance_date: '2026-12-01',
    current_balance: '40000.0000',
    include_in_net_worth: true,
    include_in_budget_pool: false,
    is_liquid: false,
    is_archived: false,
    archived_at: null,
    has_ledger_entries: true,
    metadata: { credit_limit: '200000.0000' },
    metrics: {
      available_credit: '160000.0000',
      utilization_percent: '20.00',
    },
    color_token: null,
    icon_key: null,
    sort_order: 1,
    created_at: '2026-12-01T00:00:00Z',
    updated_at: '2026-12-01T00:00:00Z',
  },
];

const sampleSummary: AccountSummary = {
  base_currency_code: 'LKR',
  total_liquid_cash_base: '125000.0000',
  total_fixed_deposits_base: '0.0000',
  total_investment_cash_base: '0.0000',
  total_credit_card_debt_base: '40000.0000',
  net_account_position_base: '85000.0000',
  budgetable_liquid_pool_base: '125000.0000',
  by_type: { bank: '125000.0000', credit_card: '40000.0000' },
  by_currency: { LKR: '85000.0000' },
  fx_warnings: [],
};

describe('AccountsView', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders summary metrics, grouped account cards, and credit card utilization', async () => {
    mockedGet.mockImplementation((url: string) => {
      if (url === '/financial-accounts') {
        return Promise.resolve({ data: { success: true, data: sampleAccounts } });
      }
      if (url === '/financial-accounts/summary') {
        return Promise.resolve({ data: { success: true, data: sampleSummary } });
      }
      if (url === '/reference/currencies') {
        return Promise.resolve({
          data: {
            success: true,
            data: [{ code: 'LKR', name: 'Sri Lankan Rupee', symbol: 'Rs', decimal_digits: 2 }],
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/accounts', name: 'accounts.index', component: AccountsView },
        { path: '/accounts/:id', name: 'accounts.detail', component: { template: '<div />' } },
      ],
    });
    await router.push('/accounts');
    await router.isReady();

    const wrapper = mount(AccountsView, {
      global: {
        plugins: [router],
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
        },
      },
    });

    await flushPromises();

    expect(wrapper.text()).toContain('Financial Accounts');
    expect(wrapper.text()).toContain('Main Bank');
    expect(wrapper.text()).toContain('Visa Platinum');
    expect(wrapper.text()).toContain('Utilization 20.00%');
    expect(wrapper.text()).toContain('Bank & Savings Accounts');
    expect(wrapper.text()).toContain('Credit Cards');
  });
});
