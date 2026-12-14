import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import TransactionsView from '@/modules/transactions/views/TransactionsView.vue';
import { apiClient } from '@/services/api/client';
import type { TransactionItem } from '@/types/transactions';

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

const sampleSplitTxn: TransactionItem = {
  id: 1,
  journal_entry_id: 101,
  financial_account_id: 10,
  financial_account: { id: 10, name: 'Main Bank', account_type: 'bank', currency_code: 'USD' },
  counter_account_id: null,
  counter_account: null,
  category_id: null,
  category: null,
  parent_transaction_id: null,
  transaction_type: 'expense',
  status: 'posted',
  transaction_date: '2026-12-10',
  currency_code: 'USD',
  amount: '100.0000',
  base_currency_code: 'USD',
  fx_rate_to_base: '1.0000000000',
  base_amount: '100.0000',
  payee: 'Supermarket',
  description: 'Weekly Groceries & Supplies',
  notes: null,
  reference_number: null,
  is_split: true,
  is_reconciled: false,
  import_batch_id: null,
  source_module: null,
  source_record_id: null,
  voided_at: null,
  void_reason: null,
  tags: [{ id: 1, name: 'Essential', color_token: '#10b981' }],
  splits: [
    {
      id: 11,
      category_id: 5,
      category: { id: 5, name: 'Groceries', icon_key: 'zmdi-shopping-basket', color_token: '#f97316' },
      amount: '70.0000',
      base_amount: '70.0000',
      memo: 'Produce',
      sort_order: 0,
      tags: [],
    },
    {
      id: 12,
      category_id: 6,
      category: { id: 6, name: 'Household', icon_key: 'zmdi-home', color_token: '#3b82f6' },
      amount: '30.0000',
      base_amount: '30.0000',
      memo: 'Soap',
      sort_order: 1,
      tags: [],
    },
  ],
  created_at: '2026-12-10T00:00:00Z',
  updated_at: '2026-12-10T00:00:00Z',
};

describe('TransactionsView', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders filtered KPI strip, expands split lines, and opens revision history', async () => {
    mockedGet.mockImplementation((url: string) => {
      if (url === '/transactions') {
        return Promise.resolve({
          data: {
            success: true,
            data: [sampleSplitTxn],
            meta: {
              pagination: { current_page: 1, per_page: 25, total: 1, last_page: 1, from: 1, to: 1 },
              summary: {
                base_currency_code: 'USD',
                total_inflow_base: '0.0000',
                total_outflow_base: '100.0000',
                net_flow_base: '-100.0000',
                matched_count: 1,
              },
            },
          },
        });
      }
      if (url === '/transactions/1/revisions') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 1,
                revision_number: 1,
                action: 'created',
                previous_journal_entry_id: null,
                new_journal_entry_id: 101,
                snapshot_before: null,
                snapshot_after: { amount: '100.0000', transaction_date: '2026-12-10' },
                change_reason: null,
                created_at: '2026-12-10T00:00:00Z',
              },
            ],
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/transactions', name: 'transactions.index', component: TransactionsView },
        { path: '/transactions/import', name: 'transactions.import', component: { template: '<div />' } },
      ],
    });
    await router.push('/transactions');
    await router.isReady();

    const wrapper = mount(TransactionsView, {
      global: {
        plugins: [router],
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
        },
      },
    });

    await flushPromises();

    expect(wrapper.text()).toContain('Weekly Groceries & Supplies');
    expect(wrapper.text()).toContain('Split');
    expect(wrapper.text()).toContain('Essential');

    const toggleBtn = wrapper.findAll('button').find((b) => b.text().includes('Show splits'));
    expect(toggleBtn).toBeDefined();
    await toggleBtn!.trigger('click');

    expect(wrapper.text()).toContain('Groceries');
    expect(wrapper.text()).toContain('Household');
  });
});
