import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import VehicleMaintenanceTab from '@/modules/activities/components/VehicleMaintenanceTab.vue';
import { useActivitiesStore } from '@/stores/activities';

describe('VehicleMaintenanceTab (FIN-P18-S10)', () => {
  it('renders component wear health bars and overdue badge', () => {
    const pinia = createPinia();
    setActivePinia(pinia);

    const store = useActivitiesStore();
    vi.spyOn(store, 'fetchComponentHealth').mockResolvedValue();
    store.vehicles = [
      {
        id: 1,
        name: 'Yamaha FZ',
        vehicle_type: 'motorcycle',
        registration_number: null,
        make_model: null,
        year: 2023,
        currency_code: 'USD',
        current_odometer_km: '12500.00',
        fuel_type: 'petrol',
        service_records: [],
      },
    ];
    store.activeComponentHealth = [
      {
        id: 10,
        component_type: 'engine_oil',
        interval_km: '3000.00',
        last_serviced_km: '9500.00',
        last_serviced_date: '2026-10-01',
        used_km: '3000.00',
        remaining_km: '0.00',
        wear_percent: 100,
        estimated_replacement_cost: '30.0000',
        status: 'overdue',
      },
    ];

    const wrapper = mount(VehicleMaintenanceTab, {
      props: { defaultCurrency: 'USD' },
      global: { plugins: [pinia] },
    });

    expect(wrapper.text()).toContain('engine oil');
    expect(wrapper.text()).toContain('overdue');
  });
});
