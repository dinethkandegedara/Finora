<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinCheckbox,
  FinConfirmDialog,
  FinCurrencySelect,
  FinDatePicker,
  FinEmptyState,
  FinErrorBanner,
  FinInput,
  FinMetricStrip,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  FinProgressBar,
  FinSelect,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { useAccountsStore } from '@/stores/accounts';
import { useLiabilitiesStore } from '@/stores/liabilities';
import { useToastStore } from '@/stores/toast';
import type { DebtReceivableItem } from '@/types/liabilities';

const props = defineProps<{
  defaultCurrency: string;
}>();

const accountsStore = useAccountsStore();
const liabilitiesStore = useLiabilitiesStore();
const toastStore = useToastStore();

const today = new Date().toISOString().slice(0, 10);

const showCreateModal = ref(false);
const repayTarget = ref<DebtReceivableItem | null>(null);
const writeOffTarget = ref<DebtReceivableItem | null>(null);
const saving = ref(false);
const errorMessage = ref<string | null>(null);

const createForm = reactive({
  counterparty_name: '',
  counterparty_contact: '',
  currency_code: props.defaultCurrency || 'USD',
  principal_lent: '',
  lent_date: today,
  due_date: '',
  is_existing_receivable: false,
  financial_account_id: '',
});

const repayForm = reactive({
  financial_account_id: '',
  payment_date: today,
  principal_received: '',
  interest_received: '0',
});

const payload = computed(() => liabilitiesStore.receivablesPayload);
const receivables = computed(() => payload.value?.receivables ?? []);

