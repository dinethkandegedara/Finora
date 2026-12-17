<script setup lang="ts">
import { reactive, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinCurrencySelect,
  FinDatePicker,
  FinEmptyState,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useActivitiesStore } from '@/stores/activities';
import type { VehicleItem } from '@/types/activities';

const props = defineProps<{
  defaultCurrency: string;
}>();

const activitiesStore = useActivitiesStore();
const showAddModal = ref(false);
const odoTarget = ref<VehicleItem | null>(null);
const fuelTarget = ref<VehicleItem | null>(null);
const saving = ref(false);

const today = new Date().toISOString().slice(0, 10);

const vehicleForm = reactive({
  name: '',
  vehicle_type: 'motorcycle',
  registration_number: '',
  currency_code: props.defaultCurrency,
  current_odometer_km: '0',
  fuel_type: 'petrol',
});

const odoForm = reactive({
  recorded_date: today,
  odometer_km: '',
  notes: '',
});

const fuelForm = reactive({
  fill_date: today,
  odometer_km: '',
  liters: '',
  total_cost: '',
  notes: '',
});

const vehicleTypes = [
  { value: 'motorcycle', label: 'Motorcycle' },
  { value: 'scooter', label: 'Scooter' },
  { value: 'car', label: 'Car' },
  { value: 'three_wheeler', label: 'Three-Wheeler' },
  { value: 'van', label: 'Van' },
  { value: 'truck', label: 'Truck' },
  { value: 'bicycle', label: 'Bicycle' },
];

const fuelTypes = [
  { value: 'petrol', label: 'Petrol' },
  { value: 'diesel', label: 'Diesel' },
  { value: 'electric', label: 'Electric' },
  { value: 'hybrid', label: 'Hybrid' },
  { value: 'cng', label: 'CNG' },
];

async function submitVehicle(): Promise<void> {
  if (!vehicleForm.name.trim()) return;
  saving.value = true;
  try {
    await activitiesStore.createVehicle({
      name: vehicleForm.name.trim(),
      vehicle_type: vehicleForm.vehicle_type,
      registration_number: vehicleForm.registration_number.trim() || null,
      currency_code: vehicleForm.currency_code,
      current_odometer_km: vehicleForm.current_odometer_km || '0',
      fuel_type: vehicleForm.fuel_type,
    });
    showAddModal.value = false;
    vehicleForm.name = '';
  } finally {
    saving.value = false;
  }
}

async function submitOdo(): Promise<void> {
  if (!odoTarget.value || !odoForm.odometer_km) return;
  saving.value = true;
  try {
    await activitiesStore.logOdometer(odoTarget.value.id, {
      recorded_date: odoForm.recorded_date,
      odometer_km: odoForm.odometer_km,
      notes: odoForm.notes.trim() || null,
    });
    odoTarget.value = null;
    odoForm.odometer_km = '';
  } finally {
    saving.value = false;
  }
}

