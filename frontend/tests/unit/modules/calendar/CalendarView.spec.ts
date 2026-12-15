import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import CalendarView from '@/modules/calendar/views/CalendarView.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useCalendarStore } from '@/stores/calendar';

describe('CalendarView (FIN-P15-S07)', () => {
  it('mounts FullCalendar Financial Calendar with KPI strip and source filter toggles', async () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/calendar', name: 'calendar.index', component: CalendarView }],
    });
    await router.push('/calendar');
    await router.isReady();

    const calStore = useCalendarStore();
    const accStore = useAccountsStore();
    vi.spyOn(calStore, 'fetchEvents').mockResolvedValue();
    vi.spyOn(calStore, 'fetchBalanceOverlay').mockResolvedValue();
    vi.spyOn(calStore, 'fetchUpcoming').mockResolvedValue();
    vi.spyOn(calStore, 'fetchSchedules').mockResolvedValue();
    vi.spyOn(accStore, 'fetchAccounts').mockResolvedValue([]);

    calStore.eventsPayload = {
      date_from: '2026-12-01',
      date_to: '2026-12-31',
      base_currency_code: 'USD',
      total_expected_inflows_base: '5000.0000',
      total_expected_outflows_base: '1500.0000',
      net_scheduled_flow_base: '3500.0000',
      overdue_count: 1,
      events: [],
    };

    const wrapper = mount(CalendarView, {
      global: {
        plugins: [pinia, router],
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
          FinFinancialCalendar: { template: '<div data-test="fc-stub">FullCalendar</div>' },
        },
      },
    });

    expect(wrapper.text()).toContain('Recurring Payments & Financial Calendar');
    expect(wrapper.text()).toContain('Scheduled Inflows');
    expect(wrapper.text()).toContain('Subscriptions');
    expect(wrapper.find('[data-test="fc-stub"]').exists()).toBe(true);
  });
});
