<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinCategorySelect,
  FinDatePicker,
  FinDrawer,
  FinErrorBanner,
  FinInput,
  FinMoneyDisplay,
  FinMoneyInput,
  FinProgressiveSection,
  FinSelect,
  FinTextarea,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useIncomeStore } from '@/stores/income';
import { useToastStore } from '@/stores/toast';
import type { DeductionType, IncomeRecordItem, IncomeSourceItem } from '@/types/income';

interface DeductionDraftRow {
  deduction_type: DeductionType;
  label: string;
  amount: string;
  target_kind: 'expense_category' | 'destination_account';
  expense_category_id: number | null;
  destination_account_id: string;
}

interface Props {
  open: boolean;
  preselectedSourceId?: number | null;
}

const props = withDefaults(defineProps<Props>(), {
  preselectedSourceId: null,
});

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'recorded', record: IncomeRecordItem): void;
}>();

const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const incomeStore = useIncomeStore();
const toastStore = useToastStore();

const busy = ref(false);
const errorMessage = ref<string | null>(null);

const selectedSourceId = ref('');
const financialAccountId = ref('');
const categoryId = ref<number | null>(null);
const receivedDate = ref(new Date().toISOString().slice(0, 10));
const grossAmount = ref('');
const payPeriodStart = ref('');
const payPeriodEnd = ref('');
const fxRateOverride = ref('');
const referenceNumber = ref('');
const notes = ref('');
const deductions = ref<DeductionDraftRow[]>([]);

const deductionTypeOptions = [
  { value: 'tax', label: 'Tax' },
  { value: 'pension_retirement', label: 'Pension / Retirement' },
  { value: 'insurance', label: 'Insurance' },
  { value: 'platform_commission', label: 'Platform Commission' },
  { value: 'union_fee', label: 'Union Fee' },
  { value: 'loan_withholding', label: 'Loan Withholding' },
  { value: 'other', label: 'Other' },
];

const targetKindOptions = [
  { value: 'expense_category', label: 'Expense Category' },
  { value: 'destination_account', label: 'Asset / Pension Account' },
];

const sourceOptions = computed(() =>
  incomeStore.activeSources.map((s) => ({
    value: String(s.id),
    label: `${s.name} (${s.default_currency_code})`,
  })),
);

const accountOptions = computed(() =>
  accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
);

const selectedAccount = computed(() =>
  accountsStore.activeAccounts.find((a) => String(a.id) === financialAccountId.value) ?? null,
);

const currencyCode = computed(() => selectedAccount.value?.currency_code ?? 'USD');
const baseCurrencyCode = computed(() => authStore.user?.financial_profile?.base_currency_code ?? 'USD');
const isForeignCurrency = computed(() => currencyCode.value !== baseCurrencyCode.value);

function parseToScale4(val: string): bigint {
  const cleaned = val.trim().replace(/,/g, '');
  if (!cleaned || !/^-?\d+(\.\d+)?$/.test(cleaned)) {
    return 0n;
  }
  const neg = cleaned.startsWith('-');
  const unsigned = neg ? cleaned.slice(1) : cleaned;
  const [intPart = '0', fracPart = ''] = unsigned.split('.');
  const padded = (fracPart + '0000').slice(0, 4);
  const raw = BigInt(intPart) * 10000n + BigInt(padded);
  return neg ? -raw : raw;
}

function formatScale4(units: bigint): string {
  const neg = units < 0n;
  const abs = neg ? -units : units;
  const intPart = abs / 10000n;
  const fracPart = (abs % 10000n).toString().padStart(4, '0');
  return `${neg ? '-' : ''}${intPart.toString()}.${fracPart}`;
}

const grossUnits = computed(() => parseToScale4(grossAmount.value));
const totalDeductionUnits = computed(() =>
  deductions.value.reduce((acc, row) => acc + parseToScale4(row.amount), 0n),
);
const netUnits = computed(() => grossUnits.value - totalDeductionUnits.value);
const deductionsExceedGross = computed(() => totalDeductionUnits.value > grossUnits.value && grossUnits.value > 0n);

const totalDeductionsDisplay = computed(() => formatScale4(totalDeductionUnits.value));
const netDisplay = computed(() => formatScale4(netUnits.value));
const grossDisplay = computed(() => formatScale4(grossUnits.value));

function applySourceDefaults(source: IncomeSourceItem | undefined): void {
  if (!source) {
    return;
  }
  if (source.default_financial_account_id) {
    financialAccountId.value = String(source.default_financial_account_id);
  }
  if (source.default_category_id) {
    categoryId.value = source.default_category_id;
  }
  if (source.expected_gross_amount) {
    grossAmount.value = source.expected_gross_amount;
  } else if (source.expected_net_amount) {
    grossAmount.value = source.expected_net_amount;
  }
  if (source.default_deductions_json && source.default_deductions_json.length > 0) {
    deductions.value = source.default_deductions_json.map((d) => ({
      deduction_type: d.deduction_type,
      label: d.label,
      amount: d.amount ?? '',
      target_kind: d.destination_account_id ? 'destination_account' : 'expense_category',
      expense_category_id: d.expense_category_id ?? null,
      destination_account_id: d.destination_account_id ? String(d.destination_account_id) : '',
    }));
  } else {
    deductions.value = [];
  }
}

