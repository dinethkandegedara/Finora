import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import SubscriptionsTab from '@/modules/expenses/components/SubscriptionsTab.vue';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useExpensesStore } from '@/stores/expenses';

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
const mockedPost = vi.mocked(apiClient.post);

describe('SubscriptionsTab & PaySubscriptionModal (FIN-P11-S08)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedGet.mockResolvedValue({ data: { success: true, data: [] } });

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
    expStore.subscriptionSummary = {
      base_currency_code: 'USD',
      active_count: 1,
      monthly_equivalent_base: '12.0000',
      annual_equivalent_base: '144.0000',
      due_next_30_days_count: 1,
      price_hike_count: 1,
    };
    expStore.subscriptions = [
      {
        id: 7,
        name: 'Music Stream',
        merchant_id: null,
        merchant: null,
        category_id: 5,
        category: { id: 5, name: 'Entertainment', icon_key: 'zmdi-tv', color_token: '#a78bfa' },
        financial_account_id: 1,
        financial_account: { id: 1, name: 'Checking', currency_code: 'USD' },
        billing_cycle: 'monthly',
        amount: '12.0000',
        previous_amount: '10.0000',
        price_hiked: true,
        monthly_equivalent: '12.0000',
        annual_equivalent: '144.0000',
        currency_code: 'USD',
        start_date: '2026-01-01',
        next_billing_date: '2026-12-20',
        trial_ends_at: null,
        cancel_reminder_days: 3,
        status: 'active',
        auto_renew: true,
        notes: null,
      },
    ];
  });

  it('displays run-rate summary, Price Hike badge, and posts payment via PaySubscriptionModal', async () => {
    mockedPost.mockResolvedValue({
      data: {
        success: true,
        data: {
          subscription: useExpensesStore().subscriptions[0],
          transaction_id: 44,
          price_change_detected: false,
          price_delta_percent: null,
        },
      },
    });

    const wrapper = mount(SubscriptionsTab, {
      global: { stubs: { teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('USD 144.00');
    expect(wrapper.text()).toContain('Music Stream');
    expect(wrapper.text()).toContain('Price Hike');

    await wrapper.find('[data-testid="pay-sub-7"]').trigger('click');
    await flushPromises();
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(mockedPost).toHaveBeenCalledWith(
      '/subscriptions/7/pay',
      expect.objectContaining({ financial_account_id: 1, amount: '12.0000' }),
      expect.anything(),
    );
  });
});
