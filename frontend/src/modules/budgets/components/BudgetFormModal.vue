<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { FinMoneyInput } from '@/components/ui';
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

const form = reactive<{
  name: string;
  methodology: BudgetMethodology;
  cadence: BudgetCadence;
  cycle_start_day: number;
  currency_code: string;
  default_rollover_mode: RolloverMode;
  expected_income_amount: string;
  is_default: boolean;
}>({
  name: '',
  methodology: 'category',
  cadence: 'monthly',
  cycle_start_day: 1,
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
  <div
    v-if="open"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
    role="dialog"
    aria-modal="true"
    aria-labelledby="budget-modal-title"
  >
    <div class="fin-card w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6">
      <div class="flex items-center justify-between border-b border-white/10 pb-3">
        <div>
          <h2 id="budget-modal-title" class="text-lg font-semibold text-white">Create Budget</h2>
          <p class="text-xs text-white/60">Choose your budgeting methodology, cycle, and default rollover behavior.</p>
        </div>
        <button
          type="button"
          class="rounded-md p-1.5 text-white/60 hover:bg-white/10 hover:text-white"
          aria-label="Close modal"
          @click="emit('close')"
        >
          <i class="zmdi zmdi-close text-lg" />
        </button>
      </div>

      <form class="mt-4 space-y-5" @submit.prevent="handleSubmit">
        <div v-if="validationError" class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-xs text-rose-200">
          {{ validationError }}
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label for="budget-name" class="mb-1 block text-xs font-medium text-white/80">Budget Name</label>
            <input
              id="budget-name"
              v-model="form.name"
              type="text"
              placeholder="e.g. Household Monthly Plan"
              class="fin-input w-full"
              required
            />
          </div>
          <div>
            <label for="budget-currency" class="mb-1 block text-xs font-medium text-white/80">Currency</label>
            <input
              id="budget-currency"
              v-model="form.currency_code"
              type="text"
              maxlength="3"
              class="fin-input w-full uppercase"
              required
            />
          </div>
        </div>

        <div>
          <span class="mb-2 block text-xs font-medium text-white/80">Methodology</span>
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
                <i class="zmdi text-base text-sky-300" :class="m.icon" />
                <span>{{ m.title }}</span>
              </div>
              <p class="mt-1 text-xs text-white/60">{{ m.subtitle }}</p>
            </button>
          </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div>
            <label for="budget-cadence" class="mb-1 block text-xs font-medium text-white/80">Cadence</label>
            <select id="budget-cadence" v-model="form.cadence" class="fin-input w-full">
              <option value="monthly">Monthly (1st – End)</option>
              <option value="weekly">Weekly (Mon – Sun)</option>
              <option value="custom_cycle">Custom Payday Cycle</option>
            </select>
          </div>

          <div v-if="form.cadence === 'custom_cycle'">
            <label for="budget-cycle-day" class="mb-1 block text-xs font-medium text-white/80">Cycle Start Day (1–28)</label>
            <input
              id="budget-cycle-day"
              v-model.number="form.cycle_start_day"
              type="number"
              min="1"
              max="28"
              class="fin-input w-full"
            />
          </div>

          <div>
            <label for="budget-rollover" class="mb-1 block text-xs font-medium text-white/80">Default Rollover Mode</label>
            <select id="budget-rollover" v-model="form.default_rollover_mode" class="fin-input w-full">
              <option value="reset">Reset to Zero</option>
              <option value="carry_positive">Carry Positive Surplus</option>
              <option value="carry_both">Carry Surplus &amp; Overspend</option>
              <option value="sweep_to_savings">Sweep Surplus to Savings</option>
            </select>
          </div>

          <div :class="form.cadence !== 'custom_cycle' ? 'sm:col-span-1' : 'sm:col-span-3'">
            <FinMoneyInput
              v-model="form.expected_income_amount"
              label="Expected Period Income (optional)"
              :currency-code="form.currency_code"
              placeholder="0.00"
            />
          </div>
        </div>

        <label class="flex items-center gap-2 text-xs text-white/80">
          <input v-model="form.is_default" type="checkbox" class="rounded border-white/20 bg-white/10" />
          <span>Set as default active budget</span>
        </label>

        <div class="flex justify-end gap-2 border-t border-white/10 pt-4">
          <button type="button" class="fin-btn-secondary px-4 py-2 text-xs" @click="emit('close')">Cancel</button>
          <button type="submit" class="fin-btn-primary px-4 py-2 text-xs">Create Budget</button>
        </div>
      </form>
    </div>
  </div>
</template>
