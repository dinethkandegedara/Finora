import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import GoldPawnVaultTab from '@/modules/liabilities/components/GoldPawnVaultTab.vue';
import RedeemGoldPawnModal from '@/modules/liabilities/components/RedeemGoldPawnModal.vue';
import { apiClient } from '@/services/api/client';
import { useLiabilitiesStore } from '@/stores/liabilities';
import type { GoldPawnPledgeItem } from '@/types/liabilities';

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

const samplePledge: GoldPawnPledgeItem = {
  id: 7,
  liability_id: 30,
  lender_name: 'Peoples Gold Bank',
  branch_name: 'Kandy',
  ticket_number: 'TKT-001',
  pawn_date: '2026-01-01',
  renewal_due_date: null,
  maturity_date: '2026-07-01',
  total_gross_weight_grams: '18.5000',
  total_net_gold_weight_grams: '18.0000',
  assessed_gold_value: null,
  minimum_interest_days: 15,
  redemption_status: 'active',
  redeemed_at: null,
  receipt_reference: null,
  notes: null,
  liability: {
    id: 30,
    currency_code: 'LKR',
    principal_original: '200000.0000',
    principal_outstanding: '200000.0000',
    interest_rate: '18.000000',
    interest_convention: 'custom_tiered',
    last_accrual_date: '2026-01-01',
    status: 'active',
  },
  items: [
    {
      id: 1,
      item_description: '22K Gold Chain',
      quantity: 1,
      karat_purity: '22.00',
      gross_weight_grams: '18.5000',
      stone_deduction_grams: '0.5000',
      net_gold_weight_grams: '18.0000',
      assessed_value: null,
    },
  ],
  renewals: [],
  live_quote: {
    pledge_id: 7,
    currency_code: 'LKR',
    redemption_date: '2026-06-20',
    principal_outstanding: '200000.0000',
    days_elapsed: 5,
    billable_days: 15,
    accrued_interest: '1479.4500',
    unpaid_fees: '0.0000',
    ticket_fee: '250.0000',
    total_redemption_amount: '201729.4500',
    days_until_maturity: 11,
    is_overdue_maturity: false,
  },
};

describe('GoldPawnVaultTab & RedeemGoldPawnModal (FIN-P13-S11)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    mockedGet.mockResolvedValue({
      data: { success: true, data: samplePledge.live_quote },
    });
  });

  it('renders pledged gold items, net grams, and maturity countdown badge', () => {
    const store = useLiabilitiesStore();
    store.goldPawnVault = {
      summary: {
        active_pledges_count: 1,
        total_pledged_net_gold_grams: '18.0000',
        total_pawn_principal_base: '200000.0000',
        total_accrued_interest_base: '1479.4500',
        maturing_within_30_days_count: 1,
      },
      pledges: [samplePledge],
    };

    const wrapper = mount(GoldPawnVaultTab, {
      props: { defaultCurrency: 'LKR' },
      global: { stubs: { Teleport: true } },
    });

    expect(wrapper.text()).toContain('Peoples Gold Bank');
    expect(wrapper.text()).toContain('22K Gold Chain');
    expect(wrapper.text()).toContain('Net 18.00g');
    expect(wrapper.text()).toContain('11d to maturity');
  });

  it('displays minimum-day floor badge on live redemption quote', async () => {
    const wrapper = mount(RedeemGoldPawnModal, {
      props: { open: false, pledge: samplePledge },
      global: { stubs: { Teleport: true } },
    });
    await wrapper.setProps({ open: true });
    await flushPromises();

    expect(wrapper.text()).toContain('Minimum 15-Day Floor Applied');
  });
});
