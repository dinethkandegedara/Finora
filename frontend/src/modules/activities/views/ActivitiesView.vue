<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinCurrencySelect,
  FinDatePicker,
  FinEmptyState,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
  FinTabs,
} from '@/components/ui';
import AppShell from '@/layouts/AppShell.vue';
import ActivityProfitabilityTab from '@/modules/activities/components/ActivityProfitabilityTab.vue';
import VehicleGarageTab from '@/modules/activities/components/VehicleGarageTab.vue';
import VehicleMaintenanceTab from '@/modules/activities/components/VehicleMaintenanceTab.vue';
import { useActivitiesStore } from '@/stores/activities';
import { useAuthStore } from '@/stores/auth';
import type { ActivityType, IncomeActivityItem } from '@/types/activities';

type ActivityTab = 'activities' | 'garage' | 'maintenance' | 'profitability';

const activitiesStore = useActivitiesStore();
const authStore = useAuthStore();

const activeTab = ref<ActivityTab>('activities');
const showCreateModal = ref(false);
const summaryTarget = ref<IncomeActivityItem | null>(null);
const saving = ref(false);

const today = new Date().toISOString().slice(0, 10);

const baseCurrency = computed(
  () => authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const tabs = computed(() => [
  { id: 'activities', label: `Income Activities (${activitiesStore.activities.length})` },
  { id: 'garage', label: `Vehicle Garage (${activitiesStore.vehicles.length})` },
  { id: 'maintenance', label: 'Maintenance & Wear' },
  { id: 'profitability', label: 'Profitability & Reserves' },
]);

const createForm = reactive({
  name: '',
  activity_type: 'food_delivery' as ActivityType,
  currency_code: baseCurrency.value,
});

const summaryForm = reactive({
  period_start_date: today,
  period_end_date: today,
  gross_revenue: '',
  operating_costs: '0',
  distance_km: '',
  working_hours: '',
  trip_or_job_count: '',
});

const activityTypeOptions = [
  { value: 'food_delivery', label: 'Food Delivery' },
  { value: 'ride_hailing', label: 'Ride-Hailing' },
  { value: 'gig_work', label: 'Gig Work' },
  { value: 'freelancing', label: 'Freelancing' },
  { value: 'rental', label: 'Rental Activity' },
  { value: 'personal_project', label: 'Personal Project' },
  { value: 'other', label: 'Other' },
];

async function submitCreate(): Promise<void> {
  if (!createForm.name.trim()) return;
  saving.value = true;
  try {
    await activitiesStore.createActivity({
      name: createForm.name.trim(),
      activity_type: createForm.activity_type,
      currency_code: createForm.currency_code,
    });
    showCreateModal.value = false;
    createForm.name = '';
  } finally {
    saving.value = false;
  }
}

async function submitSummary(): Promise<void> {
  if (!summaryTarget.value || !summaryForm.gross_revenue) return;
  saving.value = true;
  try {
    await activitiesStore.logSummary(summaryTarget.value.id, {
      period_start_date: summaryForm.period_start_date,
      period_end_date: summaryForm.period_end_date,
      gross_revenue: summaryForm.gross_revenue,
      operating_costs: summaryForm.operating_costs || '0',
      distance_km: summaryForm.distance_km || null,
      working_hours: summaryForm.working_hours || null,
      trip_or_job_count: summaryForm.trip_or_job_count ? Number(summaryForm.trip_or_job_count) : null,
    });
    summaryTarget.value = null;
    summaryForm.gross_revenue = '';
    summaryForm.operating_costs = '0';
  } finally {
    saving.value = false;
  }
}

onMounted(async () => {
  await Promise.all([
    activitiesStore.fetchActivities(),
    activitiesStore.fetchVehicles(),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-semibold text-white">Income Activities &amp; Vehicle Operations</h1>
          <p class="text-sm text-white/60">
            Track gig work, freelancing, vehicle fuel, component wear, cost/km, and maintenance reserves.
          </p>
        </div>
        <FinButton
          variant="primary"
          @click="showCreateModal = true"
        >
          <i class="zmdi zmdi-plus mr-1" /> New Activity
        </FinButton>
      </div>

      <FinErrorBanner
        v-if="activitiesStore.error"
        :message="activitiesStore.error"
      />

      <FinTabs
        v-model="activeTab"
        :items="tabs"
      />

      <!-- TAB 1: Income Activities -->
      <div
        v-if="activeTab === 'activities'"
        class="space-y-4"
      >
        <div
          v-if="activitiesStore.activities.length > 0"
          class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
        >
          <FinCard
            v-for="act in activitiesStore.activities"
            :key="act.id"
          >
            <div class="flex items-start justify-between gap-2">
              <div>
                <h3 class="text-sm font-semibold text-white">{{ act.name }}</h3>
                <p class="mt-0.5 text-xs capitalize text-white/55">
                  {{ act.activity_type.replace('_', ' ') }} &middot; {{ act.currency_code }}
                </p>
              </div>
              <FinBadge
                :label="act.status"
                :tone="act.status === 'active' ? 'income' : 'neutral'"
              />
            </div>

            <div class="mt-4 flex items-center justify-between text-xs text-white/60">
              <span>{{ (act.summaries ?? []).length }} shift/period summary(s)</span>
              <FinButton
                variant="secondary"
                size="sm"
                @click="summaryTarget = act"
              >
                + Log Shift Summary
              </FinButton>
            </div>
          </FinCard>
        </div>

        <FinEmptyState
          v-else-if="!activitiesStore.loading"
          icon="zmdi zmdi-car"
          title="No income activities yet"
          description="Create an activity for delivery, ride-hailing, freelancing, or rental income."
          action-label="New Activity"
          @action="showCreateModal = true"
        />
      </div>

      <!-- TAB 2: Vehicle Garage -->
      <VehicleGarageTab
        v-else-if="activeTab === 'garage'"
        :default-currency="baseCurrency"
      />

      <!-- TAB 3: Maintenance & Wear -->
      <VehicleMaintenanceTab
        v-else-if="activeTab === 'maintenance'"
        :default-currency="baseCurrency"
      />

      <!-- TAB 4: Profitability & Reserves -->
      <ActivityProfitabilityTab v-else-if="activeTab === 'profitability'" />
    </div>

    <!-- Create Activity Modal -->
    <FinModal
      :open="showCreateModal"
      title="New Income Activity / Cost Center"
      size="md"
      @close="showCreateModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitCreate"
      >
        <FinInput
          v-model="createForm.name"
          label="Activity Name *"
          placeholder="e.g., Uber Eats Delivery"
          required
        />
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinSelect
            v-model="createForm.activity_type"
            label="Activity Type *"
            :options="activityTypeOptions"
          />
          <FinCurrencySelect
            v-model="createForm.currency_code"
            label="Currency *"
          />
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="showCreateModal = false"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="saving"
          >
            Create Activity
          </FinButton>
        </div>
      </form>
    </FinModal>

    <!-- Quick Shift/Period Summary Modal -->
    <FinModal
      :open="summaryTarget !== null"
      title="Log Shift / Period Summary"
      :subtitle="summaryTarget ? summaryTarget.name : ''"
      size="md"
      @close="summaryTarget = null"
    >
      <form
        class="space-y-4"
        @submit.prevent="submitSummary"
      >
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinDatePicker
            v-model="summaryForm.period_start_date"
            label="Period Start *"
            required
          />
          <FinDatePicker
            v-model="summaryForm.period_end_date"
            label="Period End *"
            required
          />
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinMoneyInput
            v-model="summaryForm.gross_revenue"
            label="Gross Revenue *"
            :currency-code="summaryTarget?.currency_code ?? baseCurrency"
          />
          <FinMoneyInput
            v-model="summaryForm.operating_costs"
            label="Operating Costs"
            :currency-code="summaryTarget?.currency_code ?? baseCurrency"
          />
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FinInput
            v-model="summaryForm.distance_km"
            type="number"
            label="Distance (km)"
          />
          <FinInput
            v-model="summaryForm.working_hours"
            type="number"
            label="Working Hours"
          />
          <FinInput
            v-model="summaryForm.trip_or_job_count"
            type="number"
            label="Trips / Jobs"
          />
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            type="button"
            variant="ghost"
            @click="summaryTarget = null"
          >
            Cancel
          </FinButton>
          <FinButton
            type="submit"
            variant="primary"
            :loading="saving"
          >
            Save Summary
          </FinButton>
        </div>
      </form>
    </FinModal>
  </AppShell>
</template>
