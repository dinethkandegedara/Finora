<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCheckbox from '@/components/ui/FinCheckbox.vue';
import FinCurrencySelect from '@/components/ui/FinCurrencySelect.vue';
import FinDatePicker from '@/components/ui/FinDatePicker.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinMoneyInput from '@/components/ui/FinMoneyInput.vue';
import FinProgressiveSection from '@/components/ui/FinProgressiveSection.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import {
  ACCOUNT_TYPE_OPTIONS,
  type AccountType,
  type CreateAccountPayload,
  type FinancialAccount,
  type UpdateAccountPayload,
} from '@/types/accounts';
import { FinoraApiError } from '@/types/api';

interface Props {
  open: boolean;
  account?: FinancialAccount | null;
}

const props = withDefaults(defineProps<Props>(), {
  account: null,
});

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void;
  (e: 'saved', account: FinancialAccount): void;
}>();

const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const toastStore = useToastStore();

const isEditMode = computed<boolean>(() => props.account !== null);
const immutableLocked = computed<boolean>(() => Boolean(props.account?.has_ledger_entries));
const modalTitle = computed<string>(() => (isEditMode.value ? 'Edit Financial Account' : 'Add Financial Account'));

const typeOptions: SelectOption[] = ACCOUNT_TYPE_OPTIONS.map((o) => ({
  value: o.value,
  label: o.label,
}));

const compoundingOptions: SelectOption[] = [
  { value: 'simple', label: 'Simple Interest' },
  { value: 'monthly', label: 'Monthly Compounding' },
  { value: 'quarterly', label: 'Quarterly Compounding' },
  { value: 'annually', label: 'Annual Compounding' },
];

const todayIso = new Date().toISOString().slice(0, 10);

const form = reactive({
  name: '',
  account_type: 'bank' as AccountType,
  currency_code: 'USD',
  institution_name: '',
  account_number_masked: '',
  opening_balance: '0.00',
  opening_balance_date: todayIso,
  include_in_net_worth: true,
  include_in_budget_pool: true,
  is_liquid: true,
  // Credit card metadata
  credit_limit: '',
  statement_closing_day: '',
  payment_due_day: '',
  apr_percent: '',
  // Fixed deposit metadata
  principal_amount: '',
  interest_rate_percent: '',
  start_date: todayIso,
  maturity_date: '',
  compounding_frequency: 'simple',
  // Investment metadata
  broker_name: '',
  account_subtype: '',
});

const submitting = ref<boolean>(false);
const errorMessage = ref<string | null>(null);
const fieldErrors = ref<Record<string, string>>({});

function resetForm(): void {
  errorMessage.value = null;
  fieldErrors.value = {};

  if (props.account) {
    const a = props.account;
    const meta = a.metadata ?? {};
    form.name = a.name;
    form.account_type = a.account_type;
    form.currency_code = a.currency_code;
    form.institution_name = a.institution_name ?? '';
    form.account_number_masked = a.account_number_masked ?? '';
    form.opening_balance = a.opening_balance;
    form.opening_balance_date = a.opening_balance_date;
    form.include_in_net_worth = a.include_in_net_worth;
    form.include_in_budget_pool = a.include_in_budget_pool;
    form.is_liquid = a.is_liquid;

    form.credit_limit = typeof meta.credit_limit === 'string' ? meta.credit_limit : '';
    form.statement_closing_day = meta.statement_closing_day != null ? String(meta.statement_closing_day) : '';
    form.payment_due_day = meta.payment_due_day != null ? String(meta.payment_due_day) : '';
    form.apr_percent = typeof meta.apr_percent === 'string' ? meta.apr_percent : '';

    form.principal_amount = typeof meta.principal_amount === 'string' ? meta.principal_amount : '';
    form.interest_rate_percent = typeof meta.interest_rate_percent === 'string' ? meta.interest_rate_percent : '';
    form.start_date = typeof meta.start_date === 'string' ? meta.start_date : todayIso;
    form.maturity_date = typeof meta.maturity_date === 'string' ? meta.maturity_date : '';
    form.compounding_frequency = typeof meta.compounding_frequency === 'string' ? meta.compounding_frequency : 'simple';

    form.broker_name = typeof meta.broker_name === 'string' ? meta.broker_name : '';
    form.account_subtype = typeof meta.account_subtype === 'string' ? meta.account_subtype : '';
    return;
  }

  const baseCurrency = authStore.user?.financial_profile?.base_currency_code ?? 'USD';
  form.name = '';
  form.account_type = 'bank';
  form.currency_code = baseCurrency;
  form.institution_name = '';
  form.account_number_masked = '';
  form.opening_balance = '0.00';
  form.opening_balance_date = todayIso;
  form.include_in_net_worth = true;
  form.include_in_budget_pool = true;
  form.is_liquid = true;
  form.credit_limit = '';
  form.statement_closing_day = '';
  form.payment_due_day = '';
  form.apr_percent = '';
  form.principal_amount = '';
  form.interest_rate_percent = '';
  form.start_date = todayIso;
  form.maturity_date = '';
  form.compounding_frequency = 'simple';
  form.broker_name = '';
  form.account_subtype = '';
}