async function submitFuel(): Promise<void> {
  if (!fuelTarget.value || !fuelForm.odometer_km || !fuelForm.liters || !fuelForm.total_cost) return;
  saving.value = true;
  try {
    await activitiesStore.logFuel(fuelTarget.value.id, {
      fill_date: fuelForm.fill_date,
      odometer_km: fuelForm.odometer_km,
      liters: fuelForm.liters,
      total_cost: fuelForm.total_cost,
      notes: fuelForm.notes.trim() || null,
    });
    fuelTarget.value = null;
    fuelForm.liters = '';
    fuelForm.total_cost = '';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-white">Vehicle Garage &amp; Fuel Logger</h2>
        <p class="text-xs text-white/60">
          Track odometer readings and fuel fills for motorcycles, scooters, cars, and commercial vehicles.
        </p>
      </div>
      <FinButton
        variant="primary"
        size="sm"
        @click="showAddModal = true"
      >
        <i class="zmdi zmdi-plus mr-1" /> Add Vehicle
      </FinButton>
    </div>

    <div
      v-if="activitiesStore.vehicles.length > 0"
      class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
    >
      <FinCard
        v-for="v in activitiesStore.vehicles"
        :key="v.id"
      >
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="text-sm font-semibold text-white">{{ v.name }}</h3>
            <p class="mt-0.5 text-xs capitalize text-white/55">
              {{ v.vehicle_type.replace('_', ' ') }} &middot; {{ v.fuel_type }}
              <span v-if="v.registration_number">&middot; {{ v.registration_number }}</span>
            </p>
          </div>
          <FinBadge
            :label="`${v.current_odometer_km} km`"
            tone="transfer"
          />
        </div>

        <div class="mt-4 flex gap-2">
          <FinButton
            variant="secondary"
            size="sm"
            @click="odoTarget = v; odoForm.odometer_km = v.current_odometer_km"
          >
            Log Odometer
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            @click="fuelTarget = v; fuelForm.odometer_km = v.current_odometer_km"
          >
            Log Fuel
          </FinButton>
        </div>
      </FinCard>
    </div>

    <FinEmptyState
      v-else
      icon="zmdi zmdi-car"
      title="No vehicles in your garage yet"
      description="Add your motorcycle, scooter, car, or van to track fuel efficiency and component wear."
      action-label="Add Vehicle"
      @action="showAddModal = true"
    />

    <!-- Add Vehicle Modal -->
    <FinModal
      :open="showAddModal"
      title="Add Vehicle"
      size="md"
      @close="showAddModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitVehicle"
      >
        <FinInput
          v-model="vehicleForm.name"
          label="Vehicle Name *"
          placeholder="e.g., Honda Dio Scooter"
          required
        />
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinSelect
            v-model="vehicleForm.vehicle_type"
            label="Vehicle Type *"
            :options="vehicleTypes"
          />
          <FinSelect
            v-model="vehicleForm.fuel_type"
            label="Fuel Type *"
            :options="fuelTypes"
          />
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FinInput
            v-model="vehicleForm.registration_number"
            label="Plate / Reg #"
          />
          <FinInput
            v-model="vehicleForm.current_odometer_km"
            type="number"
            label="Current Odometer (km)"
          />
          <FinCurrencySelect
            v-model="vehicleForm.currency_code"
            label="Currency *"
          />
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="showAddModal = false"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="saving"
          >
            Save Vehicle
          </FinButton>
        </div>
      </form>
    </FinModal>

    <!-- Log Odometer Modal -->
    <FinModal
      :open="odoTarget !== null"
      title="Log Odometer Reading"
      :subtitle="odoTarget ? odoTarget.name : ''"
      size="sm"
      @close="odoTarget = null"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitOdo"
      >
        <FinDatePicker
          v-model="odoForm.recorded_date"
          label="Date *"
          required
        />
        <FinInput
          v-model="odoForm.odometer_km"
          type="number"
          label="Odometer (km) *"
          required
        />
        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="odoTarget = null"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="saving"
          >
            Save Reading
          </FinButton>
        </div>
      </form>
    </FinModal>

    <!-- Log Fuel Modal -->
    <FinModal
      :open="fuelTarget !== null"
      title="Log Fuel Fill"
      :subtitle="fuelTarget ? fuelTarget.name : ''"
      size="sm"
      @close="fuelTarget = null"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitFuel"
      >
        <FinDatePicker
          v-model="fuelForm.fill_date"
          label="Fill Date *"
          required
        />
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinInput
            v-model="fuelForm.odometer_km"
            type="number"
            label="Odometer (km) *"
            required
          />
          <FinInput
            v-model="fuelForm.liters"
            type="number"
            label="Liters *"
            required
          />
        </div>
        <FinMoneyInput
          v-model="fuelForm.total_cost"
          label="Total Fuel Cost *"
          :currency-code="fuelTarget?.currency_code ?? defaultCurrency"
        />
        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="fuelTarget = null"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="saving"
          >
            Save Fuel Log
          </FinButton>
        </div>
      </form>
    </FinModal>
  </div>
</template>
