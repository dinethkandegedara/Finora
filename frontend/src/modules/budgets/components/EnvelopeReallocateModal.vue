<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import type { BudgetEnvelopeItem } from '@/types/budgets';

const props = defineProps<{
  open: boolean;
  envelopes: BudgetEnvelopeItem[];
  initialFromId?: number | null;
  currencyCode: string;
}>();

const emit = defineEmits<{
  close: [];
  submit: [payload: { fromId: number; toId: number; amount: string; note: string }];
}>();

const fromId = ref('');
const toId = ref('');
const amount = ref('');
const note = ref('');
const errorMsg = ref<string | null>(null);

const activeEnvelopes = computed(() => props.envelopes.filter((e) => !e.is_archived));
const sourceEnvelope = computed(
  () => activeEnvelopes.value.find((e) => String(e.id) === fromId.value) ?? null,
);
const fromOptions = computed(() =>
  activeEnvelopes.value.map((env) => ({
    value: String(env.id),
    label: `${env.name} (Balance: ${env.current_balance})`,
  })),
);
const targetOptions = computed(() =>
  activeEnvelopes.value
    .filter((e) => String(e.id) !== fromId.value)
    .map((env) => ({
      value: String(env.id),
      label: `${env.name} (Balance: ${env.current_balance})`,
    })),
);

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      const initial = props.initialFromId ?? activeEnvelopes.value[0]?.id ?? null;
      fromId.value = initial !== null ? String(initial) : '';
      const firstTarget = activeEnvelopes.value.find((e) => String(e.id) !== fromId.value);
      toId.value = firstTarget ? String(firstTarget.id) : '';
      amount.value = '';
      note.value = '';
      errorMsg.value = null;
    }
  },
);

function handleSubmit(): void {
  if (!fromId.value || !toId.value) {
    errorMsg.value = 'Please select both source and destination envelopes.';
    return;
  }
  const numAmount = Number(amount.value);
  if (!Number.isFinite(numAmount) || numAmount <= 0) {
    errorMsg.value = 'Transfer amount must be greater than zero.';
    return;
  }
  const available = Number(sourceEnvelope.value?.current_balance ?? '0');
  if (numAmount > available) {
    errorMsg.value = `Insufficient balance in "${sourceEnvelope.value?.name ?? 'source'}" (available: ${available.toFixed(2)}).`;
    return;
  }
  errorMsg.value = null;
  emit('submit', {
    fromId: Number(fromId.value),
    toId: Number(toId.value),
    amount: amount.value.trim(),
    note: note.value.trim(),
  });
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Reallocate Between Envelopes"
    subtitle="Move virtual funds atomically without affecting real bank balances."
    size="sm"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMsg"
        :message="errorMsg"
        :dismissible="true"
        @dismiss="errorMsg = null"
      />

      <FinSelect
        v-model="fromId"
        label="From Envelope"
        :options="fromOptions"
        required
      />

      <FinSelect
        v-model="toId"
        label="To Envelope"
        :options="targetOptions"
        required
      />

      <FinMoneyInput
        v-model="amount"
        label="Amount to Move"
        :currency-code="currencyCode"
        required
      />

      <FinInput
        v-model="note"
        label="Note"
        placeholder="e.g., Cover extra groceries"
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
          Move Funds
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
