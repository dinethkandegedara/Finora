<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinCurrencySelect,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
  FinTextarea,
} from '@/components/ui';
import { useAuthStore } from '@/stores/auth';
import { useIncomeStore } from '@/stores/income';
import { useToastStore } from '@/stores/toast';
import type { ExpectedIncomeItem } from '@/types/income';

interface Props {
  open: boolean;
  editingItem?: ExpectedIncomeItem | null;
}

const props = withDefaults(defineProps<Props>(), {
  editingItem: null,
});

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', item: ExpectedIncomeItem): void;
}>();

const authStore = useAuthStore();
const incomeStore = useIncomeStore();
const toastStore = useToastStore();

const busy = ref(false);
const errorMessage = ref<string | null>(null);

const sourceId = ref('');
const title = ref('');
const expectedDate = ref(new Date().toISOString().slice(0, 10));
const currencyCode = ref('USD');
const expectedGrossAmount = ref('');
const expectedNetAmount = ref('');
const probabilityPercent = ref('100');
const notes = ref('');

const sourceOptions = computed(() =>
  incomeStore.activeSources.map((s) => ({
    value: String(s.id),
    label: `${s.name} (${s.default_currency_code})`,
  })),
);

watch(
  () => [props.open, props.editingItem] as const,
  ([isOpen, item]) => {
    if (!isOpen) {
      return;
    }
    errorMessage.value = null;
    if (item) {
      sourceId.value = String(item.income_source_id);
      title.value = item.title;
      expectedDate.value = item.expected_date;
      currencyCode.value = item.currency_code;
      expectedGrossAmount.value = item.expected_gross_amount;
      expectedNetAmount.value = item.expected_net_amount;
      probabilityPercent.value = String(item.probability_percent);
      notes.value = item.notes ?? '';
    } else {
      const first = incomeStore.activeSources[0];
      sourceId.value = first ? String(first.id) : '';
      title.value = '';
      expectedDate.value = new Date().toISOString().slice(0, 10);
      currencyCode.value = first?.default_currency_code ?? authStore.user?.financial_profile?.base_currency_code ?? 'USD';
      expectedGrossAmount.value = first?.expected_gross_amount ?? '';
      expectedNetAmount.value = first?.expected_net_amount ?? first?.expected_gross_amount ?? '';
      probabilityPercent.value = '100';
      notes.value = '';
    }
  },
  { immediate: true },
);

function handleSourceChange(val: string): void {
  sourceId.value = val;
  const src = incomeStore.activeSources.find((s) => String(s.id) === val);
  if (src && !props.editingItem) {
    currencyCode.value = src.default_currency_code;
    if (src.expected_gross_amount) {
      expectedGrossAmount.value = src.expected_gross_amount;
    }
    if (src.expected_net_amount) {
      expectedNetAmount.value = src.expected_net_amount;
    }
  }
}

async function handleSubmit(): Promise<void> {
  if (!sourceId.value || !title.value.trim() || !expectedGrossAmount.value) {
    errorMessage.value = 'Source, title, and expected gross amount are required.';
    return;
  }

  const netVal = expectedNetAmount.value || expectedGrossAmount.value;
  busy.value = true;
  errorMessage.value = null;
  try {
    const payload = {
      income_source_id: Number(sourceId.value),
      title: title.value.trim(),
      expected_date: expectedDate.value,
      currency_code: currencyCode.value,
      expected_gross_amount: expectedGrossAmount.value,
      expected_net_amount: netVal,
      probability_percent: Math.min(100, Math.max(0, Number(probabilityPercent.value) || 100)),
      notes: notes.value.trim() || null,
    };

    const saved = props.editingItem
      ? await incomeStore.updateExpectedIncome(props.editingItem.id, payload)
      : await incomeStore.createExpectedIncome(payload);

    toastStore.push({
      tone: 'success',
      message: props.editingItem ? 'Expected income updated.' : 'Expected income added to pipeline.',
    });
    await incomeStore.fetchForecast(6);
    emit('saved', saved);
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to save expected income.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    :title="props.editingItem ? 'Edit Expected Income' : 'Add Expected Income'"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <p class="rounded-lg border border-sky-400/30 bg-sky-500/10 px-3 py-2 text-xs text-sky-200">
        Expected incomes are projections and do <strong>not</strong> affect actual account balances until received or matched.
      </p>

      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <FinSelect
        :model-value="sourceId"
        label="Income Source"
        :options="sourceOptions"
        required
        @update:model-value="handleSourceChange"
      />

      <FinInput
        v-model="title"
        label="Invoice / Paycheck Title"
        placeholder="e.g., Client A Retainer — Dec Invoice #1042"
        required
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinDatePicker
          v-model="expectedDate"
          label="Expected Date"
          required
        />
        <FinCurrencySelect
          v-model="currencyCode"
          label="Currency"
          :disabled="Boolean(props.editingItem)"
          required
        />
        <FinInput
          v-model="probabilityPercent"
          label="Probability (%)"
          type="number"
          placeholder="100"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinMoneyInput
          v-model="expectedGrossAmount"
          label="Expected Gross"
          :currency-code="currencyCode"
          required
        />
        <FinMoneyInput
          v-model="expectedNetAmount"
          label="Expected Net"
          :currency-code="currencyCode"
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
          data-testid="save-expected-income-btn"
        >
          {{ props.editingItem ? 'Save Changes' : 'Add to Pipeline' }}
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
