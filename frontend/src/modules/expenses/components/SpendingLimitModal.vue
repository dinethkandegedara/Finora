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
  FinSelect,
} from '@/components/ui';
import { useAuthStore } from '@/stores/auth';
import { useExpensesStore } from '@/stores/expenses';
import { useToastStore } from '@/stores/toast';
import type { SpendingLimitItem, SpendingLimitPeriod, SpendingLimitScope } from '@/types/expenses';

interface Props {
  open: boolean;
  editingLimit?: SpendingLimitItem | null;
}

const props = withDefaults(defineProps<Props>(), {
  editingLimit: null,
});

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const authStore = useAuthStore();
const expensesStore = useExpensesStore();
const toastStore = useToastStore();

const busy = ref(false);
const errorMessage = ref<string | null>(null);

const name = ref('');
const scopeType = ref<SpendingLimitScope>('category');
const categoryId = ref<number | null>(null);
const merchantId = ref('');
const periodType = ref<SpendingLimitPeriod>('monthly');
const limitAmount = ref('');
const currencyCode = ref('USD');
const warningThreshold = ref('80');

const scopeOptions = [
  { value: 'category', label: 'Expense Category (incl. Subcategories)' },
  { value: 'merchant', label: 'Specific Merchant' },
  { value: 'total_discretionary', label: 'Total Discretionary Spending' },
];

const periodOptions = [
  { value: 'daily', label: 'Daily' },
  { value: 'weekly', label: 'Weekly' },
  { value: 'monthly', label: 'Monthly' },
];

const merchantOptions = computed(() =>
  expensesStore.merchants.map((m) => ({ value: String(m.id), label: m.name })),
);

watch(
  () => [props.open, props.editingLimit] as const,
  ([isOpen, lim]) => {
    if (!isOpen) {
      return;
    }
    errorMessage.value = null;
    if (lim) {
      name.value = lim.name;
      scopeType.value = lim.scope_type;
      categoryId.value = lim.category_id;
      merchantId.value = lim.merchant_id ? String(lim.merchant_id) : '';
      periodType.value = lim.period_type;
      limitAmount.value = lim.limit_amount;
      currencyCode.value = lim.currency_code;
      warningThreshold.value = String(lim.warning_threshold_percent);
    } else {
      name.value = '';
      scopeType.value = 'category';
      categoryId.value = null;
      merchantId.value = expensesStore.merchants[0] ? String(expensesStore.merchants[0].id) : '';
      periodType.value = 'monthly';
      limitAmount.value = '';
      currencyCode.value = authStore.user?.financial_profile?.base_currency_code ?? 'USD';
      warningThreshold.value = '80';
    }
  },
  { immediate: true },
);

async function handleSubmit(): Promise<void> {
  if (!name.value.trim() || !limitAmount.value) {
    errorMessage.value = 'Limit name and amount are required.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    if (props.editingLimit) {
      await expensesStore.updateSpendingLimit(props.editingLimit.id, {
        name: name.value.trim(),
        period_type: periodType.value,
        limit_amount: limitAmount.value,
        warning_threshold_percent: Number(warningThreshold.value) || 80,
      });
      toastStore.push({ tone: 'success', message: 'Spending limit updated.' });
    } else {
      await expensesStore.createSpendingLimit({
        name: name.value.trim(),
        scope_type: scopeType.value,
        category_id: scopeType.value === 'category' ? categoryId.value : null,
        merchant_id: scopeType.value === 'merchant' && merchantId.value ? Number(merchantId.value) : null,
        period_type: periodType.value,
        limit_amount: limitAmount.value,
        currency_code: currencyCode.value,
        warning_threshold_percent: Number(warningThreshold.value) || 80,
      });
      toastStore.push({ tone: 'success', message: 'Spending limit created.' });
    }
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to save spending limit.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    :title="props.editingLimit ? 'Edit Spending Limit' : 'Add Spending Limit'"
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

      <FinInput
        v-model="name"
        label="Limit Name"
        placeholder="e.g., Monthly Dining Cap"
        required
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinSelect
          v-model="scopeType"
          label="Scope"
          :options="scopeOptions"
          :disabled="Boolean(props.editingLimit)"
          required
        />
        <FinSelect
          v-model="periodType"
          label="Period"
          :options="periodOptions"
          required
        />
      </div>

      <FinCategorySelect
        v-if="scopeType === 'category' && !props.editingLimit"
        v-model="categoryId"
        label="Target Expense Category"
        domain-type="expense"
        required
      />

      <FinSelect
        v-if="scopeType === 'merchant' && !props.editingLimit"
        v-model="merchantId"
        label="Target Merchant"
        :options="merchantOptions"
        required
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinMoneyInput
          v-model="limitAmount"
          label="Limit Amount"
          :currency-code="currencyCode"
          required
        />
        <FinCurrencySelect
          v-model="currencyCode"
          label="Currency"
          :disabled="Boolean(props.editingLimit)"
          required
        />
        <FinInput
          v-model="warningThreshold"
          label="Warning At (%)"
          type="number"
          placeholder="80"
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
          type="submit"
          :loading="busy"
          data-testid="save-spending-limit-btn"
        >
          {{ props.editingLimit ? 'Save Changes' : 'Create Limit' }}
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
