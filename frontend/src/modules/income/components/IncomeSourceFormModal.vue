<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinCategorySelect,
  FinCurrencySelect,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinProgressiveSection,
  FinSelect,
  FinTextarea,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useIncomeStore } from '@/stores/income';
import { useToastStore } from '@/stores/toast';
import type {
  DeductionType,
  DefaultDeductionTemplate,
  IncomeSourceItem,
  IncomeStabilityType,
  IncomeType,
  PayCadence,
} from '@/types/income';

interface Props {
  open: boolean;
  editingSource?: IncomeSourceItem | null;
}

const props = withDefaults(defineProps<Props>(), {
  editingSource: null,
});

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', source: IncomeSourceItem): void;
}>();

const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const incomeStore = useIncomeStore();
const toastStore = useToastStore();

const busy = ref(false);
const errorMessage = ref<string | null>(null);

const name = ref('');
const incomeType = ref<IncomeType>('salary');
const stabilityType = ref<IncomeStabilityType>('fixed');
const payCadence = ref<PayCadence>('monthly');
const payerName = ref('');
const defaultCurrencyCode = ref('USD');
const defaultAccountId = ref('');
const defaultCategoryId = ref<number | null>(null);
const expectedGrossAmount = ref('');
const expectedNetAmount = ref('');
const expectedPayDay = ref('');
const notes = ref('');
const defaultDeductions = ref<DefaultDeductionTemplate[]>([]);

const incomeTypeOptions = [
  { value: 'salary', label: 'Salary' },
  { value: 'freelance', label: 'Freelance' },
  { value: 'business', label: 'Business' },
  { value: 'gig_work', label: 'Gig Work' },
  { value: 'commission', label: 'Commission' },
  { value: 'rental', label: 'Rental' },
  { value: 'investment', label: 'Investment' },
  { value: 'gift', label: 'Gift' },
  { value: 'other', label: 'Other' },
];

const stabilityOptions = [
  { value: 'fixed', label: 'Fixed' },
  { value: 'variable', label: 'Variable' },
  { value: 'mixed', label: 'Mixed' },
];

const cadenceOptions = [
  { value: 'weekly', label: 'Weekly' },
  { value: 'biweekly', label: 'Bi-weekly' },
  { value: 'semi_monthly', label: 'Semi-monthly' },
  { value: 'monthly', label: 'Monthly' },
  { value: 'quarterly', label: 'Quarterly' },
  { value: 'annual', label: 'Annual' },
  { value: 'irregular', label: 'Irregular' },
];

const deductionTypeOptions = [
  { value: 'tax', label: 'Tax' },
  { value: 'pension_retirement', label: 'Pension / Retirement' },
  { value: 'insurance', label: 'Insurance' },
  { value: 'platform_commission', label: 'Platform Commission' },
  { value: 'union_fee', label: 'Union Fee' },
  { value: 'loan_withholding', label: 'Loan Withholding' },
  { value: 'other', label: 'Other' },
];

