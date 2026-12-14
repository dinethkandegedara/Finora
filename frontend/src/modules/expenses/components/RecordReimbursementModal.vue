<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinCheckbox,
  FinDatePicker,
  FinErrorBanner,
  FinModal,
  FinMoneyInput,
  FinSelect,
  FinTextarea,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useExpensesStore } from '@/stores/expenses';
import { useToastStore } from '@/stores/toast';
import type { SharedExpenseSplitItem } from '@/types/expenses';

interface Props {
  open: boolean;
  initialSplit?: SharedExpenseSplitItem | null;
}

const props = withDefaults(defineProps<Props>(), {
  initialSplit: null,
});

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const accountsStore = useAccountsStore();
const expensesStore = useExpensesStore();
const toastStore = useToastStore();

const busy = ref(false);
const errorMessage = ref<string | null>(null);
const accountId = ref('');
const receivedDate = ref(new Date().toISOString().slice(0, 10));
const notes = ref('');

const selectedSplitIds = ref<number[]>([]);
const allocationAmounts = ref<Record<number, string>>({});

const openSplits = computed(() =>
  expensesStore.sharedSplits.filter((s) => s.status === 'pending' || s.status === 'partial'),
);

const currencyCode = computed(() => props.initialSplit?.currency_code ?? openSplits.value[0]?.currency_code ?? 'USD');

const accountOptions = computed(() =>
  accountsStore.activeAccounts
    .filter((a) => a.currency_code === currencyCode.value)
    .map((a) => ({
      value: String(a.id),
      label: `${a.name} (${a.currency_code})`,
    })),
);

const hasOverpayment = computed(() =>
  selectedSplitIds.value.some((id) => {
    const split = openSplits.value.find((s) => s.id === id);
    if (!split) {
      return false;
    }
    const entered = Number.parseFloat(allocationAmounts.value[id] ?? '0');
    const rem = Number.parseFloat(split.remaining_amount);
    return Number.isFinite(entered) && entered > rem + 0.00001;
  }),
);

watch(
  () => [props.open, props.initialSplit] as const,
  ([isOpen, initSplit]) => {
    if (!isOpen) {
      return;
    }
    errorMessage.value = null;
    receivedDate.value = new Date().toISOString().slice(0, 10);
    notes.value = '';
    accountId.value = accountOptions.value[0]?.value ?? '';

    const nextAmounts: Record<number, string> = {};
    for (const s of openSplits.value) {
      nextAmounts[s.id] = s.remaining_amount;
    }
    allocationAmounts.value = nextAmounts;
    selectedSplitIds.value = initSplit ? [initSplit.id] : openSplits.value.slice(0, 1).map((s) => s.id);
  },
  { immediate: true },
);

function toggleSplit(id: number, checked: boolean): void {
  if (checked) {
    if (!selectedSplitIds.value.includes(id)) {
      selectedSplitIds.value = [...selectedSplitIds.value, id];
    }
  } else {
    selectedSplitIds.value = selectedSplitIds.value.filter((x) => x !== id);
  }
}

async function handleSubmit(): Promise<void> {
  if (!accountId.value || selectedSplitIds.value.length === 0) {
    errorMessage.value = 'Select a receiving account and at least one open split.';
    return;
  }
  if (hasOverpayment.value) {
    errorMessage.value = 'Reimbursement amount cannot exceed the remaining unpaid share.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    await expensesStore.recordReimbursement({
      financial_account_id: Number(accountId.value),
      received_date: receivedDate.value,
      notes: notes.value.trim() || null,
      allocations: selectedSplitIds.value.map((id) => ({
        shared_expense_split_id: id,
        amount: allocationAmounts.value[id] ?? '0',
      })),
    });
    toastStore.push({ tone: 'success', message: 'Reimbursement settled (zero income distortion).' });
    await accountsStore.fetchAccounts();
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to record reimbursement.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Record Reimbursement Settlement"
    size="lg"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinSelect
          v-model="accountId"
          label="Receiving Account"
          :options="accountOptions"
          required
        />
        <FinDatePicker
          v-model="receivedDate"
          label="Received Date"
          required
        />
      </div>

      <div class="space-y-2 rounded-lg border border-[var(--fin-border)] p-3">
        <p class="text-xs font-semibold text-[var(--fin-text-secondary)]">
          Select Open Splits to Settle (Partial or Full)
        </p>

        <div
          v-for="split in openSplits"
          :key="split.id"
          class="flex flex-wrap items-center justify-between gap-3 rounded border border-[var(--fin-border)] p-2.5 text-xs"
        >
          <div class="flex items-center gap-2">
            <FinCheckbox
              :model-value="selectedSplitIds.includes(split.id)"
              :label="`${split.participant_name} — ${split.description ?? 'Shared Expense'}`"
              @update:model-value="toggleSplit(split.id, Boolean($event))"
            />
          </div>
          <div class="w-40">
            <FinMoneyInput
              :model-value="allocationAmounts[split.id] ?? ''"
              :label="`Max ${split.remaining_amount}`"
              :currency-code="split.currency_code ?? currencyCode"
              :disabled="!selectedSplitIds.includes(split.id)"
              @update:model-value="allocationAmounts[split.id] = $event"
            />
          </div>
        </div>

        <p
          v-if="hasOverpayment"
          class="text-xs font-medium text-rose-400"
          data-testid="overpayment-error"
        >
          One or more entered amounts exceed the remaining unpaid share.
        </p>
      </div>

      <FinTextarea
        v-model="notes"
        label="Notes"
        :rows="2"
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
          :loading="busy"
          :disabled="hasOverpayment || selectedSplitIds.length === 0"
          data-testid="confirm-reimbursement-btn"
        >
          Record Reimbursement
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
