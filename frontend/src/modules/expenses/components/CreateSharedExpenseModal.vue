<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinCategorySelect,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useExpensesStore } from '@/stores/expenses';
import { useToastStore } from '@/stores/toast';

interface ParticipantDraft {
  participant_name: string;
  participant_contact: string;
  share_amount: string;
}

interface Props {
  open: boolean;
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
const categoryId = ref<number | null>(null);
const transactionDate = ref(new Date().toISOString().slice(0, 10));
const totalAmount = ref('');
const description = ref('');
const splitMode = ref<'equal_split' | 'exact_amounts' | 'full_reimbursable'>('equal_split');
const personalShareAmount = ref('');
const participants = ref<ParticipantDraft[]>([{ participant_name: '', participant_contact: '', share_amount: '' }]);

const splitModeOptions = [
  { value: 'equal_split', label: 'Equal Split (You + Participants)' },
  { value: 'exact_amounts', label: 'Exact Amounts' },
  { value: 'full_reimbursable', label: '100% Reimbursable (Work / Group)' },
];

const accountOptions = computed(() =>
  accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
);

const currencyCode = computed(() => {
  const acc = accountsStore.activeAccounts.find((a) => String(a.id) === accountId.value);
  return acc?.currency_code ?? 'USD';
});

const livePreview = computed(() => {
  const total = Number.parseFloat(totalAmount.value) || 0;
  const activeCount = participants.value.filter((p) => p.participant_name.trim() !== '').length || participants.value.length;

  if (splitMode.value === 'full_reimbursable') {
    return { personal: '0.0000', reimbursable: total.toFixed(4) };
  }
  if (splitMode.value === 'equal_split') {
    const parts = activeCount + 1;
    const each = parts > 0 ? total / parts : 0;
    const reimb = each * activeCount;
    const personal = Math.max(0, total - reimb);
    return { personal: personal.toFixed(4), reimbursable: reimb.toFixed(4) };
  }
  const reimb = participants.value.reduce((acc, p) => acc + (Number.parseFloat(p.share_amount) || 0), 0);
  const personal = Number.parseFloat(personalShareAmount.value) || Math.max(0, total - reimb);
  return { personal: personal.toFixed(4), reimbursable: reimb.toFixed(4) };
});

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      return;
    }
    errorMessage.value = null;
    accountId.value = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
    categoryId.value = null;
    transactionDate.value = new Date().toISOString().slice(0, 10);
    totalAmount.value = '';
    description.value = '';
    splitMode.value = 'equal_split';
    personalShareAmount.value = '';
    participants.value = [{ participant_name: '', participant_contact: '', share_amount: '' }];
  },
  { immediate: true },
);

function addParticipant(): void {
  participants.value = [
    ...participants.value,
    { participant_name: '', participant_contact: '', share_amount: '' },
  ];
}

function removeParticipant(idx: number): void {
  if (participants.value.length <= 1) {
    return;
  }
  participants.value = participants.value.filter((_, i) => i !== idx);
}

