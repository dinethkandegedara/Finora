<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinDatePicker,
  FinEmptyState,
  FinInput,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  FinProgressBar,
  FinSelect,
} from '@/components/ui';
import { useActivitiesStore } from '@/stores/activities';

const props = defineProps<{
  defaultCurrency: string;
}>();

const activitiesStore = useActivitiesStore();
const selectedVehicleId = ref('');
const showRuleModal = ref(false);
const showServiceModal = ref(false);
const saving = ref(false);

const today = new Date().toISOString().slice(0, 10);

const vehicleOptions = computed(() =>
  activitiesStore.vehicles.map((v) => ({
    value: String(v.id),
    label: `${v.name} (${v.current_odometer_km} km)`,
  })),
);

const selectedVehicle = computed(() =>
  activitiesStore.vehicles.find((v) => String(v.id) === selectedVehicleId.value) ?? null,
);

const componentOptions = [
  { value: 'engine_oil', label: 'Engine Oil' },
  { value: 'filters', label: 'Air / Oil Filters' },
  { value: 'chain_sprockets', label: 'Chain & Sprockets' },
  { value: 'tyres', label: 'Tyres' },
  { value: 'brake_pads', label: 'Brake Pads' },
  { value: 'bearings', label: 'Bearings' },
  { value: 'cables', label: 'Cables' },
  { value: 'routine_servicing', label: 'Routine Servicing' },
  { value: 'major_repair', label: 'Major Repair' },
  { value: 'insurance', label: 'Insurance' },
  { value: 'licensing', label: 'Licensing' },
];

const ruleForm = reactive({
  component_type: 'engine_oil',
  interval_km: '3000',
  estimated_replacement_cost: '',
  last_serviced_km: '0',
});

const serviceForm = reactive({
  service_type: 'engine_oil',
  service_date: today,
  odometer_km: '',
  cost_amount: '',
  service_provider: '',
});

async function loadVehicleHealth(): Promise<void> {
  if (!selectedVehicleId.value) return;
  await activitiesStore.fetchComponentHealth(Number(selectedVehicleId.value));
}

watch(selectedVehicleId, () => {
  void loadVehicleHealth();
});

async function submitRule(): Promise<void> {
  if (!selectedVehicleId.value) return;
  saving.value = true;
  try {
    await activitiesStore.upsertComponentRule(Number(selectedVehicleId.value), {
      component_type: ruleForm.component_type,
      interval_km: ruleForm.interval_km || null,
      estimated_replacement_cost: ruleForm.estimated_replacement_cost || '0',
      last_serviced_km: ruleForm.last_serviced_km || '0',
    });
    showRuleModal.value = false;
  } finally {
    saving.value = false;
  }
}

async function submitService(): Promise<void> {
  if (!selectedVehicleId.value || !serviceForm.cost_amount) return;
  saving.value = true;
  try {
    await activitiesStore.recordService(Number(selectedVehicleId.value), {
      service_type: serviceForm.service_type,
      service_date: serviceForm.service_date,
      odometer_km: serviceForm.odometer_km || null,
      cost_amount: serviceForm.cost_amount,
      service_provider: serviceForm.service_provider.trim() || null,
    });
    showServiceModal.value = false;
    serviceForm.cost_amount = '';
  } finally {
    saving.value = false;
  }
}

onMounted(() => {
  if (activitiesStore.vehicles.length > 0 && !selectedVehicleId.value) {
    selectedVehicleId.value = String(activitiesStore.vehicles[0]!.id);
  }
});
</script>

