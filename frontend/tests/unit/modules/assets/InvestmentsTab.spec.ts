import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import InvestmentsTab from '@/modules/assets/components/InvestmentsTab.vue';
import { useAssetsStore } from '@/stores/assets';

describe('InvestmentsTab (FIN-P14-S10)', () => {
  it('renders investment holdings, unrealized return, and expands purchase lots', async () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useAssetsStore();
    store.holdings = [
      {
        id: 1,
        asset_id: 10,
        name: 'Apple Inc.',
        asset_type: 'stock',
        currency_code: 'USD',
        ticker_symbol: 'AAPL',
        exchange_name: 'NASDAQ',
        cost_basis_method: 'fifo',
        total_quantity: '10',
        average_unit_cost: '150.00',
        latest_unit_price: '180.00',
        cost_basis: '1500.00',
        market_value: '1800.00',
        unrealized_gain_loss: '300.00',
        unrealized_return_percent: '20.00',
        lots: [
          {
            id: 101,
            lot_date: '2026-01-15',
            quantity: '10',
            remaining_quantity: '10',
            unit_cost: '150.00',
            fees_amount: '0.00',
          },
        ],
      },
    ];
    vi.spyOn(store, 'buyInvestment').mockResolvedValue();

    const wrapper = mount(InvestmentsTab, {
      props: { defaultCurrency: 'USD' },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('Apple Inc.');
    expect(wrapper.text()).toContain('AAPL');
    expect(wrapper.text()).toContain('20.00%');

    const lotsBtn = wrapper.findAll('button').find((b) => b.text().includes('Lots (1)'));
    expect(lotsBtn).toBeDefined();
    await lotsBtn!.trigger('click');

    expect(wrapper.text()).toContain('2026-01-15');
    expect(wrapper.text()).toContain('150.00 USD');
  });
});