watch(
  () => [props.open, props.account] as const,
  ([isOpen]) => {
    if (isOpen) {
      resetForm();
    }
  },
  { immediate: true },
);

watch(
  () => form.account_type,
  (type) => {
    if (isEditMode.value) {
      return;
    }
    const isLiquidDefault = !['fixed_deposit', 'investment', 'credit_card'].includes(type);
    form.is_liquid = isLiquidDefault;
    form.include_in_budget_pool = isLiquidDefault;
  },
);

function buildMetadata(): Record<string, unknown> | null {
  if (form.account_type === 'credit_card') {
    const meta: Record<string, unknown> = {};
    if (form.credit_limit.trim() !== '') meta.credit_limit = form.credit_limit.trim();
    if (form.statement_closing_day.trim() !== '') meta.statement_closing_day = Number(form.statement_closing_day);
    if (form.payment_due_day.trim() !== '') meta.payment_due_day = Number(form.payment_due_day);
    if (form.apr_percent.trim() !== '') meta.apr_percent = form.apr_percent.trim();
    return Object.keys(meta).length > 0 ? meta : null;
  }

  if (form.account_type === 'fixed_deposit') {
    const meta: Record<string, unknown> = {
      compounding_frequency: form.compounding_frequency,
    };
    if (form.principal_amount.trim() !== '') meta.principal_amount = form.principal_amount.trim();
    if (form.interest_rate_percent.trim() !== '') meta.interest_rate_percent = form.interest_rate_percent.trim();
    if (form.start_date.trim() !== '') meta.start_date = form.start_date.trim();
    if (form.maturity_date.trim() !== '') meta.maturity_date = form.maturity_date.trim();
    return meta;
  }

  if (form.account_type === 'investment') {
    const meta: Record<string, unknown> = {};
    if (form.broker_name.trim() !== '') meta.broker_name = form.broker_name.trim();
    if (form.account_subtype.trim() !== '') meta.account_subtype = form.account_subtype.trim();
    return Object.keys(meta).length > 0 ? meta : null;
  }

  return null;
}

