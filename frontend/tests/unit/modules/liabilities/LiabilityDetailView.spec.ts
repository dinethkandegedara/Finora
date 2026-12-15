import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import EarlySettlementModal from '@/modules/liabilities/components/EarlySettlementModal.vue';
import LiabilityDetailView from '@/modules/liabilities/views/LiabilityDetailView.vue';
import { apiClient } from '@/services/api/client';
import type { LiabilityItem } from '@/types/liabilities';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);

const sampleLoan: LiabilityItem = {
  id: 5,
  ledger_account_id: 22,
  name: 'Personal Term Loan',
  liability_type: 'personal_loan',
  lender_name: 'Prime Bank',
  account_reference: null,
  currency_code: 'USD',
  principal_original: '120000.0000',
  principal_outstanding: '110538.1500',
  accrued_interest_unpaid: '0.0000',
  unpaid_fees: '0.0000',
  interest_convention: 'reducing_balance',
  day_count_basis: 'act_365',
  compounding_frequency: 'monthly',
  interest_rate: '12.000000',
  rate_period: 'annual',
  payment_frequency: 'monthly',
  term_periods: 12,
  start_date: '2026-01-01',
  first_payment_date: '2026-02-01',
  maturity_date: '2027-01-01',
  last_accrual_date: '2026-02-01',
  prepayment_mode: 'reduce_term',
  custom_rule_config: null,
  status: 'active',
  notes: null,
  schedules: [
    {
      id: 1,
      installment_number: 1,
      due_date: '2026-02-01',
      opening_principal: '120000.0000',
      scheduled_principal: '9461.8500',
      scheduled_interest: '1200.0000',
      scheduled_fees: '0.0000',
      scheduled_total: '10661.8500',
      closing_principal: '110538.1500',
      paid_amount: '10661.8500',
      status: 'paid',
    },
  ],
  payments: [
    {
      id: 99,
      transaction_id: 500,
      liability_schedule_id: 1,
      payment_date: '2026-02-01',
      payment_type: 'regular',
      total_paid: '10661.8500',
      principal_component: '9461.8500',
      interest_component: '1200.0000',
      fee_component: '0.0000',
      notes: null,
    },
  ],
};

describe('LiabilityDetailView & EarlySettlementModal (FIN-P13-S10)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();

    mockedGet.mockImplementation((url: string) => {
      if (url === '/liabilities/5') {
        return Promise.resolve({ data: { success: true, data: sampleLoan } });
      }
      if (url === '/liabilities/5/settlement-quote') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              liability_id: 5,
              currency_code: 'USD',
              settlement_date: '2026-04-11',
              accrual_days: 69,
              effective_days: 69,
              principal_outstanding: '110538.1500',
              accrued_interest_to_date: '2507.5500',
              interest_rebate: '0.0000',
              net_interest_payable: '2507.5500',
              unpaid_fees: '0.0000',
              early_termination_fee: '0.0000',
              net_settlement_amount: '113045.7000',
              estimated_future_interest_saved: '4234.7100',
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('renders amortization schedule and payment history on LiabilityDetailView', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/liabilities', name: 'liabilities.index', component: { template: '<div />' } },
        { path: '/liabilities/:id', name: 'liabilities.detail', component: LiabilityDetailView },
      ],
    });
    await router.push('/liabilities/5');
    await router.isReady();

    const wrapper = mount(LiabilityDetailView, {
      global: { plugins: [router], stubs: { AppShell: { template: '<div><slot /></div>' }, Teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Personal Term Loan');
    expect(wrapper.text()).toContain('Amortization Schedule (1)');
    expect(wrapper.text()).toContain('2026-02-01');
  });

  it('displays live early settlement payoff quote and interest saved callout', async () => {
    const wrapper = mount(EarlySettlementModal, {
      props: { open: false, liability: sampleLoan },
      global: { stubs: { Teleport: true } },
    });
    await wrapper.setProps({ open: true });
    await flushPromises();

    expect(wrapper.text()).toContain('Estimated Future Interest Saved');
    expect(wrapper.text()).toContain('69d');
  });
});
