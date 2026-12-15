<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useLiabilitiesStore } from '@/stores/liabilities';
import { useToastStore } from '@/stores/toast';
import type { GoldPawnPledgeItem } from '@/types/liabilities';

const props = defineProps<{
  open: boolean;
  pledge: GoldPawnPledgeItem | null;
}>();

const emit = defineEmits<{
  close: [];
  renewed: [];
}>();

const accountsStore = useAccountsStore();
const liabilitiesStore = useLiabilitiesStore();
const toastStore = useToastStore();

const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  financial_account_id: '',
  renewal_date: today,
  new_ticket_number: '',
  new_maturity_date: '',
  interest_paid: '',
  principal_reduced: '0',
  renewal_fee_paid: '0',
  receipt_reference: '',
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

const newPrincipalBalance = computed(() => {
  const cur = Number(props.pledge?.liability.principal_outstanding ?? '0');
  const red = Number(form.principal_reduced) || 0;
  return Math.max(0, cur - red).toFixed(4);
});

watch(
  () => [props.open, props.pledge] as const,
  ([isOpen, pledge]) => {
    if (isOpen && pledge) {
      form.financial_account_id = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
      form.renewal_date = today;
      form.new_ticket_number = pledge.ticket_number;
      form.new_maturity_date = '';
      form.interest_paid = pledge.live_quote?.accrued_interest ?? '0';
      form.principal_reduced = '0';
      form.renewal_fee_paid = '0';
      form.receipt_reference = '';
      errorMessage.value = null;
    }
  },
);

async function handleSubmit(): Promise<void> {
  if (!props.pledge || !form.financial_account_id || !form.new_maturity_date) {
    errorMessage.value = 'Payment account and new maturity date are required.';
    return;
  }
  saving.value = true;
  errorMessage.value = null;
  try {
    await liabilitiesStore.renewGoldPawn(props.pledge.id, {
      financial_account_id: Number(form.financial_account_id),
      renewal_date: form.renewal_date,
      new_ticket_number: form.new_ticket_number.trim() || props.pledge.ticket_number,
      new_maturity_date: form.new_maturity_date,
      interest_paid: form.interest_paid || undefined,
      principal_reduced: form.principal_reduced || '0',
      renewal_fee_paid: form.renewal_fee_paid || '0',
      receipt_reference: form.receipt_reference.trim() || null,
    });
    toastStore.push({ tone: 'success', message: 'Gold pawn pledge renewed.' });
    emit('renewed');
    emit('close');
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to renew gold pawn.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open && pledge !== null"
    title="Renew Gold Pawn / Partial Principal Payment"
    :subtitle="pledge ? `${pledge.lender_name} — Ticket #${pledge.ticket_number}` : ''"
    size="lg"
    @close="emit('close')"
  >
    <form
      v-if="pledge"
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinDatePicker
          v-model="form.renewal_date"
          label="Renewal Date"
          required
        />
        <FinInput
          v-model="form.new_ticket_number"
          label="New Ticket #"
          required
        />
        <FinDatePicker
          v-model="form.new_maturity_date"
          label="New Maturity Date"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinMoneyInput
          v-model="form.interest_paid"
          label="Accrued Interest Paid"
          :currency-code="pledge.liability.currency_code"
        />
        <FinMoneyInput
          v-model="form.principal_reduced"
          label="Optional Principal Reduction"
          :currency-code="pledge.liability.currency_code"
        />
        <FinMoneyInput
          v-model="form.renewal_fee_paid"
          label="Renewal / Ticket Fee"
          :currency-code="pledge.liability.currency_code"
        />
      </div>

      <div class="flex items-center justify-between rounded-lg border border-amber-400/25 bg-amber-500/10 px-3.5 py-2.5 text-xs">
        <span class="text-amber-200">New Principal Balance After Renewal</span>
        <FinMoneyDisplay
          :amount="newPrincipalBalance"
          :currency-code="pledge.liability.currency_code"
          color-mode="neutral"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinSelect
          v-model="form.financial_account_id"
          label="Paid From Account"
          :options="accountOptions"
          required
        />
        <FinInput
          v-model="form.receipt_reference"
          label="Receipt Reference"
          placeholder="Optional receipt #"
        />
      </div>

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
          Confirm Renewal
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
