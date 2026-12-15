<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinCheckbox,
  FinDatePicker,
  FinDrawer,
  FinErrorBanner,
  FinInput,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useLiabilitiesStore } from '@/stores/liabilities';
import { useToastStore } from '@/stores/toast';
import type { LiabilityItem, LiabilityScheduleItem, PaymentType } from '@/types/liabilities';

const props = defineProps<{
  open: boolean;
  liability: LiabilityItem;
  prefillSchedule?: LiabilityScheduleItem | null;
}>();

const emit = defineEmits<{
  close: [];
  saved: [];
}>();

const accountsStore = useAccountsStore();
const liabilitiesStore = useLiabilitiesStore();
const toastStore = useToastStore();

const paymentTypeOptions = [
  { value: 'regular', label: 'Regular Installment' },
  { value: 'partial', label: 'Partial Repayment' },
  { value: 'advance_principal', label: 'Advance Principal Prepayment' },
  { value: 'interest_only', label: 'Interest Only' },
];

const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  financial_account_id: '',
  payment_date: today,
  payment_type: 'regular' as PaymentType,
  total_paid: '',
  use_explicit_split: false,
  principal_component: '0',
  interest_component: '0',
  fee_component: '0',
  notes: '',
});

const saving = ref(false);
const errorMessage = ref<string | null>(null);

const accountOptions = computed(() => [
  { value: '', label: 'Select account...' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

const splitDelta = computed(() => {
  const total = Number(form.total_paid) || 0;
  const sum =
    (Number(form.principal_component) || 0) +
    (Number(form.interest_component) || 0) +
    (Number(form.fee_component) || 0);
  return Number((total - sum).toFixed(4));
});

watch(
  () => [props.open, props.prefillSchedule] as const,
  ([isOpen, sched]) => {
    if (!isOpen) return;
    errorMessage.value = null;
    form.financial_account_id = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
    form.payment_date = today;
    form.notes = '';
    if (sched) {
      form.payment_type = 'regular';
      form.total_paid = sched.scheduled_total;
      form.use_explicit_split = true;
      form.principal_component = sched.scheduled_principal;
      form.interest_component = sched.scheduled_interest;
      form.fee_component = sched.scheduled_fees;
    } else {
      form.payment_type = 'regular';
      form.total_paid = '';
      form.use_explicit_split = false;
      form.principal_component = '0';
      form.interest_component = '0';
      form.fee_component = '0';
    }
  },
  { immediate: true },
);

async function handleSubmit(): Promise<void> {
  if (!form.financial_account_id) {
    errorMessage.value = 'Please select a payment account.';
    return;
  }
  if (!form.total_paid || Number(form.total_paid) <= 0) {
    errorMessage.value = 'Total paid must be greater than zero.';
    return;
  }
  if (form.use_explicit_split && Math.abs(splitDelta.value) >= 0.0001) {
    errorMessage.value = `Principal + Interest + Fee must equal Total Paid (delta: ${splitDelta.value.toFixed(2)}).`;
    return;
  }

  saving.value = true;
  errorMessage.value = null;
  try {
    await liabilitiesStore.recordRepayment(props.liability.id, {
      financial_account_id: Number(form.financial_account_id),
      liability_schedule_id: props.prefillSchedule?.id ?? null,
      payment_date: form.payment_date,
      payment_type: form.payment_type,
      total_paid: form.total_paid,
      ...(form.use_explicit_split
        ? {
            principal_component: form.principal_component || '0',
            interest_component: form.interest_component || '0',
            fee_component: form.fee_component || '0',
          }
        : {}),
      notes: form.notes.trim() || null,
    });
    toastStore.push({ tone: 'success', message: 'Loan repayment recorded and posted to ledger.' });
    emit('saved');
    emit('close');
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to record repayment.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <FinDrawer
    :open="props.open"
    title="Record Loan Repayment"
    :subtitle="liability.name"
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

      <FinSelect
        v-model="form.payment_type"
        label="Payment Type"
        :options="paymentTypeOptions"
        required
      />

      <FinSelect
        v-model="form.financial_account_id"
        label="Paid From Account"
        :options="accountOptions"
        required
      />

      <FinDatePicker
        v-model="form.payment_date"
        label="Payment Date"
        required
      />

      <FinMoneyInput
        v-model="form.total_paid"
        label="Total Amount Paid"
        :currency-code="liability.currency_code"
        required
      />

      <FinCheckbox
        v-model="form.use_explicit_split"
        label="Specify exact Principal / Interest / Fee split"
        description="Leave unchecked to apply the automatic waterfall (Late Fees -> Interest -> Principal)."
      />

      <div
        v-if="form.use_explicit_split"
        class="space-y-3 rounded-lg border border-white/10 bg-white/5 p-3"
      >
        <FinMoneyInput
          v-model="form.principal_component"
          label="Principal Component"
          :currency-code="liability.currency_code"
        />
        <FinMoneyInput
          v-model="form.interest_component"
          label="Interest Component"
          :currency-code="liability.currency_code"
        />
        <FinMoneyInput
          v-model="form.fee_component"
          label="Late Fee Component"
          :currency-code="liability.currency_code"
        />
        <p
          class="text-xs font-medium"
          :class="Math.abs(splitDelta) < 0.0001 ? 'text-emerald-300' : 'text-rose-300'"
        >
          {{
            Math.abs(splitDelta) < 0.0001
              ? 'Split matches Total Paid exactly.'
              : `Split mismatch: delta ${splitDelta.toFixed(2)}`
          }}
        </p>
      </div>

      <FinInput
        v-model="form.notes"
        label="Notes"
        placeholder="Optional reference or receipt number"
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
          :loading="saving"
        >
          Post Repayment
        </FinButton>
      </div>
    </form>
  </FinDrawer>
</template>
