<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCheckbox,
  FinCurrencySelect,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  FinProgressiveSection,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useLiabilitiesStore } from '@/stores/liabilities';
import { useToastStore } from '@/stores/toast';
import type {
  CompoundingFrequency,
  DayCountBasis,
  InterestConvention,
  LiabilityType,
  PaymentFrequency,
  PrepaymentMode,
  SchedulePreviewPayload,
} from '@/types/liabilities';

const props = defineProps<{
  open: boolean;
  defaultCurrency: string;
}>();

const emit = defineEmits<{
  close: [];
  created: [];
}>();

const accountsStore = useAccountsStore();
const liabilitiesStore = useLiabilitiesStore();
const toastStore = useToastStore();

const typeOptions = [
  { value: 'personal_loan', label: 'Personal Loan' },
  { value: 'vehicle_lease', label: 'Vehicle Lease' },
  { value: 'mortgage', label: 'Mortgage / Home Loan' },
  { value: 'credit_card', label: 'Credit Card Debt' },
  { value: 'borrowed_money', label: 'Borrowed Money (Informal)' },
  { value: 'business_personal_liability', label: 'Business-Related Personal Liability' },
  { value: 'custom', label: 'Custom Liability' },
];

const conventionOptions = [
  { value: 'reducing_balance', label: 'Reducing Balance (Standard EMI)' },
  { value: 'flat_rate', label: 'Flat-Rate Loan / Lease (with Effective APR)' },
  { value: 'simple', label: 'Simple Interest' },
  { value: 'compound', label: 'Compound Interest' },
  { value: 'fixed_fee', label: 'Fixed Fee / 0% Markup' },
  { value: 'daily_accrual', label: 'Daily Accrual' },
  { value: 'monthly_accrual', label: 'Monthly Accrual' },
  { value: 'annual_accrual', label: 'Annual Accrual' },
  { value: 'custom_tiered', label: 'Custom Tiered Lender Rules' },
];

const dayCountOptions = [
  { value: 'act_365', label: 'ACT / 365' },
  { value: 'act_360', label: 'ACT / 360' },
  { value: '30_360', label: '30 / 360' },
  { value: 'whole_months', label: 'Whole Months' },
];

const compoundingOptions = [
  { value: 'monthly', label: 'Monthly' },
  { value: 'daily', label: 'Daily' },
  { value: 'quarterly', label: 'Quarterly' },
  { value: 'annual', label: 'Annual' },
  { value: 'none', label: 'None' },
];

const frequencyOptions = [
  { value: 'monthly', label: 'Monthly' },
  { value: 'biweekly', label: 'Bi-weekly' },
  { value: 'weekly', label: 'Weekly' },
  { value: 'quarterly', label: 'Quarterly' },
  { value: 'maturity_bullet', label: 'Maturity Bullet' },
];

const prepaymentOptions = [
  { value: 'reduce_term', label: 'Reduce Remaining Term (Keep EMI)' },
  { value: 'recast_installment', label: 'Recast Installment (Lower EMI)' },
];

const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  name: '',
  liability_type: 'personal_loan' as LiabilityType,
  lender_name: '',
  currency_code: props.defaultCurrency || 'USD',
  principal_original: '',
  interest_rate: '12',
  interest_convention: 'reducing_balance' as InterestConvention,
  day_count_basis: 'act_365' as DayCountBasis,
  compounding_frequency: 'monthly' as CompoundingFrequency,
  payment_frequency: 'monthly' as PaymentFrequency,
  term_periods: '12',
  start_date: today,
  prepayment_mode: 'reduce_term' as PrepaymentMode,
  is_existing_liability: true,
  disbursement_account_id: '',
  notes: '',
});

const saving = ref(false);
const previewing = ref(false);
const errorMessage = ref<string | null>(null);
const preview = ref<SchedulePreviewPayload | null>(null);

const accountOptions = computed(() => [
  { value: '', label: 'Select account...' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.currency_code = props.defaultCurrency || 'USD';
      errorMessage.value = null;
      preview.value = null;
    }
  },
);

async function handlePreview(): Promise<void> {
  if (!form.principal_original || Number(form.principal_original) <= 0) {
    errorMessage.value = 'Enter a positive principal amount to preview the schedule.';
    return;
  }
  previewing.value = true;
  errorMessage.value = null;
  try {
    preview.value = await liabilitiesStore.previewSchedule({
      principal_original: form.principal_original,
      interest_rate: form.interest_rate || '0',
      interest_convention: form.interest_convention,
      day_count_basis: form.day_count_basis,
      compounding_frequency: form.compounding_frequency,
      payment_frequency: form.payment_frequency,
      term_periods: Number(form.term_periods) || 12,
      start_date: form.start_date,
    });
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to preview schedule.';
  } finally {
    previewing.value = false;
  }
}

