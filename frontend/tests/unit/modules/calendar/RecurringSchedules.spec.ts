import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import FinRecurrencePicker from '@/modules/calendar/components/FinRecurrencePicker.vue';
import RecurringSchedulesTab from '@/modules/calendar/components/RecurringSchedulesTab.vue';
import { useCalendarStore } from '@/stores/calendar';

describe('FinRecurrencePicker & RecurringSchedulesTab (FIN-P15-S08)', () => {
  it('renders plain-English recurrence summary with weekend shift rule', () => {
    const wrapper = mount(FinRecurrencePicker, {
      props: {
        modelValue: {
          recurrence_frequency: 'monthly',
          interval_count: 1,
          day_of_month: 25,
          weekend_shift_rule: 'previous_business_day',
          end_date: '',
        },
      },
    });

    expect(wrapper.text()).toContain('Monthly on day 25, shifting to Friday if weekend');
  });

  it('displays active schedules and prospective edit guard notice', async () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useCalendarStore();
    store.schedules = [
      {
        id: 1,
        title: 'Apartment Rent',
        schedule_type: 'rent',
        direction: 'outflow',
        auto_post_mode: 'manual_confirm',
        reminder_days_before: 3,
        status: 'active',
        notes: null,
        latest_version: {
          id: 10,
          version_number: 1,
          effective_from_date: '2026-12-01',
          effective_to_date: null,
          expected_amount: '45000.0000',
          currency_code: 'USD',
          financial_account_id: null,
          category_id: null,
          recurrence_frequency: 'monthly',
          interval_count: 1,
          day_of_month: 1,
          day_of_week: null,
          end_after_occurrences: null,
          end_date: null,
          weekend_shift_rule: 'none',
        },
      },
    ];

    const wrapper = mount(RecurringSchedulesTab, {
      props: { defaultCurrency: 'USD' },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('Apartment Rent');
    expect(wrapper.text()).toContain('Edit Future');
  });
});