watch(
  () => [props.open, props.preselectedSourceId] as const,
  ([isOpen, preId]) => {
    if (!isOpen) {
      return;
    }
    errorMessage.value = null;
    receivedDate.value = new Date().toISOString().slice(0, 10);
    payPeriodStart.value = '';
    payPeriodEnd.value = '';
    fxRateOverride.value = '';
    referenceNumber.value = '';
    notes.value = '';
    grossAmount.value = '';
    deductions.value = [];

    const initialSource =
      (preId ? incomeStore.activeSources.find((s) => s.id === preId) : undefined) ??
      incomeStore.activeSources[0];

    if (initialSource) {
      selectedSourceId.value = String(initialSource.id);
      applySourceDefaults(initialSource);
    } else {
      selectedSourceId.value = '';
    }

    if (!financialAccountId.value && accountsStore.activeAccounts[0]) {
      financialAccountId.value = String(accountsStore.activeAccounts[0].id);
    }
  },
  { immediate: true },
);

function handleSourceChange(newId: string): void {
  selectedSourceId.value = newId;
  const src = incomeStore.activeSources.find((s) => String(s.id) === newId);
  applySourceDefaults(src);
}

function addDeductionRow(): void {
  deductions.value = [
    ...deductions.value,
    {
      deduction_type: 'tax',
      label: '',
      amount: '',
      target_kind: 'expense_category',
      expense_category_id: null,
      destination_account_id: '',
    },
  ];
}

function removeDeductionRow(index: number): void {
  deductions.value = deductions.value.filter((_, i) => i !== index);
}

