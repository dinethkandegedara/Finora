import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import UpcomingObligationsTab from '@/modules/calendar/components/UpcomingObligationsTab.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useCalendarStore } from '@/stores/calendar';

describe('UpcomingObligationsTab (FIN-P15-S09)', () => {
  it('groups overdue items above due-soon items and triggers skip', async () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/calendar', component: { template: '<div />' } }],
    });

    const store = useCalendarStore();
    store.upcomingQueue = {
      days: 30,
      overdue_count: 1,
      upcoming_count: 1,
      overdue: [
        {
          event_key: 'schedule_occurrence:1',
          source_type: 'schedule_occurrence',
          source_id: 1,
          title: 'Overdue Water Bill',
          due_date: '2026-12-01',
          direction: 'outflow',
          expected_amount: '85.0000',
          currency_code: 'USD',
          base_expected_amount: '85.0000',
          status: 'overdue',
          action_url: '/calendar',
          actual_amount: null,
          actual_date: null,
        },
      ],
      upcoming: [
        {
          event_key: 'schedule_occurrence:2',
          source_type: 'schedule_occurrence',
          source_id: 2,
          title: 'Upcoming Rent',
          due_date: '2026-12-25',
          direction: 'outflow',
          expected_amount: '1500.0000',
          currency_code: 'USD',
          base_expected_amount: '1500.0000',
          status: 'upcoming',
          action_url: '/calendar',
          actual_amount: null,
          actual_date: null,
        },
      ],
    };

    const skipSpy = vi.spyOn(store, 'skipOccurrence').mockResolvedValue();
    vi.spyOn(store, 'fetchUpcoming').mockResolvedValue();
    vi.spyOn(useAccountsStore(), 'fetchAccounts').mockResolvedValue([]);

    const wrapper = mount(UpcomingObligationsTab, {
      global: { plugins: [pinia, router] },
    });

    expect(wrapper.text()).toContain('Overdue Attention Needed');
    expect(wrapper.text()).toContain('Overdue Water Bill');
    expect(wrapper.text()).toContain('Upcoming Rent');

    const skipBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Skip');
    expect(skipBtn).toBeDefined();
    await skipBtn!.trigger('click');

    expect(skipSpy).toHaveBeenCalledWith(1, 'Skipped from action queue');
  });
});
