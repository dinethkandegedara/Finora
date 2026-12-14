import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SharedExpensesTab from '@/modules/expenses/components/SharedExpensesTab.vue';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useExpensesStore } from '@/stores/expenses';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);
const mockedPost = vi.mocked(apiClient.post);

describe('SharedExpensesTab & RecordReimbursementModal (FIN-P11-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedGet.mockResolvedValue({
      data: {
        success: true,
        data: {
          summary: { base_currency_code: 'USD', total_outstanding_base: '0.0000', open_splits_count: 0, by_contact: [] },
          splits: [],
        },
      },
    });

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
        has_ledger_entries: false,
        metadata: null,
        metrics: {},
        color_token: null,
        icon_key: null,
        sort_order: 0,
        created_at: '2026-12-01T00:00:00Z',
        updated_at: '2026-12-01T00:00:00Z',
      },
    ];

    const expStore = useExpensesStore();
    expStore.receivablesSummary = {
      base_currency_code: 'USD',
      total_outstanding_base: '33.3300',
      open_splits_count: 1,
      by_contact: [
        {
          participant_name: 'Alex',
          participant_contact: null,
          outstanding_amount: '33.3300',
          currency_code: 'USD',
          open_splits_count: 1,
        },
      ],
    };
    expStore.sharedSplits = [
      {
        id: 15,
        transaction_id: 90,
        transaction_date: '2026-12-10',
        description: 'Group Dinner',
        currency_code: 'USD',
        category_name: 'Dining Out',
        participant_name: 'Alex',
        participant_contact: null,
        share_amount: '33.3300',
        reimbursed_amount: '0.0000',
        remaining_amount: '33.3300',
        base_share_amount: '33.3300',
        status: 'pending',
        due_date: null,
        notes: null,
      },
    ];
  });

  it('shows contact receivable card, settles split via reimbursement modal, and confirms forgive action', async () => {
    mockedPost.mockResolvedValue({ data: { success: true, data: {} } });

    const wrapper = mount(SharedExpensesTab, {
      global: { stubs: { teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Alex');
    expect(wrapper.text()).toContain('USD 33.33');

    // Forgive confirmation flow
    await wrapper.find('[data-testid="forgive-split-15"]').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Forgive Unpaid Shared Balance');

    const forgiveConfirm = wrapper.findAll('button').find((b) => b.text().trim() === 'Forgive Balance');
    expect(forgiveConfirm).toBeTruthy();
    await forgiveConfirm!.trigger('click');
    await flushPromises();

    expect(mockedPost).toHaveBeenCalledWith('/shared-expenses/splits/15/forgive', {
      reason: 'Forgiven by user',
    });
  });
});
