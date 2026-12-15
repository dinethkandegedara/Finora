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
import { useAccountsStore } from '@/stores/accounts';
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

const accountsStore = useAccountsStore();
const goalsStore = useGoalsStore();

const submitting = ref(false);
const error = ref<string | null>(null);
const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  contribution_type: 'earmark' as 'earmark' | 'transfer_contribution',
  financial_account_id: '',
  source_account_id: '',
  destination_account_id: '',
  amount: '',
  contribution_date: today,
  notes: '',
});

const modeOptions = [
  { value: 'earmark', label: 'Earmark Existing Balance (No Bank Transfer)' },
  { value: 'transfer_contribution', label: 'Transfer & Contribute (Atomic Bank Transfer)' },
];

const accountOptions = computed(() =>
  accountsStore.accounts
    .filter((a) => !a.is_archived && a.account_type !== 'credit_card')
    .map((a) => ({ value: String(a.id), label: `${a.name} (${a.currency_code})` })),
);

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return;
    error.value = null;
    form.contribution_type = 'earmark';
    form.amount = '';
    form.contribution_date = today;
    form.notes = '';
    form.financial_account_id = accountOptions.value[0]?.value ?? '';
    form.source_account_id = accountOptions.value[0]?.value ?? '';
    form.destination_account_id = accountOptions.value[1]?.value ?? accountOptions.value[0]?.value ?? '';
  },
);

async function submit(): Promise<void> {
  if (!form.amount) {
    error.value = 'Please enter a contribution amount.';
    return;
  }

  submitting.value = true;
  error.value = null;
  try {
    const payload =
      form.contribution_type === 'transfer_contribution'
        ? {
            contribution_type: 'transfer_contribution',
            source_account_id: Number(form.source_account_id),
            destination_account_id: Number(form.destination_account_id),
            amount: form.amount,
            contribution_date: form.contribution_date,
            notes: form.notes.trim() || null,
          }
        : {
            contribution_type: 'earmark',
            financial_account_id: Number(form.financial_account_id),
            amount: form.amount,
            contribution_date: form.contribution_date,
            notes: form.notes.trim() || null,
          };

    await goalsStore.contribute(props.goal.id, payload);
    if (form.contribution_type === 'transfer_contribution') {
      await accountsStore.fetchAccounts();
    }
    emit('saved');
    emit('close');
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to record contribution.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Contribute to Goal"
    :subtitle="goal.name"
    size="md"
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
        v-model="form.contribution_type"
        label="Contribution Mode *"
        :options="modeOptions"
      />

      <FinSelect
        v-if="form.contribution_type === 'earmark'"
        v-model="form.financial_account_id"
        label="Funding Account *"
        :options="accountOptions"
      />
      <div
        v-else
        class="grid grid-cols-1 gap-4 sm:grid-cols-2"
      >
        <FinSelect
          v-model="form.source_account_id"
          label="Transfer From *"
          :options="accountOptions"
        />
        <FinSelect
          v-model="form.destination_account_id"
          label="Transfer Into (Goal Account) *"
          :options="accountOptions"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinMoneyInput
          v-model="form.amount"
          label="Amount *"
          :currency-code="goal.currency_code"
        />
        <FinDatePicker
          v-model="form.contribution_date"
          label="Date *"
          required
        />
      </div>

      <FinInput
        v-model="form.notes"
        label="Notes (Optional)"
        placeholder="e.g., Monthly payday savings"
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
          Contribute
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
