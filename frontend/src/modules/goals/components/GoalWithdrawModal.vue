<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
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
const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  financial_account_id: '',
  amount: '',
  contribution_date: today,
  notes: '',
});

const fundedOptions = computed(() =>
  (props.goal.funding_accounts ?? [])
    .filter((f) => Number(f.earmarked_amount) > 0)
    .map((f) => ({
      value: String(f.financial_account_id),
      label: `${f.financial_account?.name ?? `Account #${f.financial_account_id}`} (Earmarked: ${f.earmarked_amount})`,
    })),
);

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return;
    error.value = null;
    form.financial_account_id = fundedOptions.value[0]?.value ?? '';
    form.amount = '';
    form.contribution_date = today;
    form.notes = '';
  },
);

async function submit(): Promise<void> {
  if (!form.financial_account_id || !form.amount) {
    error.value = 'Please select a funding account and withdrawal amount.';
    return;
  }

  submitting.value = true;
  error.value = null;
  try {
    await goalsStore.withdraw(props.goal.id, {
      financial_account_id: Number(form.financial_account_id),
      amount: form.amount,
      contribution_date: form.contribution_date,
      notes: form.notes.trim() || null,
    });
    emit('saved');
    emit('close');
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to release earmarked funds.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Release / Withdraw Goal Funds"
    :subtitle="goal.name"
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

      <FinSelect
        v-model="form.financial_account_id"
        label="Funding Account *"
        :options="fundedOptions"
      />
      <FinMoneyInput
        v-model="form.amount"
        label="Amount to Release *"
        :currency-code="goal.currency_code"
      />
      <FinDatePicker
        v-model="form.contribution_date"
        label="Date *"
        required
      />
      <FinInput
        v-model="form.notes"
        label="Reason (Optional)"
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
          variant="danger"
          :loading="submitting"
        >
          Release Funds
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
