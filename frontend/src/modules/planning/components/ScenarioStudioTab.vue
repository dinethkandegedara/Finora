<script setup lang="ts">
import { reactive, ref } from 'vue';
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
  FinSelect,
} from '@/components/ui';
import { usePlanningStore } from '@/stores/planning';

defineProps<{
  defaultCurrency: string;
}>();

const planningStore = usePlanningStore();
const showCreateModal = ref(false);
const selectedIds = ref<number[]>([]);
const comparing = ref(false);
const saving = ref(false);

const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  name: '',
  adjTitle: '',
  direction: 'inflow' as 'inflow' | 'outflow',
  amount: '',
  frequency: 'monthly' as 'once' | 'monthly',
  effective_date: today,
});

function toggleSelect(id: number): void {
  if (selectedIds.value.includes(id)) {
    selectedIds.value = selectedIds.value.filter((x) => x !== id);
  } else if (selectedIds.value.length < 3) {
    selectedIds.value = [...selectedIds.value, id];
  }
}

async function createScenario(): Promise<void> {
  if (!form.name.trim() || !form.adjTitle.trim() || !form.amount) return;
  saving.value = true;
  try {
    await planningStore.createScenario({
      name: form.name.trim(),
      horizon_days: 90,
      adjustments: [
        {
          title: form.adjTitle.trim(),
          direction: form.direction,
          amount: form.amount,
          frequency: form.frequency,
          effective_date: form.effective_date,
        },
      ],
    });
    showCreateModal.value = false;
    form.name = '';
    form.adjTitle = '';
    form.amount = '';
  } finally {
    saving.value = false;
  }
}

async function runCompare(): Promise<void> {
  if (selectedIds.value.length === 0) return;
  comparing.value = true;
  try {
    await planningStore.compareScenarios(selectedIds.value, 90);
  } finally {
    comparing.value = false;
  }
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-white">What-If Scenario Studio</h2>
        <p class="text-xs text-white/60">
          Read-only sandbox: scenarios never modify your real ledger, accounts, or transactions.
        </p>
      </div>
      <div class="flex gap-2">
        <FinButton
          v-if="selectedIds.length > 0"
          variant="secondary"
          size="sm"
          :loading="comparing"
          @click="runCompare"
        >
          Compare Selected ({{ selectedIds.length }})
        </FinButton>
        <FinButton
          variant="primary"
          size="sm"
          @click="showCreateModal = true"
        >
          <i class="zmdi zmdi-plus mr-1" /> New Scenario
        </FinButton>
      </div>
    </div>

    <div
      v-if="planningStore.scenarios.length > 0"
      class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
    >
      <FinCard
        v-for="s in planningStore.scenarios"
        :key="s.id"
        class="cursor-pointer transition"
        :class="selectedIds.includes(s.id) ? 'border-sky-400/60 bg-sky-500/10' : ''"
        @click="toggleSelect(s.id)"
      >
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="text-sm font-semibold text-white">{{ s.name }}</h3>
            <p class="mt-0.5 text-xs text-white/55">
              {{ s.adjustments.length }} adjustment(s) &middot; {{ s.horizon_days }}d horizon
            </p>
          </div>
          <FinBadge
            :label="selectedIds.includes(s.id) ? 'Selected' : 'Select'"
            :tone="selectedIds.includes(s.id) ? 'transfer' : 'neutral'"
          />
        </div>
      </FinCard>
    </div>

    <FinEmptyState
      v-else
      icon="zmdi zmdi-compass"
      title="No what-if scenarios yet"
      description="Create a scenario (e.g., New Job, Side Income, or Rent Increase) to compare against your baseline."
      action-label="New Scenario"
      @action="showCreateModal = true"
    />

    <!-- Side-by-Side Comparison Matrix -->
    <FinCard
      v-if="planningStore.comparison"
      title="Side-by-Side Scenario Comparison Matrix (90 Days)"
    >
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-white/10 text-white/55">
              <th class="pb-2">Scenario</th>
              <th class="pb-2 text-right">Ending Balance</th>
              <th class="pb-2 text-right">Lowest Balance</th>
              <th class="pb-2 text-right">Delta vs Baseline</th>
            </tr>
          </thead>
          <tbody>
            <tr class="border-b border-white/10 text-white">
              <td class="py-2.5 font-semibold">{{ planningStore.comparison.baseline.name }}</td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="planningStore.comparison.baseline.ending_projected_balance_base"
                  :currency-code="planningStore.comparison.base_currency_code"
                  color-mode="neutral"
                />
              </td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="planningStore.comparison.baseline.lowest_projected_balance_base"
                  :currency-code="planningStore.comparison.base_currency_code"
                  color-mode="neutral"
                />
              </td>
              <td class="py-2.5 text-right text-white/50">Baseline</td>
            </tr>
            <tr
              v-for="row in planningStore.comparison.scenarios"
              :key="row.scenario_id"
              class="border-b border-white/5 text-white/85"
            >
              <td class="py-2.5 font-medium">{{ row.name }}</td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="row.ending_projected_balance_base"
                  :currency-code="planningStore.comparison.base_currency_code"
                  color-mode="neutral"
                />
              </td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="row.lowest_projected_balance_base"
                  :currency-code="planningStore.comparison.base_currency_code"
                  color-mode="neutral"
                />
              </td>
              <td class="py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="row.ending_delta_vs_baseline_base"
                  :currency-code="planningStore.comparison.base_currency_code"
                  :color-mode="Number(row.ending_delta_vs_baseline_base) >= 0 ? 'income' : 'expense'"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </FinCard>

    <FinModal
      :open="showCreateModal"
      title="Create What-If Scenario"
      subtitle="Pure read-only simulation; never alters actual accounts."
      size="md"
      @close="showCreateModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="createScenario"
      >
        <FinInput
          v-model="form.name"
          label="Scenario Name *"
          placeholder="e.g., Freelance Retainer +20%"
          required
        />
        <FinInput
          v-model="form.adjTitle"
          label="Primary Adjustment Label *"
          placeholder="e.g., Monthly Retainer"
          required
        />
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinSelect
            v-model="form.direction"
            label="Direction *"
            :options="[
              { value: 'inflow', label: 'Inflow (Extra Income)' },
              { value: 'outflow', label: 'Outflow (Extra Expense)' },
            ]"
          />
          <FinSelect
            v-model="form.frequency"
            label="Frequency *"
            :options="[
              { value: 'monthly', label: 'Monthly' },
              { value: 'once', label: 'One-Time' },
            ]"
          />
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinMoneyInput
            v-model="form.amount"
            label="Amount *"
            :currency-code="defaultCurrency"
          />
          <FinDatePicker
            v-model="form.effective_date"
            label="Effective Date *"
            required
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
            Save Scenario
          </FinButton>
        </div>
      </form>
    </FinModal>
  </div>
</template>