async function handleSubmit(): Promise<void> {
  errorMessage.value = null;
  fieldErrors.value = {};

  if (!form.name.trim()) {
    fieldErrors.value.name = 'Account name is required.';
    return;
  }

  submitting.value = true;
  try {
    const metadata = buildMetadata();
    let saved: FinancialAccount;

    if (isEditMode.value && props.account) {
      const payload: UpdateAccountPayload = {
        name: form.name.trim(),
        institution_name: form.institution_name.trim() || null,
        account_number_masked: form.account_number_masked.trim() || null,
        include_in_net_worth: form.include_in_net_worth,
        include_in_budget_pool: form.include_in_budget_pool,
        is_liquid: form.is_liquid,
        metadata,
      };
      if (!immutableLocked.value) {
        payload.account_type = form.account_type;
        payload.currency_code = form.currency_code;
      }
      saved = await accountsStore.updateAccount(props.account.id, payload);
      toastStore.success('Account updated', `${saved.name} changes have been saved.`);
    } else {
      const payload: CreateAccountPayload = {
        name: form.name.trim(),
        account_type: form.account_type,
        currency_code: form.currency_code,
        institution_name: form.institution_name.trim() || null,
        account_number_masked: form.account_number_masked.trim() || null,
        opening_balance: form.opening_balance || '0.00',
        opening_balance_date: form.opening_balance_date,
        include_in_net_worth: form.include_in_net_worth,
        include_in_budget_pool: form.include_in_budget_pool,
        is_liquid: form.is_liquid,
        metadata,
      };
      saved = await accountsStore.createAccount(payload);
      toastStore.success('Account created', `${saved.name} is ready for tracking.`);
    }

    emit('saved', saved);
    emit('update:open', false);
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      errorMessage.value = err.message;
      const mapped: Record<string, string> = {};
      for (const [k, msgs] of Object.entries(err.validationErrors)) {
        if (msgs[0]) mapped[k] = msgs[0];
      }
      fieldErrors.value = mapped;
    } else {
      errorMessage.value = err instanceof Error ? err.message : 'Unable to save financial account.';
    }
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    :title="modalTitle"
    size="lg"
    @update:open="emit('update:open', $event)"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
      />

      <div class="grid gap-4 sm:grid-cols-2">
        <FinInput
          v-model="form.name"
          label="Account Name"
          placeholder="e.g., Commercial Bank Savings"
          :error="fieldErrors.name"
          required
        />

        <FinSelect
          v-model="form.account_type"
          label="Account Type"
          :options="typeOptions"
          :disabled="immutableLocked"
          :error="fieldErrors.account_type"
          required
        />
      </div>

      <div class="grid gap-4 sm:grid-cols-2">
        <FinCurrencySelect
          v-model="form.currency_code"
          label="Currency"
          :disabled="immutableLocked"
          :error="fieldErrors.currency_code"
          required
        />

        <FinInput
          v-model="form.institution_name"
          label="Institution / Provider"
          placeholder="e.g., Commercial Bank, Payoneer"
          :error="fieldErrors.institution_name"
        />
      </div>

      <p
        v-if="immutableLocked"
        class="rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] px-3 py-2 text-xs text-[var(--fin-text-muted)]"
      >
        Currency and account type are locked because this account already has posted ledger entries.
      </p>

      <div
        v-if="!isEditMode"
        class="grid gap-4 sm:grid-cols-2"
      >
        <FinMoneyInput
          v-model="form.opening_balance"
          :label="form.account_type === 'credit_card' ? 'Opening Debt Balance' : 'Opening Balance'"
          :currency-code="form.currency_code"
          :allow-negative="true"
          :error="fieldErrors.opening_balance"
        />

        <FinDatePicker
          v-model="form.opening_balance_date"
          label="Opening Balance Date"
          :error="fieldErrors.opening_balance_date"
          required
        />
      </div>

      <!-- Credit Card Metadata -->
      <div
        v-if="form.account_type === 'credit_card'"
        class="space-y-3 rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-4"
      >
        <h4 class="text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-muted)]">
          Credit Card Details
        </h4>
        <div class="grid gap-3 sm:grid-cols-2">
          <FinMoneyInput
            v-model="form.credit_limit"
            label="Credit Limit"
            :currency-code="form.currency_code"
            :error="fieldErrors['metadata.credit_limit']"
          />
          <FinInput
            v-model="form.apr_percent"
            label="APR (%)"
            placeholder="e.g., 24.00"
            :error="fieldErrors['metadata.apr_percent']"
          />
          <FinInput
            v-model="form.statement_closing_day"
            label="Statement Day (1–31)"
            type="number"
            placeholder="e.g., 15"
          />
          <FinInput
            v-model="form.payment_due_day"
            label="Payment Due Day (1–31)"
            type="number"
            placeholder="e.g., 5"
          />
        </div>
      </div>

      <!-- Fixed Deposit Metadata -->
      <div
        v-if="form.account_type === 'fixed_deposit'"
        class="space-y-3 rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-4"
      >
        <h4 class="text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-muted)]">
          Fixed Deposit Terms
        </h4>
        <div class="grid gap-3 sm:grid-cols-2">
          <FinMoneyInput
            v-model="form.principal_amount"
            label="Principal Amount"
            :currency-code="form.currency_code"
          />
          <FinInput
            v-model="form.interest_rate_percent"
            label="Annual Interest Rate (%)"
            placeholder="e.g., 9.50"
          />
          <FinDatePicker
            v-model="form.start_date"
            label="Start Date"
          />
          <FinDatePicker
            v-model="form.maturity_date"
            label="Maturity Date"
          />
          <FinSelect
            v-model="form.compounding_frequency"
            label="Compounding"
            :options="compoundingOptions"
          />
        </div>
      </div>

      <!-- Investment Metadata -->
      <div
        v-if="form.account_type === 'investment'"
        class="space-y-3 rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-4"
      >
        <h4 class="text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-muted)]">
          Brokerage Details
        </h4>
        <div class="grid gap-3 sm:grid-cols-2">
          <FinInput
            v-model="form.broker_name"
            label="Broker / Platform"
            placeholder="e.g., Interactive Brokers"
          />
          <FinInput
            v-model="form.account_subtype"
            label="Account Subtype"
            placeholder="e.g., Equities, Unit Trust"
          />
        </div>
      </div>

      <FinProgressiveSection
        section-key="account-form-advanced"
        label="Inclusion & Display Options"
        description="Control net worth, budget pool, and liquidity classification"
        min-tier="intermediate"
      >
        <div class="space-y-3 pt-2">
          <FinInput
            v-model="form.account_number_masked"
            label="Masked Account Number (Last 4 digits)"
            placeholder="e.g., **** 4821"
          />
          <div class="grid gap-2 sm:grid-cols-3">
            <FinCheckbox
              v-model="form.include_in_net_worth"
              label="Include in Net Worth"
            />
            <FinCheckbox
              v-model="form.include_in_budget_pool"
              label="Include in Budget Pool"
            />
            <FinCheckbox
              v-model="form.is_liquid"
              label="Liquid Funds"
            />
          </div>
        </div>
      </FinProgressiveSection>

      <div class="flex justify-end gap-2 border-t border-[var(--fin-border-subtle)] pt-4">
        <FinButton
          variant="ghost"
          type="button"
          :disabled="submitting"
          @click="emit('update:open', false)"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
          :loading="submitting"
        >
          {{ isEditMode ? 'Save Changes' : 'Create Account' }}
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
