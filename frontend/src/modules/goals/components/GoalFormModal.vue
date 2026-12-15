<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinCurrencySelect,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useGoalsStore } from '@/stores/goals';
import { useLiabilitiesStore } from '@/stores/liabilities';
import type { GoalType } from '@/types/goals';

const props = defineProps<{
  open: boolean;
  defaultCurrency: string;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'created'): void;
}>();

const accountsStore = useAccountsStore();
const goalsStore = useGoalsStore();
const liabilitiesStore = useLiabilitiesStore();

const submitting = ref(false);
const error = ref<string | null>(null);

const form = reactive({
  name: '',
  goal_type: 'emergency_fund' as GoalType,
  currency_code: props.defaultCurrency,
  target_amount: '',
  target_date: '',
  priority: '2',
  planned_monthly_contribution: '',
  linked_liability_id: '',
  funding_account_id: '',
});

const goalTypeOptions: Array<{ value: GoalType; label: string }> = [
  { value: 'emergency_fund', label: 'Emergency Fund' },
  { value: 'short_term_savings', label: 'Short-Term Savings' },
  { value: 'long_term_savings', label: 'Long-Term Savings' },
  { value: 'purchase', label: 'Major Purchase' },
  { value: 'education', label: 'Education' },
  { value: 'vehicle', label: 'Vehicle' },
  { value: 'property', label: 'Property / Home' },
  { value: 'retirement', label: 'Retirement' },
  { value: 'debt_free', label: 'Debt-Free Payoff' },
];

const priorityOptions = [
  { value: '1', label: '1 — Critical (Highest)' },
  { value: '2', label: '2 — High' },
  { value: '3', label: '3 — Standard' },
  { value: '4', label: '4 — Low' },
  { value: '5', label: '5 — Someday' },
];

const eligibleAccounts = computed(() => [
  { value: '', label: 'Attach funding account later' },
  ...accountsStore.accounts
    .filter((a) => !a.is_archived && a.account_type !== 'credit_card')
    .map((a) => ({ value: String(a.id), label: `${a.name} (${a.currency_code})` })),
]);

const liabilityOptions = computed(() => [
  { value: '', label: 'Select a liability...' },
  ...liabilitiesStore.liabilities.map((l) => ({
    value: String(l.id),
    label: `${l.name} (${l.currency_code} ${l.principal_outstanding})`,
  })),
]);

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return;
    error.value = null;
    form.name = '';
    form.goal_type = 'emergency_fund';
    form.currency_code = props.defaultCurrency;
    form.target_amount = '';
    form.target_date = '';
    form.priority = '2';
    form.planned_monthly_contribution = '';
    form.linked_liability_id = '';
    form.funding_account_id = '';
  },
);

function applyEmergencySuggestion(months: 3 | 6): void {
  const r = goalsStore.emergencyReadiness;
  if (!r) return;
  form.target_amount = months === 3 ? r.target_3_months_base : r.target_6_months_base;
}

async function submit(): Promise<void> {
  if (!form.name.trim() || !form.target_amount) {
    error.value = 'Please enter a goal name and target amount.';
    return;
  }

  submitting.value = true;
  error.value = null;
  try {
    await goalsStore.createGoal({
      name: form.name.trim(),
      goal_type: form.goal_type,
      currency_code: form.currency_code,
      target_amount: form.target_amount,
      target_date: form.target_date || null,
      priority: Number(form.priority),
      planned_monthly_contribution: form.planned_monthly_contribution || null,
      linked_liability_id: form.goal_type === 'debt_free' && form.linked_liability_id
        ? Number(form.linked_liability_id)
        : null,
      funding_account_ids: form.funding_account_id ? [Number(form.funding_account_id)] : [],
    });
    emit('created');
    emit('close');
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to create goal.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Create Financial Goal"
    subtitle="Choose from 9 goal archetypes and link funding accounts or a liability."
    size="lg"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="submit"
    >
      <FinErrorBanner
        v-if="error"
        :message="error"
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinInput
          v-model="form.name"
          label="Goal Name *"
          placeholder="e.g., 6-Month Emergency Fund"
          required
        />
        <FinSelect
          v-model="form.goal_type"
          label="Goal Archetype *"
          :options="goalTypeOptions"
        />
      </div>

      <div
        v-if="form.goal_type === 'emergency_fund' && goalsStore.emergencyReadiness && !goalsStore.emergencyReadiness.requires_manual_baseline"
        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-400/25 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-200"
      >
        <span>Suggested Emergency Target based on essential expenses:</span>
        <div class="flex gap-2">
          <FinButton
            type="button"
            variant="secondary"
            size="sm"
            @click="applyEmergencySuggestion(3)"
          >
            Fill 3 Months
          </FinButton>
          <FinButton
            type="button"
            variant="primary"
            size="sm"
            @click="applyEmergencySuggestion(6)"
          >
            Fill 6 Months
          </FinButton>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinMoneyInput
          v-model="form.target_amount"
          label="Target Amount *"
          :currency-code="form.currency_code"
        />
        <FinCurrencySelect
          v-model="form.currency_code"
          label="Currency *"
        />
        <FinSelect
          v-model="form.priority"
          label="Priority *"
          :options="priorityOptions"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinDatePicker
          v-model="form.target_date"
          label="Target Date (Optional)"
        />
        <FinMoneyInput
          v-model="form.planned_monthly_contribution"
          label="Planned Monthly Savings"
          :currency-code="form.currency_code"
        />
      </div>

      <FinSelect
        v-if="form.goal_type === 'debt_free'"
        v-model="form.linked_liability_id"
        label="Linked Liability (Module 08)"
        :options="liabilityOptions"
      />
      <FinSelect
        v-else
        v-model="form.funding_account_id"
        label="Primary Funding Account"
        :options="eligibleAccounts"
      />

      <div class="flex justify-end gap-2 pt-2">
        <FinButton
          type="button"
          variant="ghost"
          @click="emit('close')"
        >
          Cancel
        </FinButton>
        <FinButton
          type="submit"
          variant="primary"
          :loading="submitting"
        >
          Create Goal
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
