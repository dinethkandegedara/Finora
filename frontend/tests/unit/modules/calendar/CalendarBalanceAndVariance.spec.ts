import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import CalendarBalanceStrip from '@/modules/calendar/components/CalendarBalanceStrip.vue';
import ObligationVarianceCard from '@/modules/calendar/components/ObligationVarianceCard.vue';
import { useCalendarStore } from '@/stores/calendar';

describe('CalendarBalanceStrip & ObligationVarianceCard (FIN-P15-S10)', () => {
  it('renders cash shortfall warning banner on negative projected balance date', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useCalendarStore();
    store.balanceOverlay = {
      date_from: '2026-12-01',
      date_to: '2026-12-06',
      base_currency_code: 'USD',
      starting_liquid_balance_base: '1000.0000',
      first_negative_date: '2026-12-05',
      days: [
        {
          date: '2026-12-05',
          opening_base: '1000.0000',
          scheduled_inflows_base: '0.0000',
          scheduled_outflows_base: '1500.0000',
          projected_closing_base: '-500.0000',
          is_negative_balance: true,
        },
      ],
    };

    const wrapper = mount(CalendarBalanceStrip, { global: { plugins: [pinia] } });
    expect(wrapper.text()).toContain('Cash Shortfall Warning');
    expect(wrapper.text()).toContain('2026-12-05');
  });

  it('renders completed obligation expected vs actual variance rows', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useCalendarStore();
    store.eventsPayload = {
      date_from: '2026-12-01',
      date_to: '2026-12-31',
      base_currency_code: 'USD',
      total_expected_inflows_base: '0.0000',
      total_expected_outflows_base: '6000.0000',
      net_scheduled_flow_base: '-6000.0000',
      overdue_count: 0,
      events: [
        {
          event_key: 'schedule_occurrence:1',
          source_type: 'schedule_occurrence',
          source_id: 1,
          title: 'Electricity Bill',
          due_date: '2026-12-01',
          direction: 'outflow',
          expected_amount: '6000.0000',
          currency_code: 'USD',
          base_expected_amount: '6000.0000',
          status: 'completed',
          action_url: '/calendar',
          actual_amount: '6420.0000',
          actual_date: '2026-12-02',
        },
      ],
    };

    const wrapper = mount(ObligationVarianceCard, { global: { plugins: [pinia] } });
    expect(wrapper.text()).toContain('Electricity Bill');
    expect(wrapper.text()).toContain('2026-12-02');
  });
});
