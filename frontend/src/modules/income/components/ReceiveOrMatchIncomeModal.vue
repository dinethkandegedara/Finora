<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinDatePicker,
  FinEmptyState,
  FinErrorBanner,
  FinModal,
  FinMoneyInput,
  FinSelect,
  FinTabs,
  FinTextarea,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { useAccountsStore } from '@/stores/accounts';
import { useIncomeStore } from '@/stores/income';
import { useToastStore } from '@/stores/toast';
import type { ExpectedIncomeItem } from '@/types/income';

interface Props {
  open: boolean;
  expectedItem: ExpectedIncomeItem | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'completed'): void;
}>();

const accountsStore = useAccountsStore();
const incomeStore = useIncomeStore();
const toastStore = useToastStore();

const mode = ref<'receive' | 'match'>('receive');
const busy = ref(false);
const errorMessage = ref<string | null>(null);

const financialAccountId = ref('');
const receivedDate = ref(new Date().toISOString().slice(0, 10));
const grossAmount = ref('');
const notes = ref('');
const selectedRecordId = ref('');

const tabs = [
  { id: 'receive', label: 'Post New Receipt' },
  { id: 'match', label: 'Link Existing Deposit' },
];

const accountOptions = computed(() =>
  accountsStore.activeAccounts
    .filter((a) => !props.expectedItem || a.currency_code === props.expectedItem.currency_code)
    .map((a) => ({
      value: String(a.id),
      label: `${a.name} (${a.currency_code})`,
    })),
);

const unmatchedRecords = computed(() =>
  incomeStore.records.filter(
    (r) =>
      r.transaction_status !== 'voided' &&
      r.expected_income_id === null &&
      (!props.expectedItem || r.currency_code === props.expectedItem.currency_code),
  ),
);

const unmatchedRecordOptions = computed(() =>
  unmatchedRecords.value.map((r) => ({
    value: String(r.id),
    label: `${r.received_date} — ${r.income_source?.name ?? 'Income'} (${formatDecimalMoney(r.net_amount, { currencyCode: r.currency_code })})`,
  })),
);

watch(
  () => [props.open, props.expectedItem] as const,
  ([isOpen, item]) => {
    if (!isOpen || !item) {
      return;
    }
    mode.value = 'receive';
    errorMessage.value = null;
    receivedDate.value = new Date().toISOString().slice(0, 10);
    notes.value = '';
    selectedRecordId.value = unmatchedRecordOptions.value[0]?.value ?? '';

    const defaultAcc = item.income_source?.default_financial_account_id;
    const matchingAccounts = accountsStore.activeAccounts.filter((a) => a.currency_code === item.currency_code);
    financialAccountId.value = defaultAcc
      ? String(defaultAcc)
      : matchingAccounts[0]
        ? String(matchingAccounts[0].id)
        : '';

    const exp = Number(item.expected_net_amount);
    const rec = Number(item.received_net_amount);
    const remaining = Math.max(0, exp - rec);
    grossAmount.value = remaining > 0 ? remaining.toFixed(2) : item.expected_gross_amount;
  },
  { immediate: true },
);

async function handleReceive(): Promise<void> {
  if (!props.expectedItem || !financialAccountId.value || !grossAmount.value) {
    errorMessage.value = 'Deposit account and receipt amount are required.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    await incomeStore.receiveExpectedIncome(props.expectedItem.id, {
      financial_account_id: Number(financialAccountId.value),
      received_date: receivedDate.value,
      gross_amount: grossAmount.value,
      notes: notes.value.trim() || null,
    });
    toastStore.push({ tone: 'success', message: 'Income receipt posted and pipeline updated.' });
    await Promise.all([accountsStore.fetchAccounts(), incomeStore.fetchAnalytics(), incomeStore.fetchForecast(6)]);
    emit('completed');
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to record receipt.';
  } finally {
    busy.value = false;
  }
}

async function handleMatch(): Promise<void> {
  if (!props.expectedItem || !selectedRecordId.value) {
    errorMessage.value = 'Select an existing unmatched income record to link.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    await incomeStore.matchExpectedRecord(props.expectedItem.id, Number(selectedRecordId.value));
    toastStore.push({ tone: 'success', message: 'Existing deposit matched (no duplicate cash posted).' });
    await Promise.all([incomeStore.fetchRecords(), incomeStore.fetchForecast(6)]);
    emit('completed');
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to match deposit.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    :title="props.expectedItem ? `Receive / Match — ${props.expectedItem.title}` : 'Receive / Match Income'"
    @close="emit('close')"
  >
    <div
      v-if="props.expectedItem"
      class="space-y-4"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <FinTabs
        :model-value="mode"
        :items="tabs"
        @update:model-value="mode = $event as 'receive' | 'match'"
      />

      <!-- Tab 1: Post New Receipt -->
      <form
        v-if="mode === 'receive'"
        class="space-y-4"
        @submit.prevent="handleReceive"
      >
        <FinSelect
          v-model="financialAccountId"
          label="Deposit Account"
          :options="accountOptions"
          required
        />

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinMoneyInput
            v-model="grossAmount"
            label="Amount Received (Partial or Full)"
            :currency-code="props.expectedItem.currency_code"
            required
          />
          <FinDatePicker
            v-model="receivedDate"
            label="Received Date"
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
            data-testid="confirm-receive-btn"
          >
            Post Receipt
          </FinButton>
        </div>
      </form>

      <!-- Tab 2: Match Existing Income Record -->
      <form
        v-else
        class="space-y-4"
        @submit.prevent="handleMatch"
      >
        <p class="rounded-lg border border-emerald-400/30 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-200">
          Linking an existing deposit marks this expected income received <strong>without</strong> creating a duplicate ledger entry.
        </p>

        <FinEmptyState
          v-if="unmatchedRecordOptions.length === 0"
          title="No unmatched income records"
          description="All posted income records in this currency are already matched, or none exist yet."
        />

        <template v-else>
          <FinSelect
            v-model="selectedRecordId"
            label="Unmatched Income Record"
            :options="unmatchedRecordOptions"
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
              type="submit"
              :loading="busy"
              data-testid="confirm-match-btn"
            >
              Link Existing Deposit
            </FinButton>
          </div>
        </template>
      </form>
    </div>
  </FinModal>
</template>