async function handleSubmit(): Promise<void> {
  errorMessage.value = null;

  if (!selectedSourceId.value || !financialAccountId.value) {
    errorMessage.value = 'Select an income source and deposit account.';
    return;
  }
  if (grossUnits.value <= 0n) {
    errorMessage.value = 'Gross amount must be greater than zero.';
    return;
  }
  if (deductionsExceedGross.value) {
    errorMessage.value = 'Total deductions cannot exceed gross income amount.';
    return;
  }

  const validDeductions = deductions.value
    .filter((d) => d.label.trim() !== '' && parseToScale4(d.amount) > 0n)
    .map((d) => ({
      deduction_type: d.deduction_type,
      label: d.label.trim(),
      amount: d.amount,
      expense_category_id: d.target_kind === 'expense_category' ? d.expense_category_id : null,
      destination_account_id:
        d.target_kind === 'destination_account' && d.destination_account_id
          ? Number(d.destination_account_id)
          : null,
    }));

  busy.value = true;
  try {
    const created = await incomeStore.recordIncome({
      income_source_id: Number(selectedSourceId.value),
      financial_account_id: Number(financialAccountId.value),
      category_id: categoryId.value,
      received_date: receivedDate.value,
      pay_period_start: payPeriodStart.value || null,
      pay_period_end: payPeriodEnd.value || null,
      gross_amount: grossAmount.value,
      fx_rate_override: isForeignCurrency.value && fxRateOverride.value ? fxRateOverride.value : null,
      reference_number: referenceNumber.value.trim() || null,
      notes: notes.value.trim() || null,
      deductions: validDeductions,
    });

    toastStore.push({
      tone: 'success',
      message: 'Income receipt posted to ledger.',
    });
    await Promise.all([
      accountsStore.fetchAccounts(),
      incomeStore.fetchAnalytics(),
      incomeStore.fetchForecast(6),
    ]);
    emit('recorded', created);
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to record income.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinDrawer
    :open="props.open"
    title="Record Income / Payslip"
    side="right"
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
        :model-value="selectedSourceId"
        label="Income Source"
        :options="sourceOptions"
        placeholder="Select income source..."
        required
        @update:model-value="handleSourceChange"
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinMoneyInput
          v-model="grossAmount"
          :label="deductions.length > 0 ? 'Gross Amount' : 'Amount Received'"
          :currency-code="currencyCode"
          required
        />
        <FinDatePicker
          v-model="receivedDate"
          label="Received Date"
          required
        />
      </div>

      <FinSelect
        v-model="financialAccountId"
        label="Deposit Account"
        :options="accountOptions"
        required
      />

      <FinCategorySelect
        v-model="categoryId"
        label="Income Category"
        domain-type="income"
      />

      <!-- Live Gross-to-Net Summary Strip -->
      <div
        v-if="grossUnits > 0n"
        class="rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-3 text-xs"
        data-testid="gross-to-net-summary"
      >
        <div class="flex items-center justify-between">
          <span class="text-[var(--fin-text-muted)]">Gross Earnings</span>
          <FinMoneyDisplay
            :amount="grossDisplay"
            :currency-code="currencyCode"
          />
        </div>
        <div
          v-if="totalDeductionUnits > 0n"
          class="mt-1 flex items-center justify-between"
        >
          <span class="text-[var(--fin-text-muted)]">Total Deductions</span>
          <FinMoneyDisplay
            :amount="totalDeductionsDisplay"
            :currency-code="currencyCode"
            color-mode="expense"
          />
        </div>
        <div class="mt-2 flex items-center justify-between border-t border-[var(--fin-border)] pt-2 font-semibold">
          <span class="text-[var(--fin-text-primary)]">Net Deposited to Account</span>
          <FinMoneyDisplay
            :amount="netDisplay"
            :currency-code="currencyCode"
            :color-mode="deductionsExceedGross ? 'expense' : 'income'"
          />
        </div>
        <p
          v-if="deductionsExceedGross"
          class="mt-1.5 text-[11px] font-medium text-rose-400"
        >
          Total deductions exceed gross income amount.
        </p>
      </div>

      <!-- Progressive Gross-to-Net Deductions Breakdown -->
      <FinProgressiveSection
        section-key="income-record-deductions"
        label="Gross-to-Net & Deductions Breakdown"
        description="Itemize tax, pension/EPF, insurance, or platform commissions while crediting full gross earnings."
        :has-populated-data="deductions.length > 0"
      >
        <div class="space-y-3">
          <div
            v-for="(row, idx) in deductions"
            :key="idx"
            class="space-y-2 rounded-lg border border-[var(--fin-border)] p-3"
          >
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
              <FinSelect
                :model-value="row.deduction_type"
                label="Deduction Type"
                :options="deductionTypeOptions"
                @update:model-value="row.deduction_type = $event as DeductionType"
              />
              <FinInput
                v-model="row.label"
                label="Label"
                placeholder="e.g., APIT Income Tax"
              />
            </div>

            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
              <FinMoneyInput
                v-model="row.amount"
                label="Deduction Amount"
                :currency-code="currencyCode"
              />
              <FinSelect
                :model-value="row.target_kind"
                label="Accounting Target"
                :options="targetKindOptions"
                @update:model-value="row.target_kind = $event as 'expense_category' | 'destination_account'"
              />
            </div>

            <div class="flex items-end justify-between gap-2">
              <div class="flex-1">
                <FinCategorySelect
                  v-if="row.target_kind === 'expense_category'"
                  v-model="row.expense_category_id"
                  label="Expense Category"
                  domain-type="expense"
                />
                <FinSelect
                  v-else
                  v-model="row.destination_account_id"
                  label="Destination Asset / Pension Account"
                  :options="accountOptions"
                />
              </div>
              <FinButton
                variant="ghost"
                size="sm"
                type="button"
                aria-label="Remove deduction line"
                @click="removeDeductionRow(idx)"
              >
                <i class="zmdi zmdi-delete text-rose-400" />
              </FinButton>
            </div>
          </div>

          <FinButton
            variant="secondary"
            size="sm"
            type="button"
            data-testid="add-deduction-row-btn"
            @click="addDeductionRow"
          >
            <i class="zmdi zmdi-plus" /> Add Deduction
          </FinButton>
        </div>
      </FinProgressiveSection>

      <!-- Progressive Pay Period & FX Details -->
      <FinProgressiveSection
        section-key="income-record-advanced"
        label="Pay Period, Reference & FX Rate"
        description="Optional pay period dates, payslip reference, or custom FX rate."
        :has-populated-data="isForeignCurrency"
      >
        <div class="space-y-3">
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <FinDatePicker
              v-model="payPeriodStart"
              label="Pay Period Start"
            />
            <FinDatePicker
              v-model="payPeriodEnd"
              label="Pay Period End"
            />
          </div>
          <FinInput
            v-model="referenceNumber"
            label="Payslip / Invoice Reference"
            placeholder="e.g., INV-2026-12"
          />
          <FinInput
            v-if="isForeignCurrency"
            v-model="fxRateOverride"
            :label="`Custom FX Rate (${currencyCode} → ${baseCurrencyCode})`"
            placeholder="Leave blank to use latest saved rate"
          />
        </div>
      </FinProgressiveSection>

      <FinTextarea
        v-model="notes"
        label="Notes"
        :rows="2"
        placeholder="Optional notes..."
      />

      <div class="flex justify-end gap-2 border-t border-[var(--fin-border)] pt-3">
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
          :disabled="deductionsExceedGross"
          data-testid="submit-income-record-btn"
        >
          Post Income Receipt
        </FinButton>
      </div>
    </form>
  </FinDrawer>
</template>