<template>
  <div class="space-y-5">
    <div
      v-if="activitiesStore.vehicles.length > 0"
      class="space-y-5"
    >
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-72">
          <FinSelect
            v-model="selectedVehicleId"
            label="Select Vehicle"
            :options="vehicleOptions"
          />
        </div>
        <div class="flex gap-2">
          <FinButton
            variant="secondary"
            size="sm"
            @click="showRuleModal = true"
          >
            + Component Rule
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            @click="showServiceModal = true; serviceForm.odometer_km = selectedVehicle?.current_odometer_km ?? ''"
          >
            + Record Service
          </FinButton>
        </div>
      </div>

      <FinCard title="Component Wear Health">
        <div
          v-if="activitiesStore.activeComponentHealth.length > 0"
          class="space-y-3"
        >
          <div
            v-for="item in activitiesStore.activeComponentHealth"
            :key="item.id"
            class="space-y-1.5 rounded-lg border border-white/10 bg-white/5 p-3"
          >
            <div class="flex items-center justify-between text-xs">
              <span class="font-semibold capitalize text-white">
                {{ item.component_type.replace('_', ' ') }}
              </span>
              <FinBadge
                :label="item.status.replace('_', ' ')"
                :tone="item.status === 'overdue' ? 'expense' : item.status === 'due_soon' ? 'warning' : 'income'"
              />
            </div>
            <FinProgressBar :value-pct="Math.round(item.wear_percent)" />
            <div class="flex justify-between text-[11px] text-white/55">
              <span>Used: {{ item.used_km }} km / {{ item.interval_km ?? '—' }} km</span>
              <span>Remaining: {{ item.remaining_km ?? '—' }} km</span>
            </div>
          </div>
        </div>
        <p
          v-else
          class="text-xs text-white/55"
        >
          No component wear rules configured yet. Add rules for Engine Oil, Tyres, Chain &amp; Sprockets, or Brake Pads.
        </p>
      </FinCard>

      <FinCard title="Service History">
        <div
          v-if="(selectedVehicle?.service_records ?? []).length > 0"
          class="overflow-x-auto"
        >
          <table class="w-full text-left text-xs">
            <thead>
              <tr class="border-b border-white/10 text-white/55">
                <th class="pb-2">Date</th>
                <th class="pb-2">Service</th>
                <th class="pb-2">Odometer</th>
                <th class="pb-2 text-right">Cost</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="srv in selectedVehicle?.service_records ?? []"
                :key="srv.id"
                class="border-b border-white/5 text-white/85"
              >
                <td class="py-2">{{ srv.service_date }}</td>
                <td class="py-2 capitalize">{{ srv.service_type.replace('_', ' ') }}</td>
                <td class="py-2">{{ srv.odometer_km ? `${srv.odometer_km} km` : '—' }}</td>
                <td class="py-2 text-right">
                  <FinMoneyDisplay
                    :amount="srv.cost_amount"
                    :currency-code="selectedVehicle?.currency_code ?? props.defaultCurrency"
                    color-mode="expense"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p
          v-else
          class="text-xs text-white/55"
        >
          No service records logged yet.
        </p>
      </FinCard>
    </div>

    <FinEmptyState
      v-else
      icon="zmdi zmdi-wrench"
      title="Add a vehicle first"
      description="Once you add a vehicle in the Garage tab, you can track component wear and service logs here."
    />

    <!-- Component Rule Modal -->
    <FinModal
      :open="showRuleModal"
      title="Configure Component Wear Rule"
      size="sm"
      @close="showRuleModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitRule"
      >
        <FinSelect
          v-model="ruleForm.component_type"
          label="Component *"
          :options="componentOptions"
        />
        <FinInput
          v-model="ruleForm.interval_km"
          type="number"
          label="Service Interval (km)"
        />
        <FinMoneyInput
          v-model="ruleForm.estimated_replacement_cost"
          label="Estimated Replacement Cost"
          :currency-code="selectedVehicle?.currency_code ?? defaultCurrency"
        />
        <FinInput
          v-model="ruleForm.last_serviced_km"
          type="number"
          label="Last Serviced Odometer (km)"
        />
        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="showRuleModal = false"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="saving"
          >
            Save Rule
          </FinButton>
        </div>
      </form>
    </FinModal>

    <!-- Record Service Modal -->
    <FinModal
      :open="showServiceModal"
      title="Record Vehicle Service"
      subtitle="Automatically resets matching component wear to 0%."
      size="sm"
      @close="showServiceModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitService"
      >
        <FinSelect
          v-model="serviceForm.service_type"
          label="Service Type *"
          :options="componentOptions"
        />
        <FinDatePicker
          v-model="serviceForm.service_date"
          label="Service Date *"
          required
        />
        <FinInput
          v-model="serviceForm.odometer_km"
          type="number"
          label="Odometer (km)"
        />
        <FinMoneyInput
          v-model="serviceForm.cost_amount"
          label="Service Cost *"
          :currency-code="selectedVehicle?.currency_code ?? defaultCurrency"
        />
        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="showServiceModal = false"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="saving"
          >
            Save Service
          </FinButton>
        </div>
      </form>
    </FinModal>
  </div>
</template>
