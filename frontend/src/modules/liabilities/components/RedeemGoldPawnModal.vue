<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinBadge,
  FinButton,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyDisplay,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useLiabilitiesStore } from '@/stores/liabilities';
import { useToastStore } from '@/stores/toast';
import type { GoldPawnPledgeItem, GoldPawnRedemptionQuote } from '@/types/liabilities';

const props = defineProps<{
  open: boolean;
  pledge: GoldPawnPledgeItem | null;
}>();

const emit = defineEmits<{
  close: [];
  redeemed: [];
}>();

const accountsStore = useAccountsStore();
const liabilitiesStore = useLiabilitiesStore();
const toastStore = useToastStore();

const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  financial_account_id: '',
  redemption_date: today,
  receipt_reference: '',
});

const quote = ref<GoldPawnRedemptionQuote | null>(null);
const loadingQuote = ref(false);
const redeeming = ref(false);
const errorMessage = ref<string | null>(null);

const accountOptions = computed(() => [
  { value: '', label: 'Select account...' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

async function loadQuote(): Promise<void> {
  if (!props.pledge) return;
  loadingQuote.value = true;
  errorMessage.value = null;
  try {
    quote.value = await liabilitiesStore.fetchPawnRedemptionQuote(
      props.pledge.id,
      form.redemption_date,
    );
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to fetch redemption quote.';
  } finally {
    loadingQuote.value = false;
  }
}

watch(
  () => [props.open, props.pledge] as const,
  ([isOpen, pledge]) => {
    if (isOpen && pledge) {
      form.financial_account_id = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
      form.redemption_date = today;
      form.receipt_reference = '';
      void loadQuote();
    }
  },
);

async function handleRedeem(): Promise<void> {
  if (!props.pledge || !form.financial_account_id) {
    errorMessage.value = 'Select the account paying the redemption amount.';
    return;
  }
  redeeming.value = true;
  errorMessage.value = null;
  try {
    await liabilitiesStore.redeemGoldPawn(props.pledge.id, {
      financial_account_id: Number(form.financial_account_id),
      redemption_date: form.redemption_date,
      receipt_reference: form.receipt_reference.trim() || null,
    });
    toastStore.push({ tone: 'success', message: 'Gold pawn redeemed in full!' });
    emit('redeemed');
    emit('close');
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to redeem gold pawn.';
  } finally {
    redeeming.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open && pledge !== null"
    title="Gold Pawn Redemption Calculator"
    :subtitle="pledge ? `${pledge.lender_name} — Ticket #${pledge.ticket_number}` : ''"
    size="lg"
    @close="emit('close')"
  >
    <div
      v-if="pledge"
      class="space-y-4"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="flex-1">
          <FinDatePicker
            v-model="form.redemption_date"
            label="Target Redemption Date"
          />
        </div>
        <FinButton
          variant="secondary"
          type="button"
          :loading="loadingQuote"
          @click="loadQuote"
        >
          Calculate Payoff
        </FinButton>
      </div>

      <div
        v-if="quote"
        class="space-y-3 rounded-lg border border-amber-400/25 bg-amber-500/10 p-4 text-xs"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="text-amber-200">
            Elapsed: <strong>{{ quote.days_elapsed }}d</strong> &middot; Billable:
            <strong>{{ quote.billable_days }}d</strong>
          </span>
          <FinBadge
            v-if="quote.billable_days > quote.days_elapsed"
            :label="`Minimum ${quote.billable_days}-Day Floor Applied`"
            tone="warning"
          />
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
          <div>
            <span class="block text-white/55">Principal</span>
            <FinMoneyDisplay
              :amount="quote.principal_outstanding"
              :currency-code="quote.currency_code"
              color-mode="neutral"
            />
          </div>
          <div>
            <span class="block text-white/55">Accrued Interest</span>
            <FinMoneyDisplay
              :amount="quote.accrued_interest"
              :currency-code="quote.currency_code"
              color-mode="expense"
            />
          </div>
          <div>
            <span class="block text-white/55">Fees</span>
            <FinMoneyDisplay
              :amount="(Number(quote.unpaid_fees) + Number(quote.ticket_fee)).toFixed(4)"
              :currency-code="quote.currency_code"
              color-mode="expense"
            />
          </div>
          <div>
            <span class="block font-semibold text-white/75">Total Payoff</span>
            <FinMoneyDisplay
              :amount="quote.total_redemption_amount"
              :currency-code="quote.currency_code"
              color-mode="expense"
            />
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinSelect
          v-model="form.financial_account_id"
          label="Pay Redemption From Account"
          :options="accountOptions"
          required
        />
        <FinInput
          v-model="form.receipt_reference"
          label="Redemption Receipt #"
          placeholder="Optional receipt reference"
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
          type="button"
          :loading="redeeming"
          @click="handleRedeem"
        >
          Confirm Redemption
        </FinButton>
      </div>
    </div>
  </FinModal>
</template>
