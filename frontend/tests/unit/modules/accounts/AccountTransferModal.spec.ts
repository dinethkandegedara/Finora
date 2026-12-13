import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import AccountTransferModal from '@/modules/accounts/components/AccountTransferModal.vue';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import type { FinancialAccount } from '@/types/accounts';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => ({ ...cfg, headers: { 'Idempotency-Key': 'test-key' } })),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);
const mockedPost = vi.mocked(apiClient.post);

function makeAccount(overrides: Partial<FinancialAccount>): FinancialAccount {
  return {
    id: 1,
    ledger_account_id: 10,
    name: 'Bank',
    account_type: 'bank',
    ledger_account_type: 'asset',
    currency_code: 'USD',
    institution_name: null,
    account_number_masked: null,
    opening_balance: '1000.0000',
    opening_balance_date: '2026-12-01',
    current_balance: '1000.0000',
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
    ...overrides,
  };
}

describe('AccountTransferModal', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('auto-resolves FX rate on cross-currency selection and shows Pay Credit Card Bill badge', async () => {
    const store = useAccountsStore();
    store.accounts = [
      makeAccount({ id: 1, name: 'USD Wallet', currency_code: 'USD', account_type: 'foreign_currency' }),
      makeAccount({ id: 2, name: 'LKR Visa', currency_code: 'LKR', account_type: 'credit_card', ledger_account_type: 'liability' }),
    ];

    mockedGet.mockImplementation((url: string) => {
      if (url === '/exchange-rates/resolve') {
        return Promise.resolve({ data: { success: true, data: { rate: '300.0000000000' } } });
      }
      if (url === '/financial-accounts') {
        return Promise.resolve({ data: { success: true, data: store.accounts } });
      }
      return Promise.resolve({ data: { success: true, data: {} } });
    });
    mockedPost.mockResolvedValue({ data: { success: true, data: {} } });

    const wrapper = mount(AccountTransferModal, {
      props: { open: true },
      global: {
        stubs: {
          teleport: true,
          FinModal: { template: '<div><slot /></div>' },
        },
      },
    });

    await flushPromises();

    expect(wrapper.text()).toContain('Pay Credit Card Bill');
    expect(wrapper.text()).toContain('Cross-Currency Conversion (USD → LKR)');
    expect(mockedGet).toHaveBeenCalledWith(
      '/exchange-rates/resolve',
      expect.objectContaining({
        params: expect.objectContaining({ from: 'USD', to: 'LKR' }),
      }),
    );
  });
});
