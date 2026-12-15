<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinDatePicker,
  FinErrorBanner,
  FinModal,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useGoalsStore } from '@/stores/goals';
import type { FinancialGoalItem } from '@/types/goals';

const props = defineProps<{
  open: boolean;
  goal: FinancialGoalItem;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved'): void;
}>();

const goalsStore = useGoalsStore();
const submitting = ref(false);
const error = ref<string | null>(null);

const form = reactive({
  target_amount: '',
  target_date: '',
  priority: '3',
  planned_monthly_contribution: '',
});

const priorityOptions = [
  { value: '1', label: '1 — Critical' },
  { value: '2', label: '2 — High' },
  { value: '3', label: '3 — Standard' },
  { value: '4', label: '4 — Low' },
  { value: '5', label: '5 — Someday' },
];

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return;
    error.value = null;
    form.target_amount = props.goal.target_amount;
    form.target_date = props.goal.target_date ?? '';
    form.priority = String(props.goal.priority);
    form.planned_monthly_contribution = props.goal.planned_monthly_contribution ?? '';
  },
);

async function submit(): Promise<void> {
  submitting.value = true;
  error.value = null;
  try {
    await goalsStore.adjustGoal(props.goal.id, {
      target_amount: form.target_amount,
      target_date: form.target_date || null,
      priority: Number(form.priority),
      planned_monthly_contribution: form.planned_monthly_contribution || null,
    });
    emit('saved');
    emit('close');
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to adjust goal.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Adjust Goal Target &amp; Timeline"
    subtitle="System 25/50/75/100% milestones recalculate automatically."
    size="sm"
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

      <FinMoneyInput
        v-model="form.target_amount"
        label="Target Amount *"
        :currency-code="goal.currency_code"
      />
      <FinDatePicker
        v-model="form.target_date"
        label="Target Date"
      />
      <FinMoneyInput
        v-model="form.planned_monthly_contribution"
        label="Planned Monthly Savings"
        :currency-code="goal.currency_code"
      />
      <FinSelect
        v-model="form.priority"
        label="Priority"
        :options="priorityOptions"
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
          Save Adjustments
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
