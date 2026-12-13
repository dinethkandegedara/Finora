import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import ReconciliationWorkbenchModal from '@/modules/accounts/components/ReconciliationWorkbenchModal.vue';
import AccountDetailView from '@/modules/accounts/views/AccountDetailView.vue';
import { apiClient } from '@/services/api/client';
import type { FinancialAccount } from '@/types/accounts';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => ({ ...cfg, headers: { 'Idempotency-Key': 'recon-key' } })),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);
const mockedPost = vi.mocked(apiClient.post);
const mockedPatch = vi.mocked(apiClient.patch);

const sampleAccount: FinancialAccount = {
  id: 7,
  ledger_account_id: 70,
  name: 'Primary Checking',
  account_type: 'bank',
  ledger_account_type: 'asset',
  currency_code: 'USD',
  institution_name: 'Chase',
  account_number_masked: '**** 4242',
  opening_balance: '1000.0000',
  opening_balance_date: '2026-12-01',
  current_balance: '850.0000',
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
};

describe('AccountDetailView & ReconciliationWorkbenchModal', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders account detail register, balance chart, and reconciliation history', async () => {
    mockedGet.mockImplementation((url: string) => {
      if (url === '/financial-accounts/7') {
        return Promise.resolve({ data: { success: true, data: sampleAccount } });
      }
      if (url === '/financial-accounts') {
        return Promise.resolve({ data: { success: true, data: [sampleAccount] } });
      }
      if (url === '/financial-accounts/7/history') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              currency_code: 'USD',
              range: '30d',
              from_date: '2026-12-01',
              to_date: '2026-12-02',
              points: [
                { date: '2026-12-01', balance: '1000.0000' },
                { date: '2026-12-02', balance: '850.0000' },
              ],
            },
          },
        });
      }
      if (url === '/financial-accounts/7/ledger-lines') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                journal_line_id: 101,
                journal_entry_id: 501,
                entry_number: 'JE-202612-000002',
                entry_date: '2026-12-05',
                description: 'ATM Withdrawal',
                source_type: 'account_transfer',
                memo: null,
                debit_native_amount: '0.0000',
                credit_native_amount: '150.0000',
                signed_delta: '-150.0000',
                running_balance: '850.0000',
                currency_code: 'USD',
                is_reconciled: true,
              },
            ],
            meta: {
              pagination: { current_page: 1, per_page: 25, total: 1, last_page: 1 },
            },
          },
        });
      }
      if (url === '/financial-accounts/7/reconciliations') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 9,
                financial_account_id: 7,
                statement_date: '2026-12-10',
                statement_balance: '850.0000',
                starting_cleared_balance: '0.0000',
                cleared_balance: '850.0000',
                discrepancy: '0.0000',
                status: 'completed',
                adjustment_journal_entry_id: null,
                notes: null,
                completed_at: '2026-12-10T12:00:00Z',
                created_at: '2026-12-10T11:00:00Z',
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
        { path: '/accounts', name: 'accounts.index', component: { template: '<div />' } },
        { path: '/accounts/:id', name: 'accounts.detail', component: AccountDetailView },
      ],
    });
    await router.push('/accounts/7');
    await router.isReady();

    const wrapper = mount(AccountDetailView, {
      global: {
        plugins: [router],
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
          FinLineChart: { template: '<div data-testid="line-chart" />' },
        },
      },
    });

    await flushPromises();

    expect(wrapper.text()).toContain('Primary Checking');
    expect(wrapper.text()).toContain('ATM Withdrawal');
    expect(wrapper.text()).toContain('Cleared');
    expect(wrapper.text()).toContain('Statement 2026-12-10');
    expect(wrapper.find('[data-testid="line-chart"]').exists()).toBe(true);
  });

  it('starts a reconciliation, toggles a cleared line, and finalizes cleanly', async () => {
    mockedPost.mockImplementation((url: string) => {
      if (url === '/financial-accounts/7/reconciliations') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              reconciliation: {
                id: 12,
                financial_account_id: 7,
                statement_date: '2026-12-14',
                statement_balance: '850.0000',
                starting_cleared_balance: '0.0000',
                cleared_balance: '0.0000',
                discrepancy: '850.0000',
                status: 'in_progress',
                adjustment_journal_entry_id: null,
                notes: null,
                completed_at: null,
                created_at: '2026-12-14T00:00:00Z',
              },
              lines: [
                {
                  journal_line_id: 201,
                  journal_entry_id: 601,
                  entry_number: 'JE-202612-000001',
                  entry_date: '2026-12-01',
                  description: 'Opening balance',
                  memo: null,
                  debit_native_amount: '850.0000',
                  credit_native_amount: '0.0000',
                  signed_delta: '850.0000',
                  is_cleared: false,
                },
              ],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: { status: 'completed' } } });
    });

    mockedPatch.mockResolvedValue({
      data: {
        success: true,
        data: {
          reconciliation: {
            id: 12,
            financial_account_id: 7,
            statement_date: '2026-12-14',
            statement_balance: '850.0000',
            starting_cleared_balance: '0.0000',
            cleared_balance: '850.0000',
            discrepancy: '0.0000',
            status: 'in_progress',
            adjustment_journal_entry_id: null,
            notes: null,
            completed_at: null,
            created_at: '2026-12-14T00:00:00Z',
          },
          lines: [
            {
              journal_line_id: 201,
              journal_entry_id: 601,
              entry_number: 'JE-202612-000001',
              entry_date: '2026-12-01',
              description: 'Opening balance',
              memo: null,
              debit_native_amount: '850.0000',
              credit_native_amount: '0.0000',
              signed_delta: '850.0000',
              is_cleared: true,
            },
          ],
        },
      },
    });

    const wrapper = mount(ReconciliationWorkbenchModal, {
      props: { open: true, account: sampleAccount },
      global: {
        stubs: {
          teleport: true,
          FinModal: { template: '<div><slot /></div>' },
        },
      },
    });

    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('Unresolved');
    expect(wrapper.text()).toContain('Opening balance');

    const checkbox = wrapper.find('input[type="checkbox"]');
    await checkbox.trigger('change');
    await flushPromises();

    expect(wrapper.text()).toContain('Balanced');
    expect(mockedPatch).toHaveBeenCalledWith(
      '/financial-accounts/7/reconciliations/12/items',
      { clear_line_ids: [201] },
    );
  });
});
