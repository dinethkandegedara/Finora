<script setup lang="ts">
import { computed } from 'vue';
import { FinDatePicker, FinInput, FinSelect } from '@/components/ui';
import type { RecurrenceFrequency, WeekendShiftRule } from '@/types/calendar';

export interface RecurrenceModel {
  recurrence_frequency: RecurrenceFrequency;
  interval_count: number;
  day_of_month: number | null;
  weekend_shift_rule: WeekendShiftRule;
  end_date: string;
}

const props = defineProps<{
  modelValue: RecurrenceModel;
}>();

const emit = defineEmits<{
  (e: 'update:modelValue', value: RecurrenceModel): void;
}>();

const frequencyOptions = [
  { value: 'once', label: 'One-Time Event' },
  { value: 'daily', label: 'Daily' },
  { value: 'weekly', label: 'Weekly' },
  { value: 'biweekly', label: 'Biweekly (Every 2 Weeks)' },
  { value: 'monthly', label: 'Monthly' },
  { value: 'quarterly', label: 'Quarterly' },
  { value: 'semi_annual', label: 'Semi-Annual (Every 6 Months)' },
  { value: 'annual', label: 'Annual (Yearly)' },
  { value: 'custom_days', label: 'Custom (Every N Days)' },
  { value: 'custom_months', label: 'Custom (Every N Months)' },
];

const weekendOptions = [
  { value: 'none', label: 'No Weekend Shift' },
  { value: 'previous_business_day', label: 'Previous Business Day (Friday)' },
  { value: 'next_business_day', label: 'Next Business Day (Monday)' },
];

function updateField<K extends keyof RecurrenceModel>(key: K, value: RecurrenceModel[K]): void {
  emit('update:modelValue', { ...props.modelValue, [key]: value });
}

const summaryText = computed(() => {
  const m = props.modelValue;
  const freqMap: Record<RecurrenceFrequency, string> = {
    once: 'Occurs once',
    daily: 'Repeats daily',
    weekly: 'Repeats weekly',
    biweekly: 'Repeats every 2 weeks',
    monthly: m.day_of_month ? `Monthly on day ${m.day_of_month}` : 'Repeats monthly',
    quarterly: 'Repeats quarterly',
    semi_annual: 'Repeats every 6 months',
    annual: 'Repeats annually',
    custom_days: `Repeats every ${m.interval_count} days`,
    custom_months: `Repeats every ${m.interval_count} months`,
  };
  let text = freqMap[m.recurrence_frequency];
  if (m.weekend_shift_rule === 'previous_business_day') {
    text += ', shifting to Friday if weekend';
  } else if (m.weekend_shift_rule === 'next_business_day') {
    text += ', shifting to Monday if weekend';
  }
  if (m.end_date) {
    text += ` until ${m.end_date}`;
  }
  return text;
});
</script>

<template>
  <div class="space-y-3 rounded-lg border border-white/10 bg-white/5 p-3">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <FinSelect
        :model-value="modelValue.recurrence_frequency"
        label="Recurrence Frequency *"
        :options="frequencyOptions"
        @update:model-value="(v) => updateField('recurrence_frequency', v as RecurrenceFrequency)"
      />
      <FinSelect
        :model-value="modelValue.weekend_shift_rule"
        label="Weekend Shift Rule"
        :options="weekendOptions"
        @update:model-value="(v) => updateField('weekend_shift_rule', v as WeekendShiftRule)"
      />
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
      <FinInput
        v-if="modelValue.recurrence_frequency === 'custom_days' || modelValue.recurrence_frequency === 'custom_months'"
        :model-value="String(modelValue.interval_count)"
        type="number"
        label="Interval Count"
        @update:model-value="(v) => updateField('interval_count', Math.max(1, Number(v) || 1))"
      />
      <FinInput
        v-if="modelValue.recurrence_frequency === 'monthly' || modelValue.recurrence_frequency === 'custom_months'"
        :model-value="modelValue.day_of_month ? String(modelValue.day_of_month) : ''"
        type="number"
        label="Day of Month (1–31)"
        placeholder="e.g., 25"
        @update:model-value="(v) => updateField('day_of_month', v ? Number(v) : null)"
      />
      <FinDatePicker
        :model-value="modelValue.end_date"
        label="End Date (Optional)"
        @update:model-value="(v) => updateField('end_date', v)"
      />
    </div>

    <p class="text-xs font-medium text-sky-300">
      <i class="zmdi zmdi-refresh mr-1" /> {{ summaryText }}
    </p>
  </div>
</template>
