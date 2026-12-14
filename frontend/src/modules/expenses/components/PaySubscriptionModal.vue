<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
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
import type { SubscriptionItem } from '@/types/expenses';

interface Props {
  open: boolean;
  subscription: SubscriptionItem | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const accountsStore = useAccountsStore();
const expensesStore = useExpensesStore();
const toastStore = useToastStore();

const busy = ref(false);
const errorMessage = ref<string | null>(null);
const accountId = ref('');
const amount = ref('');
const paymentDate = ref(new Date().toISOString().slice(0, 10));
const notes = ref('');

const accountOptions = computed(() =>
  accountsStore.activeAccounts
    .filter((a) => !props.subscription || a.currency_code === props.subscription.currency_code)
    .map((a) => ({
      value: String(a.id),
      label: `${a.name} (${a.currency_code})`,
    })),
);

const isPriceHike = computed(() => {
  if (!props.subscription || !amount.value) {
    return false;
  }
  const prev = Number.parseFloat(props.subscription.amount);
  const curr = Number.parseFloat(amount.value);
  return Number.isFinite(prev) && Number.isFinite(curr) && curr > prev;
});

watch(
  () => [props.open, props.subscription] as const,
  ([isOpen, sub]) => {
    if (!isOpen || !sub) {
      return;
    }
    errorMessage.value = null;
    amount.value = sub.amount;
    paymentDate.value = new Date().toISOString().slice(0, 10);
    notes.value = '';
    accountId.value = sub.financial_account_id
      ? String(sub.financial_account_id)
      : accountOptions.value[0]?.value ?? '';
  },
  { immediate: true },
);

async function handlePay(): Promise<void> {
  if (!props.subscription || !accountId.value || !amount.value) {
    errorMessage.value = 'Payment account and amount are required.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    const res = await expensesStore.paySubscription(props.subscription.id, {
      financial_account_id: Number(accountId.value),
      amount: amount.value,
      payment_date: paymentDate.value,
      notes: notes.value.trim() || null,
    });
    toastStore.push({
      tone: res.price_change_detected ? 'warning' : 'success',
      message: res.price_change_detected
        ? `Subscription paid (price change detected: ${res.price_delta_percent}%).`
        : 'Subscription payment recorded and next billing date advanced.',
    });
    await Promise.all([accountsStore.fetchAccounts(), expensesStore.fetchAnalytics()]);
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to record subscription payment.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    :title="props.subscription ? `Record Payment — ${props.subscription.name}` : 'Record Subscription Payment'"
    @close="emit('close')"
  >
    <form
      v-if="props.subscription"
      class="space-y-4"
      @submit.prevent="handlePay"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <div
        v-if="isPriceHike"
        class="rounded-lg border border-amber-400/40 bg-amber-500/10 px-3 py-2 text-xs text-amber-200"
        data-testid="price-hike-warning"
      >
        <i class="zmdi zmdi-alert-triangle me-1" />
        <strong>Price Increase Detected:</strong> Entering a higher amount than the previous cycle ({{ props.subscription.amount }}) will update this subscription's recurring rate and flag the hike.
      </div>

      <FinSelect
        v-model="accountId"
        label="Pay From Account"
        :options="accountOptions"
        required
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinMoneyInput
          v-model="amount"
          label="Amount Paid"
          :currency-code="props.subscription.currency_code"
          required
        />
        <FinDatePicker
          v-model="paymentDate"
          label="Payment Date"
          required
        />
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
          data-testid="confirm-pay-sub-btn"
        >
          Record Payment
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
