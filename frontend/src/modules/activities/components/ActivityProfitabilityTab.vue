<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { FinBadge, FinCard, FinMoneyDisplay, FinSelect } from '@/components/ui';
import { useActivitiesStore } from '@/stores/activities';

const activitiesStore = useActivitiesStore();
const selectedActivityId = ref('');
const selectedVehicleId = ref('');

const activityOptions = computed(() =>
  activitiesStore.activities.map((a) => ({ value: String(a.id), label: a.name })),
);
const vehicleOptions = computed(() =>
  activitiesStore.vehicles.map((v) => ({ value: String(v.id), label: v.name })),
);

watch(selectedActivityId, (val) => {
  if (val) void activitiesStore.fetchUnitEconomics(Number(val));
});
watch(selectedVehicleId, (val) => {
  if (val) void activitiesStore.fetchReserve(Number(val));
});

onMounted(() => {
  if (activitiesStore.activities.length > 0 && !selectedActivityId.value) {
    selectedActivityId.value = String(activitiesStore.activities[0]!.id);
  }
  if (activitiesStore.vehicles.length > 0 && !selectedVehicleId.value) {
    selectedVehicleId.value = String(activitiesStore.vehicles[0]!.id);
  }
});
</script>

<template>
  <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
    <!-- Activity Unit Economics -->
    <FinCard title="Activity Unit-Economics &amp; Profitability">
      <div class="space-y-4">
        <FinSelect
          v-if="activityOptions.length > 0"
          v-model="selectedActivityId"
          label="Activity"
          :options="activityOptions"
        />

        <div
          v-if="activitiesStore.activeEconomics"
          class="space-y-2.5 text-xs"
        >
          <div class="flex items-center justify-between border-b border-white/10 pb-2">
            <span class="text-white/60">Gross Revenue</span>
            <FinMoneyDisplay
              :amount="activitiesStore.activeEconomics.gross_revenue"
              :currency-code="activitiesStore.activeEconomics.currency_code"
              color-mode="income"
            />
          </div>
          <div class="flex items-center justify-between border-b border-white/10 pb-2">
            <span class="text-white/60">Operating Costs</span>
            <FinMoneyDisplay
              :amount="activitiesStore.activeEconomics.operating_costs"
              :currency-code="activitiesStore.activeEconomics.currency_code"
              color-mode="expense"
            />
          </div>
          <div class="flex items-center justify-between border-b border-white/10 pb-2">
            <span class="font-semibold text-white">Net Profit</span>
            <div class="flex items-center gap-2">
              <FinMoneyDisplay
                :amount="activitiesStore.activeEconomics.net_profit"
                :currency-code="activitiesStore.activeEconomics.currency_code"
                :color-mode="Number(activitiesStore.activeEconomics.net_profit) >= 0 ? 'income' : 'expense'"
              />
              <FinBadge
                :label="`${activitiesStore.activeEconomics.profit_margin_percent}% margin`"
                tone="income"
              />
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3 pt-1">
            <div class="rounded-lg border border-white/10 bg-white/5 p-2.5">
              <span class="block text-white/50">Cost per km</span>
              <span class="font-semibold text-white">
                {{ activitiesStore.activeEconomics.cost_per_km ?? '—' }} {{ activitiesStore.activeEconomics.currency_code }}
              </span>
            </div>
            <div class="rounded-lg border border-white/10 bg-white/5 p-2.5">
              <span class="block text-white/50">Net Profit / Hour</span>
              <span class="font-semibold text-white">
                {{ activitiesStore.activeEconomics.net_profit_per_hour ?? '—' }} {{ activitiesStore.activeEconomics.currency_code }}
              </span>
            </div>
          </div>
        </div>
        <p
          v-else
          class="text-xs text-white/55"
        >
          Log shift/period summaries on an activity to see unit-economics profitability.
        </p>
      </div>
    </FinCard>

    <!-- Vehicle Per-Km Maintenance Reserve -->
    <FinCard title="Vehicle Maintenance Reserve &amp; Depreciation">
      <div class="space-y-4">
        <FinSelect
          v-if="vehicleOptions.length > 0"
          v-model="selectedVehicleId"
          label="Vehicle"
          :options="vehicleOptions"
        />

        <div
          v-if="activitiesStore.activeReserve"
          class="space-y-3 text-xs"
        >
          <div class="grid grid-cols-2 gap-3">
            <div class="rounded-lg border border-sky-400/25 bg-sky-500/10 p-3">
              <span class="block text-sky-200">Reserve per km</span>
              <span class="text-lg font-bold text-white">
                {{ activitiesStore.activeReserve.maintenance_reserve_per_km }} {{ activitiesStore.activeReserve.currency_code }}
              </span>
            </div>
            <div class="rounded-lg border border-white/10 bg-white/5 p-3">
              <span class="block text-white/60">Reserve per 1,000 km</span>
              <span class="text-lg font-bold text-white">
                {{ activitiesStore.activeReserve.recommended_reserve_per_1000km }} {{ activitiesStore.activeReserve.currency_code }}
              </span>
            </div>
          </div>

          <div class="flex items-center justify-between border-t border-white/10 pt-2">
            <span class="text-white/60">Monthly Asset Depreciation</span>
            <FinMoneyDisplay
              :amount="activitiesStore.activeReserve.monthly_depreciation"
              :currency-code="activitiesStore.activeReserve.currency_code"
              color-mode="neutral"
            />
          </div>
        </div>
        <p
          v-else
          class="text-xs text-white/55"
        >
          Configure vehicle component rules to compute your exact per-kilometre maintenance reserve.
        </p>
      </div>
    </FinCard>
  </div>
</template>
