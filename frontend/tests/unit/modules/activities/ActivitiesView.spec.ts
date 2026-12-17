import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import ActivitiesView from '@/modules/activities/views/ActivitiesView.vue';
import { useActivitiesStore } from '@/stores/activities';

describe('ActivitiesView (FIN-P18-S08)', () => {
  it('renders income activities and shift summary logger trigger', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useActivitiesStore();
    vi.spyOn(store, 'fetchActivities').mockResolvedValue();
    vi.spyOn(store, 'fetchVehicles').mockResolvedValue();

    store.activities = [
      {
        id: 1,
        name: 'Uber Eats Delivery',
        activity_type: 'food_delivery',
        currency_code: 'USD',
        status: 'active',
        notes: null,
        summaries: [],
      },
    ];

    const wrapper = mount(ActivitiesView, {
      global: {
        plugins: [pinia],
        stubs: { AppShell: { template: '<div><slot /></div>' } },
      },
    });

    expect(wrapper.text()).toContain('Income Activities & Vehicle Operations');
    expect(wrapper.text()).toContain('Uber Eats Delivery');
    expect(wrapper.text()).toContain('Log Shift Summary');
  });
});
