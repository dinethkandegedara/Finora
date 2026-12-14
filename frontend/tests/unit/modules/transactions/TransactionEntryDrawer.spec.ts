import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import FinSplitBalancer from '@/components/ui/FinSplitBalancer.vue';
import TransactionEntryDrawer from '@/modules/transactions/components/TransactionEntryDrawer.vue';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useCategoriesStore } from '@/stores/categories';
import { useTransactionsStore } from '@/stores/transactions';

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
const mockedPost = vi.mocked(apiClient.post);

describe('FinSplitBalancer & TransactionEntryDrawer', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedGet.mockResolvedValue({ data: { success: true, data: [] } });
  });

  it('computes exact remaining minor units and assigns remainder in one click', async () => {
    const wrapper = mount(FinSplitBalancer, {
      props: {
        targetAmount: '100.00',
        currencyCode: 'USD',
        domainType: 'expense',
        modelValue: [
          { category_id: 1, amount: '60.00', memo: '', tag_ids: [] },
          { category_id: 2, amount: '0.00', memo: '', tag_ids: [] },
        ],
      },
    });

    expect(wrapper.text()).toContain('Unbalanced');
    expect(wrapper.text()).toContain('40.00');

    const remButtons = wrapper.findAll('button').filter((b) => b.text() === '+Rem');
    expect(remButtons.length).toBeGreaterThan(0);
    await remButtons[1]!.trigger('click');

    const emitted = wrapper.emitted('update:modelValue');
    expect(emitted).toBeTruthy();
    const lastRows = emitted![0]![0] as Array<{ amount: string }>;
    expect(lastRows[1]!.amount).toBe('40.00');
  });

  it('shows duplicate warning when pre-submit check finds a probable match', async () => {
    const accStore = useAccountsStore();
    accStore.accounts = [
      {
        id: 1,
        ledger_account_id: 11,
        name: 'Checking',
        account_type: 'bank',
        ledger_account_type: 'asset',
        currency_code: 'USD',
        institution_name: null,
        account_number_masked: null,
        opening_balance: '500.0000',
        opening_balance_date: '2026-12-01',
        current_balance: '500.0000',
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
    ];
    const catStore = useCategoriesStore();
    catStore.flatCategories = [
      {
        id: 5,
        ledger_account_id: 55,
        parent_id: null,
        domain_type: 'expense',
        name: 'Food',
        slug: 'food',
        icon_key: 'zmdi-cutlery',
        color_token: '#f97316',
        description: null,
        depth: 0,
        sort_order: 1,
        is_system: true,
        is_archived: false,
        archived_at: null,
      },
    ];

    const txnStore = useTransactionsStore();
    txnStore.openCreateDrawer();

    mockedGet.mockResolvedValue({ data: { success: true, data: [] } });
    mockedPost.mockImplementation((url: string) => {
      if (url === '/transactions/check-duplicates') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              has_exact_match: true,
              has_probable_match: true,
              matches: [
                {
                  id: 99,
                  match_type: 'exact',
                  transaction_date: '2026-12-14',
                  amount: '25.0000',
                  currency_code: 'USD',
                  description: 'Coffee Shop',
                  payee: null,
                },
              ],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: {} } });
    });

    const wrapper = mount(TransactionEntryDrawer, {
      global: {
        stubs: {
          teleport: true,
          FinDrawer: { template: '<div><slot /></div>' },
        },
      },
    });

    await flushPromises();

    const inputs = wrapper.findAll('input');
    await inputs[0]!.setValue('25.00');
    const descInput = wrapper.find('input[placeholder="e.g., Supermarket Groceries"]');
    await descInput.setValue('Coffee Shop');

    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('Possible Duplicate Transaction Detected');
    expect(wrapper.text()).toContain('Post Anyway');
  });
});
