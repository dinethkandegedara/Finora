<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { FinMoneyInput } from '@/components/ui';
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

const fromId = ref<number | null>(null);
const toId = ref<number | null>(null);
const amount = ref('');
const note = ref('');
const errorMsg = ref<string | null>(null);

const activeEnvelopes = computed(() => props.envelopes.filter((e) => !e.is_archived));
const sourceEnvelope = computed(() => activeEnvelopes.value.find((e) => e.id === fromId.value) ?? null);
const targetOptions = computed(() => activeEnvelopes.value.filter((e) => e.id !== fromId.value));

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      fromId.value = props.initialFromId ?? activeEnvelopes.value[0]?.id ?? null;
      const firstTarget = activeEnvelopes.value.find((e) => e.id !== fromId.value);
      toId.value = firstTarget ? firstTarget.id : null;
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
    fromId: fromId.value,
    toId: toId.value,
    amount: amount.value.trim(),
    note: note.value.trim(),
  });
}
</script>

<template>
  <div
    v-if="open"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
    role="dialog"
    aria-modal="true"
    aria-labelledby="reallocate-modal-title"
  >
    <div class="fin-card w-full max-w-md p-6">
      <div class="flex items-center justify-between border-b border-white/10 pb-3">
        <div>
          <h2
            id="reallocate-modal-title"
            class="text-base font-semibold text-white"
          >
            Reallocate Between Envelopes
          </h2>
          <p class="text-xs text-white/60">
            Move virtual funds atomically without affecting real bank balances.
          </p>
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

      <form
        class="mt-4 space-y-4"
        @submit.prevent="handleSubmit"
      >
        <div
          v-if="errorMsg"
          class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-xs text-rose-200"
        >
          {{ errorMsg }}
        </div>

        <div>
          <label
            for="realloc-from"
            class="mb-1 block text-xs text-white/75"
          >
            From Envelope
          </label>
          <select
            id="realloc-from"
            v-model.number="fromId"
            class="fin-input w-full text-xs"
          >
            <option
              v-for="env in activeEnvelopes"
              :key="env.id"
              :value="env.id"
            >
              {{ env.name }} (Balance: {{ env.current_balance }})
            </option>
          </select>
        </div>

        <div>
          <label
            for="realloc-to"
            class="mb-1 block text-xs text-white/75"
          >
            To Envelope
          </label>
          <select
            id="realloc-to"
            v-model.number="toId"
            class="fin-input w-full text-xs"
          >
            <option
              v-for="env in targetOptions"
              :key="env.id"
              :value="env.id"
            >
              {{ env.name }} (Balance: {{ env.current_balance }})
            </option>
          </select>
        </div>

        <FinMoneyInput
          v-model="amount"
          label="Amount to Move"
          :currency-code="currencyCode"
          placeholder="0.00"
        />

        <div>
          <label
            for="realloc-note"
            class="mb-1 block text-xs text-white/75"
          >
            Note (optional)
          </label>
          <input
            id="realloc-note"
            v-model="note"
            type="text"
            placeholder="e.g. Cover extra groceries"
            class="fin-input w-full text-xs"
          >
        </div>

        <div class="flex justify-end gap-2 border-t border-white/10 pt-3">
          <button
            type="button"
            class="fin-btn-secondary px-3.5 py-2 text-xs"
            @click="emit('close')"
          >
            Cancel
          </button>
          <button
            type="submit"
            class="fin-btn-primary px-3.5 py-2 text-xs"
          >
            Move Funds
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
