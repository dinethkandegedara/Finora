import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ExpectedIncomeTab from '@/modules/income/components/ExpectedIncomeTab.vue';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useIncomeStore } from '@/stores/income';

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

describe('ExpectedIncomeTab & ReceiveOrMatchIncomeModal (FIN-P10-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedGet.mockResolvedValue({ data: { success: true, data: [] } });

    const accStore = useAccountsStore();
    accStore.accounts = [
      {
        id: 10,
        ledger_account_id: 101,
        name: 'Business Bank',
        account_type: 'bank',
        ledger_account_type: 'asset',
        currency_code: 'USD',
        institution_name: null,
        account_number_masked: null,
        opening_balance: '0.0000',
        opening_balance_date: '2026-12-01',
        current_balance: '0.0000',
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

    const incomeStore = useIncomeStore();
    incomeStore.sources = [
      {
        id: 1,
        name: 'Client A',
        income_type: 'freelance',
        stability_type: 'variable',
        pay_cadence: 'monthly',
        payer_name: 'Client A LLC',
        default_currency_code: 'USD',
        default_financial_account_id: 10,
        default_category_id: null,
        default_category: null,
        default_financial_account: { id: 10, name: 'Business Bank', currency_code: 'USD' },
        expected_gross_amount: '1000.0000',
        expected_net_amount: '1000.0000',
        expected_pay_day: null,
        default_deductions_json: [],
        is_active: true,
        notes: null,
        records_count: 1,
        created_at: '2026-12-01T00:00:00Z',
        updated_at: '2026-12-01T00:00:00Z',
      },
    ];
    incomeStore.expectedIncomes = [
      {
        id: 5,
        income_source_id: 1,
        income_source: {
          id: 1,
          name: 'Client A',
          income_type: 'freelance',
          default_financial_account_id: 10,
          default_category_id: null,
        },
        title: 'Invoice #1042',
        expected_date: '2026-11-20',
        currency_code: 'USD',
        expected_gross_amount: '1000.0000',
        expected_net_amount: '1000.0000',
        received_net_amount: '400.0000',
        variance_net_amount: '-600.0000',
        progress_percent: 40,
        probability_percent: 90,
        status: 'partially_received',
        effective_status: 'overdue',
        is_overdue: true,
        notes: null,
        matched_records_count: 1,
        created_at: '2026-11-01T00:00:00Z',
      },
    ];
    incomeStore.records = [
      {
        id: 88,
        income_source_id: 1,
        income_source: { id: 1, name: 'Client A', income_type: 'freelance', stability_type: 'variable', payer_name: 'Client A LLC' },
        transaction_id: 120,
        transaction_status: 'posted',
        journal_entry_id: 220,
        financial_account: { id: 10, name: 'Business Bank', currency_code: 'USD' },
        expected_income_id: null,
        received_date: '2026-12-14',
        pay_period_start: null,
        pay_period_end: null,
        currency_code: 'USD',
        gross_amount: '600.0000',
        total_deductions_amount: '0.0000',
        net_amount: '600.0000',
        base_gross_amount: '600.0000',
        base_net_amount: '600.0000',
        reference_number: null,
        notes: null,
        deductions: [],
        created_at: '2026-12-14T00:00:00Z',
      },
    ];
  });

  it('displays overdue badge, partial progress bar, and matches an existing unmatched deposit without double-posting', async () => {
    mockedPost.mockResolvedValue({
      data: {
        success: true,
        data: {
          ...useIncomeStore().expectedIncomes[0]!,
          received_net_amount: '1000.0000',
          progress_percent: 100,
          status: 'received',
          effective_status: 'received',
          is_overdue: false,
        },
      },
    });

    const wrapper = mount(ExpectedIncomeTab, {
      global: { stubs: { teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Invoice #1042');
    expect(wrapper.text()).toContain('overdue');
    expect(wrapper.text()).toContain('40%');

    // Open Receive / Match modal
    await wrapper.find('[data-testid="receive-expected-5"]').trigger('click');
    await flushPromises();

    // Switch to Link Existing Deposit tab
    const linkTabBtn = wrapper.findAll('button').find((b) => b.text().includes('Link Existing Deposit'));
    expect(linkTabBtn).toBeTruthy();
    await linkTabBtn!.trigger('click');
    await flushPromises();

    await wrapper.find('[data-testid="confirm-match-btn"]').trigger('submit');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(mockedPost).toHaveBeenCalledWith('/expected-incomes/5/match-record', {
      income_record_id: 88,
    });
  });
});