async function handleSubmit(): Promise<void> {
  const validParticipants = participants.value.filter((p) => p.participant_name.trim() !== '');
  if (!accountId.value || !categoryId.value || !totalAmount.value || !description.value.trim() || validParticipants.length === 0) {
    errorMessage.value = 'Account, category, description, total amount, and at least one participant are required.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    const payload: Record<string, unknown> = {
      financial_account_id: Number(accountId.value),
      category_id: categoryId.value,
      transaction_date: transactionDate.value,
      total_amount: totalAmount.value,
      description: description.value.trim(),
      split_mode: splitMode.value,
      include_self: splitMode.value !== 'full_reimbursable',
      personal_share_amount: splitMode.value === 'exact_amounts' ? personalShareAmount.value || '0' : undefined,
      participants: validParticipants.map((p) => ({
        participant_name: p.participant_name.trim(),
        participant_contact: p.participant_contact.trim() || null,
        share_amount: splitMode.value === 'exact_amounts' ? p.share_amount : undefined,
      })),
    };

    await expensesStore.createSharedExpense(payload);
    toastStore.push({ tone: 'success', message: 'Shared expense posted and receivable splits created.' });
    await Promise.all([accountsStore.fetchAccounts(), expensesStore.fetchAnalytics()]);
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to post shared expense.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Add Shared / Reimbursable Expense"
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
        <FinInput
          v-model="description"
          label="Description"
          placeholder="e.g., Group Dinner or Client Hotel"
          required
        />
        <FinDatePicker
          v-model="transactionDate"
          label="Date Paid"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinMoneyInput
          v-model="totalAmount"
          label="Total Amount Paid"
          :currency-code="currencyCode"
          required
        />
        <FinSelect
          v-model="accountId"
          label="Paid From Account"
          :options="accountOptions"
          required
        />
        <FinCategorySelect
          v-model="categoryId"
          label="Expense Category"
          domain-type="expense"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinSelect
          v-model="splitMode"
          label="Split Mode"
          :options="splitModeOptions"
          required
        />
        <FinMoneyInput
          v-if="splitMode === 'exact_amounts'"
          v-model="personalShareAmount"
          label="Your Personal Share"
          :currency-code="currencyCode"
        />
      </div>

      <!-- Participants -->
      <div class="space-y-2 rounded-lg border border-[var(--fin-border)] p-3">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold text-[var(--fin-text-secondary)]">Who Owes You</span>
          <FinButton
            variant="ghost"
            size="sm"
            type="button"
            @click="addParticipant"
          >
            <i class="zmdi zmdi-plus" /> Add Participant
          </FinButton>
        </div>

        <div
          v-for="(p, idx) in participants"
          :key="idx"
          class="grid grid-cols-1 gap-2 sm:grid-cols-12"
        >
          <div :class="splitMode === 'exact_amounts' ? 'sm:col-span-4' : 'sm:col-span-6'">
            <FinInput
              v-model="p.participant_name"
              label="Participant / Employer"
              placeholder="e.g., Alex or Employer Corp"
              required
            />
          </div>
          <div :class="splitMode === 'exact_amounts' ? 'sm:col-span-4' : 'sm:col-span-5'">
            <FinInput
              v-model="p.participant_contact"
              label="Contact (Optional)"
              placeholder="Email or phone"
            />
          </div>
          <div
            v-if="splitMode === 'exact_amounts'"
            class="sm:col-span-3"
          >
            <FinMoneyInput
              v-model="p.share_amount"
              label="Their Share"
              :currency-code="currencyCode"
              required
            />
          </div>
          <div class="flex items-end sm:col-span-1">
            <FinButton
              v-if="participants.length > 1"
              variant="ghost"
              size="sm"
              type="button"
              aria-label="Remove participant"
              @click="removeParticipant(idx)"
            >
              <i class="zmdi zmdi-close text-rose-400" />
            </FinButton>
          </div>
        </div>
      </div>

      <!-- Live Split Preview -->
      <div class="grid grid-cols-2 gap-3 rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-3 text-xs">
        <div>
          <p class="text-[var(--fin-text-muted)]">
            Your Personal Expense
          </p>
          <p class="mt-0.5 font-mono font-semibold">
            <FinMoneyDisplay
              :amount="livePreview.personal"
              :currency-code="currencyCode"
              color-mode="expense"
            />
          </p>
        </div>
        <div>
          <p class="text-[var(--fin-text-muted)]">
            Total Owed by Others (Receivable)
          </p>
          <p class="mt-0.5 font-mono font-semibold">
            <FinMoneyDisplay
              :amount="livePreview.reimbursable"
              :currency-code="currencyCode"
              color-mode="income"
            />
          </p>
        </div>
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
          :loading="busy"
          data-testid="submit-shared-expense-btn"
        >
          Post Shared Expense
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
