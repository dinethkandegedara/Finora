import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import NetWorthStatementTab from '@/modules/assets/components/NetWorthStatementTab.vue';
import { useAssetsStore } from '@/stores/assets';

describe('NetWorthStatementTab (FIN-P14-S11)', () => {
  it('renders deduplicated balance sheet breakdown, history table, and triggers snapshot capture', async () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useAssetsStore();
    store.netWorthCurrent = {
      as_of_date: '2026-12-15',
      base_currency_code: 'USD',
      liquid_accounts_base: '25000.00',
      investments_base: '40000.00',
      physical_assets_base: '100000.00',
      receivables_base: '5000.00',
      total_assets_base: '170000.00',
      total_liabilities_base: '50000.00',
      net_worth_base: '120000.00',
      liquid_net_worth_base: '15000.00',
      debt_to_asset_ratio_percent: '29.41',
    };
    store.netWorthHistory = [
      {
        snapshot_date: '2026-11-30',
        base_currency_code: 'USD',
        total_assets_base: '165000.00',
        total_liabilities_base: '52000.00',
        net_worth_base: '113000.00',
        liquid_net_worth_base: '12000.00',
      },
    ];
    const captureSpy = vi.spyOn(store, 'captureNetWorthSnapshot').mockResolvedValue();

    const wrapper = mount(NetWorthStatementTab, {
      props: { defaultCurrency: 'USD' },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('Executive Net Worth Statement');
    expect(wrapper.text()).toContain('29.41%');
    expect(wrapper.text()).toContain('2026-11-30');

    const captureBtn = wrapper
      .findAll('button')
      .find((b) => b.text().includes("Capture Today's Snapshot"));
    expect(captureBtn).toBeDefined();
    await captureBtn!.trigger('click');

    expect(captureSpy).toHaveBeenCalledTimes(1);
  });
});