async function handleSubmit(): Promise<void> {
  if (!form.name.trim()) {
    errorMessage.value = 'Loan or liability name is required.';
    return;
  }
  if (!form.principal_original || Number(form.principal_original) <= 0) {
    errorMessage.value = 'Principal amount must be greater than zero.';
    return;
  }
  if (!form.is_existing_liability && !form.disbursement_account_id) {
    errorMessage.value = 'Select a deposit account for a new cash disbursement.';
    return;
  }

  saving.value = true;
  errorMessage.value = null;
  try {
    await liabilitiesStore.createLiability({
      name: form.name.trim(),
      liability_type: form.liability_type,
      lender_name: form.lender_name.trim() || null,
      currency_code: form.currency_code,
      principal_original: form.principal_original,
      interest_rate: form.interest_rate || '0',
      interest_convention: form.interest_convention,
      day_count_basis: form.day_count_basis,
      compounding_frequency: form.compounding_frequency,
      payment_frequency: form.payment_frequency,
      term_periods: Number(form.term_periods) || null,
      start_date: form.start_date,
      prepayment_mode: form.prepayment_mode,
      is_existing_liability: form.is_existing_liability,
      disbursement_account_id:
        !form.is_existing_liability && form.disbursement_account_id
          ? Number(form.disbursement_account_id)
          : null,
      notes: form.notes.trim() || null,
    });
    toastStore.push({ tone: 'success', message: `Liability "${form.name.trim()}" created.` });
    emit('created');
    emit('close');
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to create liability.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Add Loan or Liability"
    subtitle="Configure principal, lender terms, interest convention, and preview the exact amortization schedule."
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
          v-model="form.name"
          label="Liability Name"
          placeholder="e.g., Honda Civic Lease"
          required
        />
        <FinSelect
          v-model="form.liability_type"
          label="Liability Type"
          :options="typeOptions"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinInput
          v-model="form.lender_name"
          label="Lender / Institution"
          placeholder="e.g., Commercial Bank"
        />
        <FinCurrencySelect
          v-model="form.currency_code"
          label="Currency"
          required
        />
        <FinDatePicker
          v-model="form.start_date"
          label="Start Date"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinMoneyInput
          v-model="form.principal_original"
          label="Principal Amount"
          :currency-code="form.currency_code"
          required
        />
        <FinInput
          v-model="form.interest_rate"
          label="Interest Rate (%)"
          type="number"
          placeholder="12.00"
          required
        />
        <FinInput
          v-model="form.term_periods"
          label="Term (Installments)"
          type="number"
          placeholder="12"
        />
      </div>

      <FinCheckbox
        v-model="form.is_existing_liability"
        label="Existing Debt (Already Owed before Finora)"
        description="Uncheck if this is a brand-new loan disbursement deposited into one of your accounts."
      />

      <FinSelect
        v-if="!form.is_existing_liability"
        v-model="form.disbursement_account_id"
        label="Deposit Loan Proceeds Into Account"
        :options="accountOptions"
        required
      />

      <FinProgressiveSection
        section-key="liability-interest-rules"
        label="Interest Convention & Lender Rules"
        description="Choose any of the 9 supported lending conventions, day-count basis, and prepayment behavior."
        :has-populated-data="form.interest_convention !== 'reducing_balance'"
      >
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinSelect
            v-model="form.interest_convention"
            label="Interest Convention"
            :options="conventionOptions"
          />
          <FinSelect
            v-model="form.payment_frequency"
            label="Payment Frequency"
            :options="frequencyOptions"
          />
          <FinSelect
            v-model="form.day_count_basis"
            label="Day-Count Basis"
            :options="dayCountOptions"
          />
          <FinSelect
            v-model="form.compounding_frequency"
            label="Compounding Frequency"
            :options="compoundingOptions"
          />
          <div class="sm:col-span-2">
            <FinSelect
              v-model="form.prepayment_mode"
              label="Advance Prepayment Mode"
              :options="prepaymentOptions"
            />
          </div>
        </div>
      </FinProgressiveSection>

      <!-- Live Schedule & Effective APR Preview -->
      <div class="rounded-lg border border-white/10 bg-white/5 p-3.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="text-xs font-medium text-white/80">Schedule &amp; True Effective APR Preview</span>
          <FinButton
            variant="secondary"
            type="button"
            size="sm"
            :loading="previewing"
            @click="handlePreview"
          >
            Preview Schedule &amp; True Effective APR
          </FinButton>
        </div>

        <div
          v-if="preview"
          class="mt-3 space-y-2.5"
        >
          <div class="grid grid-cols-3 gap-2 text-xs">
            <div>
              <span class="block text-white/50">Periodic Installment</span>
              <FinMoneyDisplay
                :amount="preview.summary.periodic_installment"
                :currency-code="form.currency_code"
                color-mode="neutral"
              />
            </div>
            <div>
              <span class="block text-white/50">Total Interest</span>
              <FinMoneyDisplay
                :amount="preview.summary.total_interest"
                :currency-code="form.currency_code"
                color-mode="expense"
              />
            </div>
            <div>
              <span class="block text-white/50">Total Payable</span>
              <FinMoneyDisplay
                :amount="preview.summary.total_payable"
                :currency-code="form.currency_code"
                color-mode="neutral"
              />
            </div>
          </div>

          <div
            v-if="preview.summary.effective_apr_percent"
            class="flex items-center justify-between rounded-md border border-amber-400/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-200"
          >
            <span>
              Flat rate {{ form.interest_rate }}% corresponds to an Effective Annual Rate (EAR) of
              <strong>{{ preview.summary.effective_apr_percent }}%</strong>
              (Nominal APR: {{ preview.summary.nominal_apr_percent }}%).
            </span>
            <FinBadge
              :label="`EAR ${preview.summary.effective_apr_percent}%`"
              tone="warning"
            />
          </div>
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
          :loading="saving"
        >
          Create Liability
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
