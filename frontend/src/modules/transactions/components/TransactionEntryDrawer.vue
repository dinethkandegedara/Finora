<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCategorySelect from '@/components/ui/FinCategorySelect.vue';
import FinCheckbox from '@/components/ui/FinCheckbox.vue';
import FinDatePicker from '@/components/ui/FinDatePicker.vue';
import FinDrawer from '@/components/ui/FinDrawer.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinMoneyInput from '@/components/ui/FinMoneyInput.vue';
import FinProgressiveSection from '@/components/ui/FinProgressiveSection.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import FinSplitBalancer, { type SplitRowDraft } from '@/components/ui/FinSplitBalancer.vue';
import FinTagInput from '@/components/ui/FinTagInput.vue';
import { defaultDecimalDigitsFor } from '@/composables/useMoneyFormatter';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useCategoriesStore } from '@/stores/categories';
import { useToastStore } from '@/stores/toast';
import { useTransactionsStore } from '@/stores/transactions';
import { FinoraApiError, type ApiSuccessResponse } from '@/types/api';
import type { CategoryDomainType } from '@/types/categories';
import type {
  DuplicateCheckResult,
  TransactionTemplateItem,
  TransactionType,
} from '@/types/transactions';

const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const categoriesStore = useCategoriesStore();
const toastStore = useToastStore();
const transactionsStore = useTransactionsStore();

const coreTypes: Array<{ value: TransactionType; label: string }> = [
  { value: 'expense', label: 'Expense' },
  { value: 'income', label: 'Income' },
  { value: 'transfer', label: 'Transfer' },
  { value: 'refund', label: 'Refund' },
  { value: 'adjustment', label: 'Adjustment' },
];

const todayIso = new Date().toISOString().slice(0, 10);

const templates = ref<TransactionTemplateItem[]>([]);
const selectedTemplateId = ref<string>('');
const duplicateWarning = ref<DuplicateCheckResult | null>(null);
const bypassDuplicateOnce = ref<boolean>(false);

const submitting = ref<boolean>(false);
const errorMessage = ref<string | null>(null);
const fieldErrors = ref<Record<string, string>>({});

const form = reactive({
  transaction_type: 'expense' as TransactionType,
  financial_account_id: '',
  counter_account_id: '',
  category_id: null as number | null,
  transaction_date: todayIso,
  amount: '',
  description: '',
  payee: '',
  notes: '',
  reference_number: '',
  fx_rate_override: '',
  adjustment_direction: 'increase',
  is_split: false,
  splits: [
    { category_id: null, amount: '', memo: '', tag_ids: [] },
    { category_id: null, amount: '', memo: '', tag_ids: [] },
  ] as SplitRowDraft[],
  tag_ids: [] as number[],
  change_reason: '',
});

const isEditMode = computed<boolean>(() => transactionsStore.editingTransaction !== null);

const selectedAccount = computed(
  () => accountsStore.accounts.find((a) => String(a.id) === form.financial_account_id) ?? null,
);

