<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinCategorySelect,
  FinCurrencySelect,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
  FinTextarea,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useExpensesStore } from '@/stores/expenses';
import { useToastStore } from '@/stores/toast';
import type { SubscriptionBillingCycle, SubscriptionItem, SubscriptionStatus } from '@/types/expenses';

interface Props {
  open: boolean;
  editingSub?: SubscriptionItem | null;
}

const props = withDefaults(defineProps<Props>(), {
  editingSub: null,
});

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const expensesStore = useExpensesStore();
const toastStore = useToastStore();

const busy = ref(false);
const errorMessage = ref<string | null>(null);

const name = ref('');
const billingCycle = ref<SubscriptionBillingCycle>('monthly');
const amount = ref('');
const currencyCode = ref('USD');
const categoryId = ref<number | null>(null);
const accountId = ref('');
const startDate = ref(new Date().toISOString().slice(0, 10));
const nextBillingDate = ref(new Date().toISOString().slice(0, 10));
const trialEndsAt = ref('');
const status = ref<SubscriptionStatus>('active');
const notes = ref('');

const cycleOptions = [
  { value: 'weekly', label: 'Weekly' },
  { value: 'biweekly', label: 'Bi-weekly' },
  { value: 'monthly', label: 'Monthly' },
  { value: 'quarterly', label: 'Quarterly' },
  { value: 'semi_annual', label: 'Semi-Annual' },
  { value: 'annual', label: 'Annual' },
];

const statusOptions = [
  { value: 'active', label: 'Active' },
  { value: 'paused', label: 'Paused' },
  { value: 'cancelled', label: 'Cancelled' },
];

const accountOptions = computed(() => [
  { value: '', label: '— None —' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

watch(
  () => [props.open, props.editingSub] as const,
  ([isOpen, sub]) => {
    if (!isOpen) {
      return;
    }
    errorMessage.value = null;
    if (sub) {
      name.value = sub.name;
      billingCycle.value = sub.billing_cycle;
      amount.value = sub.amount;
      currencyCode.value = sub.currency_code;
      categoryId.value = sub.category_id;
      accountId.value = sub.financial_account_id ? String(sub.financial_account_id) : '';
      startDate.value = sub.start_date;
      nextBillingDate.value = sub.next_billing_date;
      trialEndsAt.value = sub.trial_ends_at ?? '';
      status.value = sub.status;
      notes.value = sub.notes ?? '';
    } else {
      const today = new Date().toISOString().slice(0, 10);
      name.value = '';
      billingCycle.value = 'monthly';
      amount.value = '';
      currencyCode.value = authStore.user?.financial_profile?.base_currency_code ?? 'USD';
      categoryId.value = null;
      accountId.value = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
      startDate.value = today;
      nextBillingDate.value = today;
      trialEndsAt.value = '';
      status.value = 'active';
      notes.value = '';
    }
  },
  { immediate: true },
);

async function handleSubmit(): Promise<void> {
  if (!name.value.trim() || !categoryId.value || !amount.value) {
    errorMessage.value = 'Name, expense category, and amount are required.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    const payload: Record<string, unknown> = {
      name: name.value.trim(),
      billing_cycle: billingCycle.value,
      amount: amount.value,
      currency_code: currencyCode.value,
      category_id: categoryId.value,
      financial_account_id: accountId.value ? Number(accountId.value) : null,
      start_date: startDate.value,
      next_billing_date: nextBillingDate.value,
      trial_ends_at: trialEndsAt.value || null,
      status: status.value,
      notes: notes.value.trim() || null,
    };

    if (props.editingSub) {
      await expensesStore.updateSubscription(props.editingSub.id, payload);
      toastStore.push({ tone: 'success', message: 'Subscription updated.' });
    } else {
      await expensesStore.createSubscription(payload);
      toastStore.push({ tone: 'success', message: 'Subscription added.' });
    }
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to save subscription.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    :title="props.editingSub ? 'Edit Subscription' : 'Add Subscription'"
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
          label="Subscription Name"
          placeholder="e.g., Spotify Premium"
          required
        />
        <FinSelect
          v-model="billingCycle"
          label="Billing Cycle"
          :options="cycleOptions"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinMoneyInput
          v-model="amount"
          label="Amount"
          :currency-code="currencyCode"
          required
        />
        <FinCurrencySelect
          v-model="currencyCode"
          label="Currency"
          :disabled="Boolean(props.editingSub)"
          required
        />
        <FinSelect
          v-model="status"
          label="Status"
          :options="statusOptions"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinCategorySelect
          v-model="categoryId"
          label="Expense Category"
          domain-type="expense"
          required
        />
        <FinSelect
          v-model="accountId"
          label="Default Payment Account"
          :options="accountOptions"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinDatePicker
          v-model="startDate"
          label="Start Date"
          required
        />
        <FinDatePicker
          v-model="nextBillingDate"
          label="Next Billing Date"
          required
        />
        <FinDatePicker
          v-model="trialEndsAt"
          label="Trial Ends (Optional)"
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
          data-testid="save-subscription-btn"
        >
          {{ props.editingSub ? 'Save Changes' : 'Add Subscription' }}
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
