<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinDatePicker,
  FinErrorBanner,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useLiabilitiesStore } from '@/stores/liabilities';
import { useToastStore } from '@/stores/toast';
import type { LiabilityItem, SettlementQuotePayload } from '@/types/liabilities';

const props = defineProps<{
  open: boolean;
  liability: LiabilityItem;
}>();

const emit = defineEmits<{
  close: [];
  settled: [];
}>();

const accountsStore = useAccountsStore();
const liabilitiesStore = useLiabilitiesStore();
const toastStore = useToastStore();

const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  financial_account_id: '',
  settlement_date: today,
  early_termination_fee: '0',
  interest_rebate: '0',
});

const quote = ref<SettlementQuotePayload | null>(null);
const loadingQuote = ref(false);
const executing = ref(false);
const errorMessage = ref<string | null>(null);

const accountOptions = computed(() => [
  { value: '', label: 'Select payment account...' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

async function loadQuote(): Promise<void> {
  loadingQuote.value = true;
  errorMessage.value = null;
  try {
    quote.value = await liabilitiesStore.fetchSettlementQuote(
      props.liability.id,
      form.settlement_date,
      form.early_termination_fee || '0',
      form.interest_rebate || '0',
    );
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to calculate settlement quote.';
  } finally {
    loadingQuote.value = false;
  }
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.financial_account_id = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
      void loadQuote();
    }
  },
);

async function handleExecute(): Promise<void> {
  if (!form.financial_account_id) {
    errorMessage.value = 'Select the account paying the early settlement.';
    return;
  }
  executing.value = true;
  errorMessage.value = null;
  try {
    await liabilitiesStore.executeEarlySettlement(props.liability.id, {
      financial_account_id: Number(form.financial_account_id),
      settlement_date: form.settlement_date,
      early_termination_fee: form.early_termination_fee || '0',
      interest_rebate: form.interest_rebate || '0',
    });
    toastStore.push({ tone: 'success', message: 'Loan settled early and future installments waived.' });
    emit('settled');
    emit('close');
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to execute early settlement.';
  } finally {
    executing.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Early Settlement Payoff Calculator"
    :subtitle="liability.name"
    size="lg"
    @close="emit('close')"
  >
    <div class="space-y-4">
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinDatePicker
          v-model="form.settlement_date"
          label="Settlement Date"
        />
        <FinMoneyInput
          v-model="form.early_termination_fee"
          label="Early Termination Fee"
          :currency-code="liability.currency_code"
        />
        <FinMoneyInput
          v-model="form.interest_rebate"
          label="Interest Rebate"
          :currency-code="liability.currency_code"
        />
      </div>

      <div class="flex justify-end">
        <FinButton
          variant="secondary"
          type="button"
          size="sm"
          :loading="loadingQuote"
          @click="loadQuote"
        >
          Recalculate Payoff Quote
        </FinButton>
      </div>

      <div
        v-if="quote"
        class="space-y-3 rounded-lg border border-white/10 bg-white/5 p-4 text-xs"
      >
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
          <div>
            <span class="block text-white/50">Principal</span>
            <FinMoneyDisplay
              :amount="quote.principal_outstanding"
              :currency-code="quote.currency_code"
              color-mode="neutral"
            />
          </div>
          <div>
            <span class="block text-white/50">Accrued Interest ({{ quote.accrual_days }}d)</span>
            <FinMoneyDisplay
              :amount="quote.net_interest_payable"
              :currency-code="quote.currency_code"
              color-mode="expense"
            />
          </div>
          <div>
            <span class="block text-white/50">Fees + ETF</span>
            <FinMoneyDisplay
              :amount="(Number(quote.unpaid_fees) + Number(quote.early_termination_fee)).toFixed(4)"
              :currency-code="quote.currency_code"
              color-mode="expense"
            />
          </div>
          <div>
            <span class="block text-white/60 font-semibold">Net Payoff</span>
            <FinMoneyDisplay
              :amount="quote.net_settlement_amount"
              :currency-code="quote.currency_code"
              color-mode="expense"
            />
          </div>
        </div>

        <div
          v-if="Number(quote.estimated_future_interest_saved) > 0"
          class="flex items-center justify-between rounded-md border border-emerald-400/30 bg-emerald-500/10 px-3 py-2 text-emerald-200"
        >
          <span>Estimated Future Interest Saved by Settling Today</span>
          <FinMoneyDisplay
            :amount="quote.estimated_future_interest_saved"
            :currency-code="quote.currency_code"
            color-mode="income"
          />
        </div>
      </div>

      <FinSelect
        v-model="form.financial_account_id"
        label="Pay Settlement From Account"
        :options="accountOptions"
        required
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
          type="button"
          :loading="executing"
          @click="handleExecute"
        >
          Execute Early Settlement
        </FinButton>
      </div>
    </div>
  </FinModal>
</template>