const accountOptions = computed(() => [
  { value: '', label: '— None —' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

watch(
  () => [props.open, props.editingSource] as const,
  ([isOpen, src]) => {
    if (!isOpen) {
      return;
    }
    errorMessage.value = null;
    if (src) {
      name.value = src.name;
      incomeType.value = src.income_type;
      stabilityType.value = src.stability_type;
      payCadence.value = src.pay_cadence;
      payerName.value = src.payer_name ?? '';
      defaultCurrencyCode.value = src.default_currency_code;
      defaultAccountId.value = src.default_financial_account_id ? String(src.default_financial_account_id) : '';
      defaultCategoryId.value = src.default_category_id;
      expectedGrossAmount.value = src.expected_gross_amount ?? '';
      expectedNetAmount.value = src.expected_net_amount ?? '';
      expectedPayDay.value = src.expected_pay_day ? String(src.expected_pay_day) : '';
      notes.value = src.notes ?? '';
      defaultDeductions.value = (src.default_deductions_json ?? []).map((d) => ({ ...d }));
    } else {
      name.value = '';
      incomeType.value = 'salary';
      stabilityType.value = 'fixed';
      payCadence.value = 'monthly';
      payerName.value = '';
      defaultCurrencyCode.value = authStore.user?.financial_profile?.base_currency_code ?? 'USD';
      defaultAccountId.value = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
      defaultCategoryId.value = null;
      expectedGrossAmount.value = '';
      expectedNetAmount.value = '';
      expectedPayDay.value = '';
      notes.value = '';
      defaultDeductions.value = [];
    }
  },
  { immediate: true },
);

function addDeductionTemplate(): void {
  defaultDeductions.value = [
    ...defaultDeductions.value,
    {
      deduction_type: 'tax',
      label: '',
      mode: 'fixed',
      amount: '',
      expense_category_id: null,
      destination_account_id: null,
    },
  ];
}

function removeDeductionTemplate(index: number): void {
  defaultDeductions.value = defaultDeductions.value.filter((_, i) => i !== index);
}

async function handleSubmit(): Promise<void> {
  if (!name.value.trim()) {
    errorMessage.value = 'Income source name is required.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    const cleanedDeductions = defaultDeductions.value
      .filter((d) => d.label.trim() !== '')
      .map((d) => ({
        deduction_type: d.deduction_type,
        label: d.label.trim(),
        mode: d.mode ?? 'fixed',
        amount: d.amount ? d.amount : null,
        expense_category_id: d.expense_category_id ?? null,
        destination_account_id: d.destination_account_id ?? null,
      }));

    const payload: Record<string, unknown> = {
      name: name.value.trim(),
      income_type: incomeType.value,
      stability_type: stabilityType.value,
      pay_cadence: payCadence.value,
      payer_name: payerName.value.trim() || null,
      default_currency_code: defaultCurrencyCode.value,
      default_financial_account_id: defaultAccountId.value ? Number(defaultAccountId.value) : null,
      default_category_id: defaultCategoryId.value,
      expected_gross_amount: expectedGrossAmount.value ? expectedGrossAmount.value : null,
      expected_net_amount: expectedNetAmount.value ? expectedNetAmount.value : null,
      expected_pay_day: expectedPayDay.value ? Number(expectedPayDay.value) : null,
      default_deductions_json: cleanedDeductions,
      notes: notes.value.trim() || null,
    };

    const saved = props.editingSource
      ? await incomeStore.updateSource(props.editingSource.id, payload)
      : await incomeStore.createSource(payload);

    toastStore.push({
      tone: 'success',
      message: props.editingSource ? 'Income source updated.' : 'Income source created.',
    });
    emit('saved', saved);
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to save income source.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    :title="props.editingSource ? 'Edit Income Source' : 'Add Income Source'"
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
          v-model="name"
          label="Source Name"
          placeholder="e.g., Primary Tech Salary"
          required
        />
        <FinSelect
          v-model="incomeType"
          label="Income Type"
          :options="incomeTypeOptions"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinSelect
          v-model="stabilityType"
          label="Stability"
          :options="stabilityOptions"
          required
        />
        <FinSelect
          v-model="payCadence"
          label="Pay Cadence"
          :options="cadenceOptions"
          required
        />
        <FinCurrencySelect
          v-model="defaultCurrencyCode"
          label="Currency"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinInput
          v-model="payerName"
          label="Payer / Employer / Client"
          placeholder="e.g., Acme Corp"
        />
        <FinSelect
          v-model="defaultAccountId"
          label="Default Deposit Account"
          :options="accountOptions"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinMoneyInput
          v-model="expectedGrossAmount"
          label="Expected Gross"
          :currency-code="defaultCurrencyCode"
        />
        <FinMoneyInput
          v-model="expectedNetAmount"
          label="Expected Net"
          :currency-code="defaultCurrencyCode"
        />
        <FinInput
          v-model="expectedPayDay"
          label="Expected Pay Day (1–31)"
          type="number"
          placeholder="e.g., 25"
        />
      </div>

      <FinCategorySelect
        v-model="defaultCategoryId"
        label="Default Income Category"
        domain-type="income"
      />

      <FinProgressiveSection
        section-key="income-source-deductions"
        label="Default Payslip Deductions Template"
        description="Optional recurring withholdings (tax, pension, insurance, platform fees) auto-filled when recording income."
        :has-populated-data="defaultDeductions.length > 0"
      >
        <div class="space-y-3">
          <div
            v-for="(row, idx) in defaultDeductions"
            :key="idx"
            class="grid grid-cols-1 gap-2 rounded-lg border border-[var(--fin-border)] p-3 sm:grid-cols-12"
          >
            <div class="sm:col-span-4">
              <FinSelect
                :model-value="row.deduction_type"
                label="Type"
                :options="deductionTypeOptions"
                @update:model-value="row.deduction_type = $event as DeductionType"
              />
            </div>
            <div class="sm:col-span-4">
              <FinInput
                v-model="row.label"
                label="Label"
                placeholder="e.g., Income Tax"
              />
            </div>
            <div class="sm:col-span-3">
              <FinMoneyInput
                :model-value="row.amount ?? ''"
                label="Amount"
                :currency-code="defaultCurrencyCode"
                @update:model-value="row.amount = $event"
              />
            </div>
            <div class="flex items-end sm:col-span-1">
              <FinButton
                variant="ghost"
                size="sm"
                type="button"
                aria-label="Remove deduction"
                @click="removeDeductionTemplate(idx)"
              >
                <i class="zmdi zmdi-close text-rose-400" />
              </FinButton>
            </div>
          </div>

          <FinButton
            variant="secondary"
            size="sm"
            type="button"
            @click="addDeductionTemplate"
          >
            <i class="zmdi zmdi-plus" /> Add Deduction Line
          </FinButton>
        </div>
      </FinProgressiveSection>

      <FinTextarea
        v-model="notes"
        label="Notes"
        :rows="2"
        placeholder="Optional notes about this income stream..."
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
          data-testid="save-income-source-btn"
        >
          {{ props.editingSource ? 'Save Changes' : 'Create Source' }}
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
