<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinCheckbox,
  FinCurrencySelect,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import type { CreateBudgetPayload } from '@/stores/budgets';
import type { BudgetCadence, BudgetMethodology, RolloverMode } from '@/types/budgets';

const props = defineProps<{
  open: boolean;
  defaultCurrency: string;
}>();

const emit = defineEmits<{
  close: [];
  submit: [payload: CreateBudgetPayload];
}>();

const methodologies: Array<{ id: BudgetMethodology; title: string; subtitle: string; icon: string }> = [
  { id: 'category', title: 'Category Budget', subtitle: 'Classic planned limits per expense category.', icon: 'zmdi-view-list' },
  { id: 'zero_based', title: 'Zero-Based (ZBB)', subtitle: 'Assign every unit of expected income until $0 remains.', icon: 'zmdi-balance' },
  { id: 'envelope', title: 'Virtual Envelopes', subtitle: 'Fund digital envelopes from cash and reallocate freely.', icon: 'zmdi-email' },
  { id: 'percentage', title: 'Percentage Split', subtitle: 'Allocate income by rule (e.g. 50 / 30 / 20).', icon: 'zmdi-chart-donut' },
  { id: 'flexible', title: 'Flexible Bucket', subtitle: 'Fixed bills + savings, with one flexible spending bucket.', icon: 'zmdi-tune' },
];

const cadenceOptions = [
  { value: 'monthly', label: 'Monthly (1st – End)' },
  { value: 'weekly', label: 'Weekly (Mon – Sun)' },
  { value: 'custom_cycle', label: 'Custom Payday Cycle' },
];

const rolloverOptions = [
  { value: 'reset', label: 'Reset to Zero' },
  { value: 'carry_positive', label: 'Carry Positive Surplus' },
  { value: 'carry_both', label: 'Carry Surplus & Overspend' },
  { value: 'sweep_to_savings', label: 'Sweep Surplus to Savings' },
];

const form = reactive<{
  name: string;
  methodology: BudgetMethodology;
  cadence: BudgetCadence;
  cycle_start_day: string;
  currency_code: string;
  default_rollover_mode: RolloverMode;
  expected_income_amount: string;
  is_default: boolean;
}>({
  name: '',
  methodology: 'category',
  cadence: 'monthly',
  cycle_start_day: '1',
  currency_code: props.defaultCurrency || 'USD',
  default_rollover_mode: 'reset',
  expected_income_amount: '',
  is_default: true,
});

const validationError = ref<string | null>(null);

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.currency_code = props.defaultCurrency || 'USD';
      validationError.value = null;
    }
  },
);

function handleSubmit(): void {
  if (!form.name.trim()) {
    validationError.value = 'Budget name is required.';
    return;
  }
  validationError.value = null;
  emit('submit', {
    name: form.name.trim(),
    methodology: form.methodology,
    cadence: form.cadence,
    cycle_start_day: form.cadence === 'custom_cycle' ? Number(form.cycle_start_day) || 1 : 1,
    currency_code: form.currency_code.trim().toUpperCase() || 'USD',
    default_rollover_mode: form.default_rollover_mode,
    expected_income_amount: form.expected_income_amount.trim() ? form.expected_income_amount.trim() : null,
    is_default: form.is_default,
  });
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Create Budget"
    subtitle="Choose your budgeting methodology, cycle, and default rollover behavior."
    size="lg"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="validationError"
        :message="validationError"
        :dismissible="true"
        @dismiss="validationError = null"
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinInput
          v-model="form.name"
          label="Budget Name"
          placeholder="e.g., Household Monthly Plan"
          required
        />
        <FinCurrencySelect
          v-model="form.currency_code"
          label="Currency"
          required
        />
      </div>

      <div>
        <span class="mb-2 block text-[11px] font-medium uppercase tracking-wider text-white/75">
          Methodology *
        </span>
        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
          <button
            v-for="m in methodologies"
            :key="m.id"
            type="button"
            class="rounded-lg border p-3 text-left transition"
            :class="
              form.methodology === m.id
                ? 'border-sky-400 bg-sky-500/15 text-white'
                : 'border-white/10 bg-white/5 text-white/75 hover:border-white/25'
            "
            @click="form.methodology = m.id"
          >
            <div class="flex items-center gap-2 text-sm font-semibold">
              <i
                class="zmdi text-base text-sky-300"
                :class="m.icon"
              />
              <span>{{ m.title }}</span>
            </div>
            <p class="mt-1 text-xs text-white/60">
              {{ m.subtitle }}
            </p>
          </button>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinSelect
          v-model="form.cadence"
          label="Cadence"
          :options="cadenceOptions"
          required
        />

        <FinInput
          v-if="form.cadence === 'custom_cycle'"
          v-model="form.cycle_start_day"
          label="Cycle Start Day (1–28)"
          type="number"
          placeholder="1"
        />

        <FinSelect
          v-model="form.default_rollover_mode"
          label="Default Rollover Mode"
          :options="rolloverOptions"
          required
        />

        <div :class="form.cadence === 'custom_cycle' ? 'sm:col-span-3' : ''">
          <FinMoneyInput
            v-model="form.expected_income_amount"
            label="Expected Period Income"
            :currency-code="form.currency_code"
          />
        </div>
      </div>

      <FinCheckbox
        v-model="form.is_default"
        label="Set as default active budget"
      />

      <div class="flex justify-end gap-2 pt-2">
        <FinButton
          variant="ghost"
          type="button"
          @click="emit('close')"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
        >
          Create Budget
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
