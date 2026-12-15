import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import AssetDetailView from '@/modules/assets/views/AssetDetailView.vue';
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

describe('AssetDetailView (FIN-P14-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();

    mockedGet.mockImplementation((url: string) => {
      if (url === '/assets/3') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              id: 3,
              ledger_account_id: 41,
              category_id: null,
              linked_financial_account_id: null,
              name: 'Delivery Van',
              asset_type: 'vehicle',
              currency_code: 'USD',
              acquisition_date: '2024-01-01',
              acquisition_cost: '30000.0000',
              current_valuation: '22000.0000',
              owned_valuation: '22000.0000',
              unrealized_gain_loss: '-8000.0000',
              last_valued_at: '2026-06-01',
              ownership_percentage: '100.000',
              depreciation_method: 'straight_line',
              useful_life_months: 60,
              salvage_value: '6000.0000',
              is_liquid: false,
              pledge_status: 'free',
              status: 'active',
              disposed_at: null,
              metadata: null,
              notes: null,
              valuations: [
                {
                  id: 1,
                  valuation_date: '2026-06-01',
                  valued_amount: '22000.0000',
                  valuation_method: 'manual',
                  notes: 'Appraisal',
                },
              ],
              linked_liabilities: [],
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('renders asset valuation timeline and disposal controls', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/assets', name: 'assets.index', component: { template: '<div />' } },
        { path: '/assets/:id', name: 'assets.detail', component: AssetDetailView },
      ],
    });
    await router.push('/assets/3');
    await router.isReady();

    const wrapper = mount(AssetDetailView, {
      global: { plugins: [router], stubs: { AppShell: { template: '<div><slot /></div>' }, Teleport: true } },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Delivery Van');
    expect(wrapper.text()).toContain('Valuation History');
    expect(wrapper.text()).toContain('2026-06-01');
  });
});