const accountOptions = computed(() => [
  { value: '', label: 'Select account...' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

const kpiItems = computed<MetricStripItem[]>(() => {
  const s = payload.value?.summary;
  const cur = props.defaultCurrency;
  return [
    {
      id: 'lent-outstanding',
      label: 'Total Lent Outstanding',
      value: formatDecimalMoney(s?.total_outstanding ?? '0', { currencyCode: cur }),
      caption: 'Tracked as Asset (not Expense)',
      tone: 'income',
    },
    {
      id: 'active-counterparties',
      label: 'Active Counterparties',
      value: String(s?.active_count ?? 0),
      caption: 'Open personal loans lent',
      tone: 'transfer',
    },
    {
      id: 'overdue-receivables',
      label: 'Overdue Receivables',
      value: String(s?.overdue_count ?? 0),
      caption: 'Past due date',
      tone: (s?.overdue_count ?? 0) > 0 ? 'danger' : 'neutral',
    },
    {
      id: 'total-lent',
      label: 'Total Principal Lent',
      value: formatDecimalMoney(s?.total_lent ?? '0', { currencyCode: cur }),
      caption: 'Active agreements',
      tone: 'neutral',
    },
  ];
});

function repaidPct(item: DebtReceivableItem): number {
  const lent = Number(item.principal_lent) || 0;
  if (lent <= 0) return 0;
  const repaid = Math.max(0, lent - (Number(item.principal_outstanding) || 0));
  return Math.min(100, Math.round((repaid / lent) * 100));
}

function openCreate(): void {
  createForm.counterparty_name = '';
  createForm.counterparty_contact = '';
  createForm.currency_code = props.defaultCurrency || 'USD';
  createForm.principal_lent = '';
  createForm.lent_date = today;
  createForm.due_date = '';
  createForm.is_existing_receivable = false;
  createForm.financial_account_id = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
  errorMessage.value = null;
  showCreateModal.value = true;
}

function openRepay(item: DebtReceivableItem): void {
  repayTarget.value = item;
  repayForm.financial_account_id = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
  repayForm.payment_date = today;
  repayForm.principal_received = item.principal_outstanding;
  repayForm.interest_received = '0';
  errorMessage.value = null;
}

async function handleCreate(): Promise<void> {
  if (!createForm.counterparty_name.trim() || Number(createForm.principal_lent) <= 0) {
    errorMessage.value = 'Counterparty name and positive amount are required.';
    return;
  }
  saving.value = true;
  errorMessage.value = null;
  try {
    await liabilitiesStore.createReceivable({
      counterparty_name: createForm.counterparty_name.trim(),
      counterparty_contact: createForm.counterparty_contact.trim() || null,
      currency_code: createForm.currency_code,
      principal_lent: createForm.principal_lent,
      lent_date: createForm.lent_date,
      due_date: createForm.due_date || null,
      is_existing_receivable: createForm.is_existing_receivable,
      financial_account_id:
        !createForm.is_existing_receivable && createForm.financial_account_id
          ? Number(createForm.financial_account_id)
          : null,
    });
    showCreateModal.value = false;
    toastStore.push({ tone: 'success', message: 'Money lent receivable recorded.' });
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to record money lent.';
  } finally {
    saving.value = false;
  }
}

async function handleRepay(): Promise<void> {
  if (!repayTarget.value || !repayForm.financial_account_id) {
    errorMessage.value = 'Select a deposit account.';
    return;
  }
  saving.value = true;
  errorMessage.value = null;
  try {
    await liabilitiesStore.recordReceivableRepayment(repayTarget.value.id, {
      financial_account_id: Number(repayForm.financial_account_id),
      payment_date: repayForm.payment_date,
      principal_received: repayForm.principal_received || '0',
      interest_received: repayForm.interest_received || '0',
    });
    repayTarget.value = null;
    toastStore.push({ tone: 'success', message: 'Repayment received and posted to ledger.' });
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to record repayment.';
  } finally {
    saving.value = false;
  }
}

async function confirmWriteOff(): Promise<void> {
  if (!writeOffTarget.value) return;
  try {
    await liabilitiesStore.writeOffReceivable(writeOffTarget.value.id, today, 'Written off as uncollectible bad debt');
    toastStore.push({ tone: 'success', message: 'Uncollectible balance written off to Bad Debt Expense.' });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to write off receivable.',
    });
  } finally {
    writeOffTarget.value = null;
  }
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex justify-end">
      <FinButton
        variant="primary"
        size="sm"
        @click="openCreate"
      >
        <i class="zmdi zmdi-plus mr-1" /> Lend Money / Record Receivable
      </FinButton>
    </div>

    <FinMetricStrip :items="kpiItems" />

    <div
      v-if="receivables.length > 0"
      class="grid grid-cols-1 gap-4 md:grid-cols-2"
    >
      <FinCard
        v-for="item in receivables"
        :key="item.id"
      >
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="text-sm font-semibold text-white">{{ item.counterparty_name }}</h3>
            <p class="mt-0.5 text-xs text-white/55">
              Lent {{ item.lent_date }}
              <span v-if="item.due_date">&middot; Due {{ item.due_date }}</span>
            </p>
          </div>
          <FinBadge
            :label="item.status.replace('_', ' ')"
            :tone="
              item.status === 'repaid'
                ? 'income'
                : item.status === 'written_off'
                  ? 'danger'
                  : 'warning'
            "
          />
        </div>

        <div class="mt-4">
          <div class="mb-1 flex justify-between text-[11px] text-white/60">
            <span>Repayment Progress</span>
            <span>{{ repaidPct(item) }}%</span>
          </div>
          <FinProgressBar
            :value-pct="repaidPct(item)"
            :show-overflow="false"
          />
        </div>

        <div class="mt-3 grid grid-cols-2 gap-2 text-xs">
          <div>
            <span class="block text-white/50">Outstanding</span>
            <FinMoneyDisplay
              :amount="item.principal_outstanding"
              :currency-code="item.currency_code"
              color-mode="income"
            />
          </div>
          <div class="text-right">
            <span class="block text-white/50">Original Lent</span>
            <FinMoneyDisplay
              :amount="item.principal_lent"
              :currency-code="item.currency_code"
              color-mode="neutral"
            />
          </div>
        </div>

        <div
          v-if="['active', 'partial'].includes(item.status)"
          class="mt-4 flex justify-end gap-2 border-t border-white/10 pt-3"
        >
          <FinButton
            variant="secondary"
            size="sm"
            @click="writeOffTarget = item"
          >
            Write Off Bad Debt
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            @click="openRepay(item)"
          >
            Record Repayment
          </FinButton>
        </div>
      </FinCard>
    </div>

    <FinEmptyState
      v-else
      icon="zmdi zmdi-accounts"
      title="No money lent receivables tracked"
      description="Track money lent to friends or family as a Receivable asset so it never distorts your personal expenses."
      action-label="Record Money Lent"
      @action="openCreate"
    />

    <!-- Create Receivable Modal -->
    <FinModal
      :open="showCreateModal"
      title="Record Money Lent to Others"
      subtitle="Lending money converts Cash to a Receivable asset without inflating Expenses."
      size="md"
      @close="showCreateModal = false"
    >
      <form
        class="space-y-4"
        @submit.prevent="handleCreate"
      >
        <FinErrorBanner
          v-if="errorMessage"
          :message="errorMessage"
          :dismissible="true"
          @dismiss="errorMessage = null"
        />

        <FinInput
          v-model="createForm.counterparty_name"
          label="Borrower / Counterparty Name"
          placeholder="e.g., Kasun Perera"
          required
        />

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinCurrencySelect
            v-model="createForm.currency_code"
            label="Currency"
            required
          />
          <FinMoneyInput
            v-model="createForm.principal_lent"
            label="Amount Lent"
            :currency-code="createForm.currency_code"
            required
          />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinDatePicker
            v-model="createForm.lent_date"
            label="Date Lent"
            required
          />
          <FinDatePicker
            v-model="createForm.due_date"
            label="Expected Due Date (optional)"
          />
        </div>

        <FinCheckbox
          v-model="createForm.is_existing_receivable"
          label="Existing Receivable (Lent before Finora)"
          description="Uncheck to deduct the lent amount from one of your accounts."
        />

        <FinSelect
          v-if="!createForm.is_existing_receivable"
          v-model="createForm.financial_account_id"
          label="Lent From Account"
          :options="accountOptions"
          required
        />

        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            variant="ghost"
            type="button"
            @click="showCreateModal = false"
          >
            Cancel
          </FinButton>
          <FinButton
            variant="primary"
            type="submit"
            :loading="saving"
          >
            Save Receivable
          </FinButton>
        </div>
      </form>
    </FinModal>

    <!-- Record Repayment Modal -->
    <FinModal
      :open="repayTarget !== null"
      title="Record Receivable Repayment"
      :subtitle="repayTarget ? `From ${repayTarget.counterparty_name}` : ''"
      size="sm"
      @close="repayTarget = null"
    >
      <form
        v-if="repayTarget"
        class="space-y-4"
        @submit.prevent="handleRepay"
      >
        <FinErrorBanner
          v-if="errorMessage"
          :message="errorMessage"
          :dismissible="true"
          @dismiss="errorMessage = null"
        />

        <FinSelect
          v-model="repayForm.financial_account_id"
          label="Deposit Into Account"
          :options="accountOptions"
          required
        />

        <FinDatePicker
          v-model="repayForm.payment_date"
          label="Repayment Date"
          required
        />

        <FinMoneyInput
          v-model="repayForm.principal_received"
          label="Principal Received"
          :currency-code="repayTarget.currency_code"
          required
        />

        <FinMoneyInput
          v-model="repayForm.interest_received"
          label="Optional Interest Received"
          :currency-code="repayTarget.currency_code"
        />

        <div class="flex justify-end gap-2 pt-2">
          <FinButton
            variant="ghost"
            type="button"
            @click="repayTarget = null"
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
    </FinModal>

    <FinConfirmDialog
      :open="writeOffTarget !== null"
      title="Write Off Uncollectible Receivable?"
      impact-summary="The remaining principal will be permanently posted as a Bad Debt Expense, reducing your Net Worth."
      confirm-label="Write Off Bad Debt"
      tier="standard"
      @cancel="writeOffTarget = null"
      @confirm="confirmWriteOff"
    />
  </div>
</template>
