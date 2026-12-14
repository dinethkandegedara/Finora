import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import IncomeRecordDrawer from '@/modules/income/components/IncomeRecordDrawer.vue';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useIncomeStore } from '@/stores/income';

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

describe('IncomeRecordDrawer (FIN-P10-S08)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedGet.mockResolvedValue({ data: { success: true, data: [] } });

    const accStore = useAccountsStore();
    accStore.accounts = [
      {
        id: 10,
        ledger_account_id: 101,
        name: 'HNB Savings',
        account_type: 'savings',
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
        name: 'Tech Salary',
        income_type: 'salary',
        stability_type: 'fixed',
        pay_cadence: 'monthly',
        payer_name: 'FinTech Ltd',
        default_currency_code: 'USD',
        default_financial_account_id: 10,
        default_category_id: null,
        default_category: null,
        default_financial_account: { id: 10, name: 'HNB Savings', currency_code: 'USD' },
        expected_gross_amount: '1000.0000',
        expected_net_amount: '800.0000',
        expected_pay_day: 25,
        default_deductions_json: [
          {
            deduction_type: 'tax',
            label: 'Income Tax',
            mode: 'fixed',
            amount: '200.0000',
            expense_category_id: null,
            destination_account_id: null,
          },
        ],
        is_active: true,
        notes: null,
        records_count: 0,
        created_at: '2026-12-01T00:00:00Z',
        updated_at: '2026-12-01T00:00:00Z',
      },
    ];
  });

  it('auto-fills source template deductions, displays live gross-minus-deductions net preview, and posts receipt', async () => {
    mockedPost.mockResolvedValue({
      data: {
        success: true,
        data: {
          id: 55,
          income_source_id: 1,
          income_source: { id: 1, name: 'Tech Salary', income_type: 'salary', stability_type: 'fixed', payer_name: 'FinTech Ltd' },
          transaction_id: 99,
          transaction_status: 'posted',
          journal_entry_id: 77,
          financial_account: { id: 10, name: 'HNB Savings', currency_code: 'USD' },
          expected_income_id: null,
          received_date: '2026-12-15',
          pay_period_start: null,
          pay_period_end: null,
          currency_code: 'USD',
          gross_amount: '1000.0000',
          total_deductions_amount: '200.0000',
          net_amount: '800.0000',
          base_gross_amount: '1000.0000',
          base_net_amount: '800.0000',
          reference_number: null,
          notes: null,
          deductions: [],
          created_at: '2026-12-15T00:00:00Z',
        },
      },
    });

    const wrapper = mount(IncomeRecordDrawer, {
      props: { open: true, preselectedSourceId: 1 },
      global: {
        stubs: {
          teleport: true,
          FinDrawer: { template: '<div><slot /></div>' },
        },
      },
    });
    await flushPromises();

    // Auto-populated Gross = 1000, Tax = 200 -> Net = 800
    const summary = wrapper.find('[data-testid="gross-to-net-summary"]');
    expect(summary.exists()).toBe(true);
    expect(summary.text()).toContain('USD 1,000.00');
    expect(summary.text()).toContain('USD 200.00');
    expect(summary.text()).toContain('USD 800.00');

    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(mockedPost).toHaveBeenCalledWith(
      '/income-records',
      expect.objectContaining({
        income_source_id: 1,
        financial_account_id: 10,
        gross_amount: '1000.0000',
      }),
      expect.anything(),
    );
  });

  it('blocks submission when deductions exceed gross amount', async () => {
    const incomeStore = useIncomeStore();
    incomeStore.sources[0]!.expected_gross_amount = '100.0000';
    incomeStore.sources[0]!.default_deductions_json = [
      {
        deduction_type: 'tax',
        label: 'Huge Tax',
        mode: 'fixed',
        amount: '250.0000',
      },
    ];

    const wrapper = mount(IncomeRecordDrawer, {
      props: { open: true, preselectedSourceId: 1 },
      global: {
        stubs: {
          teleport: true,
          FinDrawer: { template: '<div><slot /></div>' },
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Total deductions exceed gross income amount');
    const submitBtn = wrapper.find('[data-testid="submit-income-record-btn"]');
    expect(submitBtn.attributes('disabled')).toBeDefined();
  });
});