const accountCurrency = computed<string>(
  () => selectedAccount.value?.currency_code ?? authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const baseCurrency = computed<string>(
  () => authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const isForeignCurrency = computed<boolean>(() => accountCurrency.value !== baseCurrency.value);

const categoryDomain = computed<CategoryDomainType>(() => {
  if (form.transaction_type === 'income' || form.transaction_type === 'investment_income') {
    return 'income';
  }
  return 'expense';
});

const accountOptions = computed<SelectOption[]>(() =>
  accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code} · ${a.current_balance})`,
  })),
);

const counterAccountOptions = computed<SelectOption[]>(() =>
  accountsStore.activeAccounts
    .filter((a) => String(a.id) !== form.financial_account_id)
    .map((a) => ({
      value: String(a.id),
      label: `${a.name} (${a.currency_code})`,
    })),
);

const templateOptions = computed<SelectOption[]>(() => [
  { value: '', label: 'Load from template…' },
  ...templates.value.map((t) => ({ value: String(t.id), label: t.name })),
]);

const adjustmentDirOptions: SelectOption[] = [
  { value: 'increase', label: 'Increase Balance' },
  { value: 'decrease', label: 'Decrease Balance' },
];

function toUnits(raw: string, digits: number): bigint {
  const c = raw.trim();
  if (!c || !/^-?\d+(\.\d+)?$/.test(c)) return 0n;
  const [i = '0', f = ''] = c.replace(/^[+-]/, '').split('.');
  return BigInt(i + f.padEnd(digits, '0').slice(0, digits));
}

const isSplitBalanced = computed<boolean>(() => {
  if (!form.is_split) return true;
  const digits = defaultDecimalDigitsFor(accountCurrency.value);
  const target = toUnits(form.amount, digits);
  if (target <= 0n || form.splits.length < 2) return false;
  const sum = form.splits.reduce((acc, s) => acc + toUnits(s.amount, digits), 0n);
  return sum === target && form.splits.every((s) => s.category_id !== null && toUnits(s.amount, digits) > 0n);
});

const hasAdvancedData = computed<boolean>(
  () => form.is_split || isForeignCurrency.value || form.tag_ids.length > 0 || form.notes.trim() !== '',
);

async function loadTemplates(): Promise<void> {
  try {
    const res = await apiClient.get<ApiSuccessResponse<TransactionTemplateItem[]>>('/transaction-templates');
    templates.value = res.data.data;
  } catch {
    templates.value = [];
  }
}

function applyTemplate(tplId: string): void {
  selectedTemplateId.value = tplId;
  const tpl = templates.value.find((t) => String(t.id) === tplId);
  if (!tpl) return;
  form.transaction_type = tpl.transaction_type;
  if (tpl.financial_account_id) form.financial_account_id = String(tpl.financial_account_id);
  if (tpl.counter_account_id) form.counter_account_id = String(tpl.counter_account_id);
  form.category_id = tpl.category_id;
  if (tpl.default_amount) form.amount = tpl.default_amount;
  if (tpl.description) form.description = tpl.description;
  if (tpl.payee) form.payee = tpl.payee;
  if (tpl.notes) form.notes = tpl.notes;
  form.tag_ids = [...tpl.default_tag_ids];
}

function resetForm(): void {
  errorMessage.value = null;
  fieldErrors.value = {};
  duplicateWarning.value = null;
  bypassDuplicateOnce.value = false;
  selectedTemplateId.value = '';

  const editing = transactionsStore.editingTransaction;
  if (editing) {
    form.transaction_type = editing.transaction_type;
    form.financial_account_id = String(editing.financial_account_id);
    form.counter_account_id = editing.counter_account_id ? String(editing.counter_account_id) : '';
    form.category_id = editing.category_id;
    form.transaction_date = editing.transaction_date;
    form.amount = editing.amount;
    form.description = editing.description;
    form.payee = editing.payee ?? '';
    form.notes = editing.notes ?? '';
    form.reference_number = editing.reference_number ?? '';
    form.fx_rate_override = editing.currency_code !== editing.base_currency_code ? editing.fx_rate_to_base : '';
    form.is_split = editing.is_split;
    form.splits =
      editing.splits.length >= 2
        ? editing.splits.map((s) => ({
            category_id: s.category_id,
            amount: s.amount,
            memo: s.memo ?? '',
            tag_ids: s.tags.map((t) => t.id),
          }))
        : [
            { category_id: null, amount: '', memo: '', tag_ids: [] },
            { category_id: null, amount: '', memo: '', tag_ids: [] },
          ];
    form.tag_ids = editing.tags.map((t) => t.id);
    form.change_reason = '';
    return;
  }

  form.transaction_type = 'expense';
  form.financial_account_id = accountsStore.activeAccounts[0]
    ? String(accountsStore.activeAccounts[0].id)
    : '';
  form.counter_account_id = accountsStore.activeAccounts[1]
    ? String(accountsStore.activeAccounts[1].id)
    : '';
  form.category_id = null;
  form.transaction_date = todayIso;
  form.amount = '';
  form.description = '';
  form.payee = '';
  form.notes = '';
  form.reference_number = '';
  form.fx_rate_override = '';
  form.adjustment_direction = 'increase';
  form.is_split = false;
  form.splits = [
    { category_id: null, amount: '', memo: '', tag_ids: [] },
    { category_id: null, amount: '', memo: '', tag_ids: [] },
  ];
  form.tag_ids = [];
  form.change_reason = '';
}

watch(
  () => transactionsStore.entryDrawerOpen,
  async (isOpen) => {
    if (!isOpen) return;
    if (accountsStore.accounts.length === 0) {
      await accountsStore.fetchAccounts().catch(() => undefined);
    }
    if (categoriesStore.flatCategories.length === 0) {
      await categoriesStore.fetchAllFlat(true).catch(() => undefined);
    }
    resetForm();
    void loadTemplates();
  },
  { immediate: true },
);

async function handleSubmit(): Promise<void> {
  errorMessage.value = null;
  fieldErrors.value = {};

  if (!form.financial_account_id || !form.amount.trim() || !form.description.trim()) {
    errorMessage.value = 'Account, amount, and description are required.';
    return;
  }

  if (form.is_split && !isSplitBalanced.value) {
    errorMessage.value = 'Split lines must sum to the exact transaction amount.';
    return;
  }

  submitting.value = true;
  try {
    // Pre-submit duplicate check on create
    if (!isEditMode.value && !bypassDuplicateOnce.value) {
      try {
        const dupRes = await apiClient.post<ApiSuccessResponse<DuplicateCheckResult>>(
          '/transactions/check-duplicates',
          {
            financial_account_id: Number(form.financial_account_id),
            transaction_date: form.transaction_date,
            amount: form.amount.trim(),
            transaction_type: form.transaction_type,
            description: form.description.trim(),
            payee: form.payee.trim() || null,
          },
        );
        if (dupRes.data.data.has_probable_match) {
          duplicateWarning.value = dupRes.data.data;
          submitting.value = false;
          return;
        }
      } catch {
        // Non-blocking if duplicate check fails
      }
    }

    const payload: Record<string, unknown> = {
      transaction_type: form.transaction_type,
      financial_account_id: Number(form.financial_account_id),
      transaction_date: form.transaction_date,
      amount: form.amount.trim(),
      description: form.description.trim(),
      payee: form.payee.trim() || null,
      notes: form.notes.trim() || null,
      reference_number: form.reference_number.trim() || null,
      tag_ids: form.tag_ids,
      is_split: form.is_split,
    };

    if (form.transaction_type === 'transfer') {
      payload.counter_account_id = form.counter_account_id ? Number(form.counter_account_id) : null;
    } else if (form.transaction_type === 'adjustment') {
      payload.adjustment_direction = form.adjustment_direction;
    } else if (form.is_split) {
      payload.splits = form.splits.map((s) => ({
        category_id: s.category_id,
        amount: s.amount.trim(),
        memo: s.memo.trim() || null,
        tag_ids: s.tag_ids,
      }));
    } else {
      payload.category_id = form.category_id;
    }

    if (isForeignCurrency.value && form.fx_rate_override.trim()) {
      payload.fx_rate_override = form.fx_rate_override.trim();
    }

    if (isEditMode.value && transactionsStore.editingTransaction) {
      if (form.change_reason.trim()) payload.change_reason = form.change_reason.trim();
      await transactionsStore.updateTransaction(transactionsStore.editingTransaction.id, payload);
      toastStore.success('Transaction updated', 'Ledger and account balances updated.');
    } else {
      await transactionsStore.createTransaction(payload);
      toastStore.success('Transaction posted', 'Balanced double-entry recorded.');
    }

    await Promise.all([
      accountsStore.fetchAccounts().catch(() => undefined),
      accountsStore.fetchSummary().catch(() => undefined),
    ]);

    transactionsStore.entryDrawerOpen = false;
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      errorMessage.value = err.message;
      const mapped: Record<string, string> = {};
      for (const [k, msgs] of Object.entries(err.validationErrors)) {
        if (msgs[0]) mapped[k] = msgs[0];
      }
      fieldErrors.value = mapped;
    } else {
      errorMessage.value = err instanceof Error ? err.message : 'Unable to save transaction.';
    }
  } finally {
    submitting.value = false;
  }
}

function postAnyway(): void {
  bypassDuplicateOnce.value = true;
  duplicateWarning.value = null;
  void handleSubmit();
}
</script>

<template>
  <FinDrawer
    :open="transactionsStore.entryDrawerOpen"
    :title="isEditMode ? 'Edit Transaction' : 'New Transaction'"
    @close="transactionsStore.entryDrawerOpen = false"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
      />

      <!-- Duplicate Warning Banner -->
      <div
        v-if="duplicateWarning"
        class="space-y-2 rounded-xl border border-amber-400/50 bg-amber-500/15 p-3 text-xs text-amber-100"
        role="alert"
      >
        <p class="font-semibold">
          Possible Duplicate Transaction Detected
        </p>
        <p>
          A similar {{ duplicateWarning.matches[0]?.amount }} {{ duplicateWarning.matches[0]?.currency_code }} entry ("{{ duplicateWarning.matches[0]?.description }}") already exists on {{ duplicateWarning.matches[0]?.transaction_date }}.
        </p>
        <div class="flex gap-2 pt-1">
          <FinButton
            variant="primary"
            size="sm"
            type="button"
            @click="postAnyway"
          >
            Post Anyway
          </FinButton>
          <FinButton
            variant="ghost"
            size="sm"
            type="button"
            @click="duplicateWarning = null"
          >
            Review
          </FinButton>
        </div>
      </div>

      <!-- Template Quick Load -->
      <FinSelect
        v-if="!isEditMode && templates.length > 0"
        :model-value="selectedTemplateId"
        label="Quick Template"
        :options="templateOptions"
        @update:model-value="applyTemplate(String($event))"
      />

      <!-- Segmented Type Picker -->
      <div
        v-if="!isEditMode"
        class="grid grid-cols-5 gap-1 rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-1"
        role="radiogroup"
        aria-label="Transaction type"
      >
        <button
          v-for="t in coreTypes"
          :key="t.value"
          type="button"
          class="rounded-md px-2 py-1.5 text-xs font-medium transition"
          :class="
            form.transaction_type === t.value
              ? 'bg-sky-600 text-white shadow'
              : 'text-[var(--fin-text-secondary)] hover:text-white'
          "
          @click="
            form.transaction_type = t.value;
            if (t.value === 'transfer' || t.value === 'adjustment') form.is_split = false;
          "
        >
          {{ t.label }}
        </button>
      </div>

      <!-- Essential 4-Field Surface -->
      <div class="grid gap-3 sm:grid-cols-2">
        <FinMoneyInput
          v-model="form.amount"
          :label="`Amount (${accountCurrency})`"
          :currency-code="accountCurrency"
          :error="fieldErrors.amount"
          required
        />
        <FinDatePicker
          v-model="form.transaction_date"
          label="Date"
          :error="fieldErrors.transaction_date"
          required
        />
      </div>

      <FinSelect
        v-model="form.financial_account_id"
        :label="form.transaction_type === 'transfer' ? 'From Account' : 'Account'"
        :options="accountOptions"
        :error="fieldErrors.financial_account_id"
        required
      />

      <FinSelect
        v-if="form.transaction_type === 'transfer'"
        v-model="form.counter_account_id"
        label="To Account"
        :options="counterAccountOptions"
        required
      />

      <FinSelect
        v-else-if="form.transaction_type === 'adjustment'"
        v-model="form.adjustment_direction"
        label="Adjustment Direction"
        :options="adjustmentDirOptions"
      />

      <FinCategorySelect
        v-else-if="!form.is_split"
        v-model="form.category_id"
        :domain-type="categoryDomain"
        label="Category"
        :error="fieldErrors.category_id"
      />

      <div class="grid gap-3 sm:grid-cols-2">
        <FinInput
          v-model="form.description"
          label="Description"
          placeholder="e.g., Supermarket Groceries"
          :error="fieldErrors.description"
          required
        />
        <FinInput
          v-model="form.payee"
          label="Payee / Merchant"
          placeholder="e.g., Keells Super"
        />
      </div>

      <!-- Progressive Disclosure Advanced Section -->
      <FinProgressiveSection
        section-key="transaction-entry-advanced"
        label="Splits, Tags, FX & Notes"
        description="Split across multiple categories, attach tags, or override FX rate"
        :has-populated-data="hasAdvancedData"
        min-tier="intermediate"
      >
        <div class="space-y-3 pt-2">
          <FinCheckbox
            v-if="['expense', 'income', 'refund'].includes(form.transaction_type)"
            v-model="form.is_split"
            label="Split across multiple categories"
          />

          <FinSplitBalancer
            v-if="form.is_split"
            v-model="form.splits"
            :target-amount="form.amount || '0'"
            :currency-code="accountCurrency"
            :domain-type="categoryDomain"
          />

          <FinTagInput v-model="form.tag_ids" />

          <FinInput
            v-if="isForeignCurrency"
            v-model="form.fx_rate_override"
            :label="`FX Rate Override (${accountCurrency} → ${baseCurrency})`"
            placeholder="Leave blank to use latest historical rate"
          />

          <div class="grid gap-3 sm:grid-cols-2">
            <FinInput
              v-model="form.reference_number"
              label="Reference #"
              placeholder="Receipt or cheque number"
            />
            <FinInput
              v-model="form.notes"
              label="Notes"
              placeholder="Optional memo"
            />
          </div>

          <FinInput
            v-if="isEditMode"
            v-model="form.change_reason"
            label="Reason for Edit (Audit Trail)"
            placeholder="e.g., Corrected receipt amount"
          />
        </div>
      </FinProgressiveSection>

      <div class="flex justify-end gap-2 border-t border-[var(--fin-border-subtle)] pt-4">
        <FinButton
          variant="ghost"
          type="button"
          :disabled="submitting"
          @click="transactionsStore.entryDrawerOpen = false"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
          :loading="submitting"
          :disabled="form.is_split && !isSplitBalanced"
        >
          {{ isEditMode ? 'Save Changes' : 'Post Transaction' }}
        </FinButton>
      </div>
    </form>
  </FinDrawer>
</template>
