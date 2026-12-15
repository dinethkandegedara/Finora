import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import CreateLiabilityModal from '@/modules/liabilities/components/CreateLiabilityModal.vue';
import LiabilitiesView from '@/modules/liabilities/views/LiabilitiesView.vue';
import { apiClient } from '@/services/api/client';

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
const mockedPost = vi.mocked(apiClient.post);

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/liabilities', name: 'liabilities.index', component: LiabilitiesView },
      { path: '/liabilities/:id', name: 'liabilities.detail', component: { template: '<div />' } },
      { path: '/', name: 'home', component: { template: '<div />' } },
    ],
  });
}

describe('LiabilitiesView & CreateLiabilityModal (FIN-P13-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();

    mockedGet.mockImplementation((url: string) => {
      if (url === '/liabilities') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 1,
                ledger_account_id: 20,
                name: 'Vehicle Lease',
                liability_type: 'vehicle_lease',
                lender_name: 'ABC Leasing',
                account_reference: null,
                currency_code: 'LKR',
                principal_original: '240000.0000',
                principal_outstanding: '180000.0000',
                accrued_interest_unpaid: '0.0000',
                unpaid_fees: '0.0000',
                interest_convention: 'flat_rate',
                day_count_basis: 'act_365',
                compounding_frequency: 'monthly',
                interest_rate: '10.000000',
                rate_period: 'annual',
                payment_frequency: 'monthly',
                term_periods: 24,
                start_date: '2026-01-01',
                first_payment_date: null,
                maturity_date: '2028-01-01',
                last_accrual_date: '2026-06-01',
                prepayment_mode: 'reduce_term',
                custom_rule_config: null,
                status: 'active',
                notes: null,
              },
            ],
          },
        });
      }
      if (url === '/gold-pawns') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              summary: {
                active_pledges_count: 1,
                total_pledged_net_gold_grams: '18.0000',
                total_pawn_principal_base: '200000.0000',
                total_accrued_interest_base: '3000.0000',
                maturing_within_30_days_count: 0,
              },
              pledges: [],
            },
          },
        });
      }
      if (url === '/debt-receivables') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              summary: { active_count: 1, overdue_count: 0, total_lent: '30000.0000', total_outstanding: '7500.0000' },
              receivables: [],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });

    mockedPost.mockResolvedValue({
      data: {
        success: true,
        data: {
          summary: {
            total_principal: '240000.0000',
            total_interest: '48000.0000',
            total_fees: '0.0000',
            total_payable: '288000.0000',
            periodic_installment: '12000.0000',
            monthly_irr_percent: '1.513084',
            nominal_apr_percent: '18.16',
            effective_apr_percent: '19.75',
          },
          installments: [],
        },
      },
    });
  });

  it('renders KPI strip and debt cards on LiabilitiesView', async () => {
    const router = makeRouter();
    await router.push('/liabilities');
    await router.isReady();

    const wrapper = mount(LiabilitiesView, {
      global: { plugins: [router], stubs: { AppShell: { template: '<div><slot /></div>' } } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Liabilities, Debt & Gold Pawn');
    expect(wrapper.text()).toContain('Vehicle Lease');
    expect(wrapper.text()).toContain('10.00% flat rate');
    expect(wrapper.text()).toContain('25%');
  });

  it('discloses Effective Annual Rate (EAR) on flat-rate schedule preview in CreateLiabilityModal', async () => {
    const wrapper = mount(CreateLiabilityModal, {
      props: { open: true, defaultCurrency: 'LKR' },
      global: { stubs: { Teleport: true } },
    });

    const moneyInputs = wrapper.findAll('input');
    const principalInput = moneyInputs.find((i) => i.attributes('inputmode') === 'decimal');
    expect(principalInput).toBeDefined();
    await principalInput!.setValue('240000');

    const previewBtn = wrapper.findAll('button').find((b) => b.text().includes('Preview Schedule'));
    expect(previewBtn).toBeDefined();
    await previewBtn!.trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('19.75%');
    expect(wrapper.text()).toContain('EAR 19.75%');
  });
});
