import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import AssetsView from '@/modules/assets/views/AssetsView.vue';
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

describe('AssetsView (FIN-P14-S08)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();

    mockedGet.mockImplementation((url: string) => {
      if (url === '/assets') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 1,
                ledger_account_id: 40,
                category_id: null,
                linked_financial_account_id: null,
                name: '22K Gold Chain',
                asset_type: 'gold_jewellery',
                currency_code: 'LKR',
                acquisition_date: '2025-01-01',
                acquisition_cost: '300000.0000',
                current_valuation: '350000.0000',
                owned_valuation: '350000.0000',
                unrealized_gain_loss: '50000.0000',
                last_valued_at: '2026-01-01',
                ownership_percentage: '100.000',
                depreciation_method: 'none',
                useful_life_months: null,
                salvage_value: '0.0000',
                is_liquid: true,
                pledge_status: 'pledged',
                status: 'active',
                disposed_at: null,
                metadata: null,
                notes: null,
              },
            ],
          },
        });
      }
      if (url === '/net-worth/current') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              as_of_date: '2026-12-15',
              base_currency_code: 'LKR',
              liquid_accounts_base: '100000.0000',
              investments_base: '0.0000',
              physical_assets_base: '350000.0000',
              receivables_base: '0.0000',
              total_assets_base: '450000.0000',
              total_liabilities_base: '150000.0000',
              net_worth_base: '300000.0000',
              liquid_net_worth_base: '-50000.0000',
              debt_to_asset_ratio_percent: '33.33',
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('renders Net Worth KPI strip and asset cards with Pledged badge', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/assets', name: 'assets.index', component: AssetsView },
        { path: '/assets/:id', name: 'assets.detail', component: { template: '<div />' } },
      ],
    });
    await router.push('/assets');
    await router.isReady();

    const wrapper = mount(AssetsView, {
      global: { plugins: [router], stubs: { AppShell: { template: '<div><slot /></div>' }, Teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Assets, Investments & Net Worth');
    expect(wrapper.text()).toContain('22K Gold Chain');
    expect(wrapper.text()).toContain('Pledged');
    expect(wrapper.text()).toContain('33.33%');
  });
});
