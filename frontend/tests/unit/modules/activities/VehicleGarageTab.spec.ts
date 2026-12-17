import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import VehicleGarageTab from '@/modules/activities/components/VehicleGarageTab.vue';
import { useActivitiesStore } from '@/stores/activities';

describe('VehicleGarageTab (FIN-P18-S09)', () => {
  it('renders vehicle cards with odometer badge and fuel logger triggers', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useActivitiesStore();
    store.vehicles = [
      {
        id: 1,
        name: 'Honda Dio Scooter',
        vehicle_type: 'scooter',
        registration_number: 'WP-1234',
        make_model: 'Honda Dio',
        year: 2024,
        currency_code: 'USD',
        current_odometer_km: '15400.00',
        fuel_type: 'petrol',
      },
    ];

    const wrapper = mount(VehicleGarageTab, {
      props: { defaultCurrency: 'USD' },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('Honda Dio Scooter');
    expect(wrapper.text()).toContain('15400.00 km');
    expect(wrapper.text()).toContain('Log Fuel');
  });
});
