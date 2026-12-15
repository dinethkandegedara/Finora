<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinBadge,
  FinButton,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useCalendarStore } from '@/stores/calendar';
import type { CalendarEventItem } from '@/types/calendar';

const props = defineProps<{
  open: boolean;
  event: CalendarEventItem | null;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'paid'): void;
}>();

const accountsStore = useAccountsStore();
const calendarStore = useCalendarStore();

const submitting = ref(false);
const error = ref<string | null>(null);
const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  financial_account_id: '',
  actual_amount: '',
  actual_date: today,
  notes: '',
});

const accountOptions = computed(() =>
  accountsStore.accounts
    .filter((a) => !a.is_archived)
    .map((a) => ({ value: String(a.id), label: `${a.name} (${a.currency_code})` })),
);

const variance = computed(() => {
  if (!props.event || !form.actual_amount) return 0;
  return Number(form.actual_amount) - Number(props.event.expected_amount);
});

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen || !props.event) return;
    error.value = null;
    form.actual_amount = props.event.expected_amount;
    form.actual_date = today;
    form.notes = '';
    form.financial_account_id = accountOptions.value[0]?.value ?? '';
  },
);

async function submit(): Promise<void> {
  if (!props.event || !form.financial_account_id || !form.actual_amount) {
    error.value = 'Please select an account and enter the actual amount.';
    return;
  }

  submitting.value = true;
  error.value = null;
  try {
    await calendarStore.payOccurrence(props.event.source_id, {
      financial_account_id: Number(form.financial_account_id),
      actual_amount: form.actual_amount,
      actual_date: form.actual_date,
      notes: form.notes.trim() || null,
    });
    emit('paid');
    emit('close');
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to mark occurrence as paid.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Mark Obligation Paid"
    :subtitle="event ? `${event.title} (Due ${event.due_date})` : ''"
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

      <div
        v-if="event"
        class="flex items-center justify-between rounded-lg border border-white/10 bg-white/5 px-3 py-2 text-xs"
      >
        <span class="text-white/65">Expected vs Actual Variance</span>
        <FinBadge
          :label="`${variance >= 0 ? '+' : ''}${variance.toFixed(2)} ${event.currency_code}`"
          :tone="variance > 0 ? 'expense' : variance < 0 ? 'income' : 'neutral'"
        />
      </div>

      <FinSelect
        v-model="form.financial_account_id"
        label="Account *"
        :options="accountOptions"
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinMoneyInput
          v-model="form.actual_amount"
          label="Actual Amount *"
          :currency-code="event?.currency_code ?? 'USD'"
        />
        <FinDatePicker
          v-model="form.actual_date"
          label="Payment Date *"
          required
        />
      </div>

      <FinInput
        v-model="form.notes"
        label="Notes (Optional)"
        placeholder="e.g., Paid via bank transfer"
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
          Confirm Payment
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
