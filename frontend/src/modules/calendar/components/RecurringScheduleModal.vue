<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinCurrencySelect,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import FinRecurrencePicker, { type RecurrenceModel } from '@/modules/calendar/components/FinRecurrencePicker.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useCalendarStore } from '@/stores/calendar';
import type { RecurringScheduleItem, ScheduleDirection, ScheduleType } from '@/types/calendar';

const props = defineProps<{
  open: boolean;
  defaultCurrency: string;
  editingSchedule?: RecurringScheduleItem | null;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved'): void;
}>();

const accountsStore = useAccountsStore();
const calendarStore = useCalendarStore();

const submitting = ref(false);
const error = ref<string | null>(null);
const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  title: '',
  schedule_type: 'rent' as ScheduleType,
  direction: 'outflow' as ScheduleDirection,
  expected_amount: '',
  currency_code: props.defaultCurrency,
  effective_from_date: today,
  financial_account_id: '',
  reminder_days_before: '3',
  auto_post_mode: 'manual_confirm' as 'manual_confirm' | 'auto_post_on_due',
});

const recurrence = ref<RecurrenceModel>({
  recurrence_frequency: 'monthly',
  interval_count: 1,
  day_of_month: 1,
  weekend_shift_rule: 'none',
  end_date: '',
});

const scheduleTypeOptions = [
  { value: 'rent', label: 'Rent' },
  { value: 'utility_bill', label: 'Utility Bill' },
  { value: 'recurring_income', label: 'Recurring Income' },
  { value: 'recurring_expense', label: 'Recurring Expense' },
  { value: 'loan_installment', label: 'Loan Installment' },
  { value: 'interest_payment', label: 'Interest Payment' },
  { value: 'subscription', label: 'Subscription' },
  { value: 'insurance', label: 'Insurance' },
  { value: 'tax', label: 'Tax' },
  { value: 'licensing', label: 'Licensing' },
  { value: 'renewal', label: 'Renewal' },
  { value: 'maturity', label: 'Maturity' },
  { value: 'one_time_event', label: 'One-Time Event' },
];

const directionOptions = [
  { value: 'outflow', label: 'Outflow (Expense / Bill)' },
  { value: 'inflow', label: 'Inflow (Income)' },
  { value: 'neutral_reminder', label: 'Neutral Reminder (No Cash Movement)' },
];

const accountOptions = computed(() => [
  { value: '', label: 'None (Choose when paying)' },
  ...accountsStore.accounts
    .filter((a) => !a.is_archived)
    .map((a) => ({ value: String(a.id), label: `${a.name} (${a.currency_code})` })),
]);

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return;
    error.value = null;
    if (props.editingSchedule) {
      const s = props.editingSchedule;
      const v = s.latest_version;
      form.title = s.title;
      form.schedule_type = s.schedule_type;
      form.direction = s.direction;
      form.expected_amount = v?.expected_amount ?? '0';
      form.currency_code = v?.currency_code ?? props.defaultCurrency;
      form.effective_from_date = today;
      form.financial_account_id = v?.financial_account_id ? String(v.financial_account_id) : '';
      form.reminder_days_before = String(s.reminder_days_before);
      form.auto_post_mode = s.auto_post_mode;
      recurrence.value = {
        recurrence_frequency: v?.recurrence_frequency ?? 'monthly',
        interval_count: v?.interval_count ?? 1,
        day_of_month: v?.day_of_month ?? 1,
        weekend_shift_rule: v?.weekend_shift_rule ?? 'none',
        end_date: v?.end_date ?? '',
      };
    } else {
      form.title = '';
      form.schedule_type = 'rent';
      form.direction = 'outflow';
      form.expected_amount = '';
      form.currency_code = props.defaultCurrency;
      form.effective_from_date = today;
      form.financial_account_id = '';
      form.reminder_days_before = '3';
      form.auto_post_mode = 'manual_confirm';
      recurrence.value = {
        recurrence_frequency: 'monthly',
        interval_count: 1,
        day_of_month: 1,
        weekend_shift_rule: 'none',
        end_date: '',
      };
    }
  },
);

async function submit(): Promise<void> {
  if (!form.title.trim()) {
    error.value = 'Please enter a schedule title.';
    return;
  }

  submitting.value = true;
  error.value = null;
  try {
    const payload = {
      title: form.title.trim(),
      schedule_type: form.schedule_type,
      direction: form.direction,
      expected_amount: form.expected_amount || '0',
      currency_code: form.currency_code,
      effective_from_date: form.effective_from_date,
      financial_account_id: form.financial_account_id ? Number(form.financial_account_id) : null,
      reminder_days_before: Number(form.reminder_days_before) || 0,
      auto_post_mode: form.auto_post_mode,
      recurrence_frequency: recurrence.value.recurrence_frequency,
      interval_count: recurrence.value.interval_count,
      day_of_month: recurrence.value.day_of_month,
      weekend_shift_rule: recurrence.value.weekend_shift_rule,
      end_date: recurrence.value.end_date || null,
    };

    if (props.editingSchedule) {
      await calendarStore.updateSchedule(props.editingSchedule.id, payload);
    } else {
      await calendarStore.createSchedule(payload);
    }
    emit('saved');
    emit('close');
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to save schedule.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    :title="editingSchedule ? 'Edit Future Schedule Series' : 'New Recurring Schedule'"
    size="lg"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="submit"
    >
      <div
        v-if="editingSchedule"
        class="rounded-lg border border-sky-400/30 bg-sky-500/10 px-3 py-2 text-xs text-sky-200"
      >
        <i class="zmdi zmdi-shield-check mr-1" />
        Past completed occurrences will never be modified. Changes apply prospectively from the Effective From Date below.
      </div>

      <FinErrorBanner
        v-if="error"
        :message="error"
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinInput
          v-model="form.title"
          label="Schedule Title *"
          placeholder="e.g., Apartment Rent or Internet Bill"
          required
        />
        <FinSelect
          v-model="form.schedule_type"
          label="Schedule Type *"
          :options="scheduleTypeOptions"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinSelect
          v-model="form.direction"
          label="Direction *"
          :options="directionOptions"
        />
        <FinMoneyInput
          v-model="form.expected_amount"
          label="Expected Amount *"
          :currency-code="form.currency_code"
        />
        <FinCurrencySelect
          v-model="form.currency_code"
          label="Currency *"
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinDatePicker
          v-model="form.effective_from_date"
          :label="editingSchedule ? 'Effective From Date *' : 'Start Date *'"
          required
        />
        <FinSelect
          v-model="form.financial_account_id"
          label="Default Account"
          :options="accountOptions"
        />
      </div>

      <FinRecurrencePicker v-model="recurrence" />

      <div class="flex justify-end gap-2 pt-2">
        <FinButton
          type="button"
          variant="ghost"
          @click="emit('close')"
        >
          Cancel
        </FinButton>
        <FinButton
          type="submit"
          variant="primary"
          :loading="submitting"
        >
          {{ editingSchedule ? 'Save Future Version' : 'Create Schedule' }}
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
